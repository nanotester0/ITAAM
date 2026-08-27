# Deliverable 4 — Implementation: Credential Retrieval Flow

> Every file referenced here exists in the repository and is listed with its path. The frontend
> half runs: `cd frontend && npm run dev` serves the flow against a dev-server mock of the API.

---

## 1. The Flow, End to End

```
Search asset  →  Select  →  Click "Show"  →  Confirm  →  Decrypt  →  Reveal (30s)  →  Auto-hide
    │              │            │              │           │             │
 GET /assets   GET …/creds   no request    POST-like    KMS unwrap   audit written
                (no secret)                 GET+header   AES-GCM      BEFORE response
```

| Order | Concern | Implementation |
|---|---|---|
| 1 | Rate limit (pre-auth) | `VaultServiceProvider::registerRevealRateLimiter()` |
| 2 | Authenticate | `auth:sanctum` middleware |
| 3 | Session idle + absolute lifetime | `session.idle`, `session.absolute` |
| 4 | MFA gate | `mfa.verified` |
| 5 | Validate route parameters | `RevealCredentialRequest` |
| 6 | Authorize the specific resource | `CredentialPolicy::reveal()` |
| 7 | Decrypt | `EnvelopeEncryptionService::decrypt()` |
| 8 | Audit (synchronous) | `CredentialViewed` → `RecordCredentialViewed` |
| 9 | Serialise | `RevealedCredentialResource` |
| 10 | Zeroize | `finally { $revealed->secret->wipe(); }` |

---

## 2. Backend

### 2.1 Route — `Modules/Vault/routes/api.php`

```php
Route::middleware(['auth:sanctum', 'session.idle', 'session.absolute', 'mfa.verified'])
    ->prefix('assets/{asset}')
    ->whereUuid('asset')
    ->group(function (): void {
        Route::get('credentials/{credential}/reveal', RevealCredentialController::class)
            ->whereUuid('credential')
            ->middleware('throttle:credential-reveal')
            ->name('vault.credentials.reveal');
    });
```

**Why:** middleware is declared in the route file, not a controller constructor, so the protection
is visible in one place and cannot be silently dropped by a subclass. `whereUuid` rejects malformed
identifiers before any database work happens.

### 2.2 Form Request — `Http/Requests/RevealCredentialRequest.php`

Validates both route parameters as UUIDs and converts the request into a `RevealCredentialCommand`
carrying the actor context that the audit entry needs.

**The key decision:** `authorize()` returns `true`. Authorization is deliberately *not* done here,
because a Form Request rejection produces a 403 with no audit entry. Moving the check into the
service means every denial is recorded — and a Password User probing assets they are not assigned
to is precisely the signal an auditor is looking for.

### 2.3 Policy — `Policies/CredentialPolicy.php`

```php
public function reveal(Authenticatable $user, Credential $credential): bool
{
    $userId = (string) $user->getAuthIdentifier();

    if ($this->access->hasPermission($userId, Permission::RevealAnyCredential->value)) {
        return true;
    }

    $hasRevealGrant = $this->access->hasPermission($userId, Permission::RevealCredential->value);
    $isAssignedToAsset = $this->access->canRevealAssetCredentials($userId, $credential->asset_id);

    return $hasRevealGrant && $isAssignedToAsset;
}
```

**Why this shape:**

- It checks **permissions, not role names**. The specification's matrix is seeded into
  `role_permission`, so a future fourth role never requires editing a policy.
- The specification's footnote — *"Password Users can only access credentials for assets explicitly
  assigned to them or their group"* — is the `&&` on the last line. Administrators bypass it via a
  separate `reveal_any` permission rather than a hardcoded `if ($user->isAdmin())`.
- Group resolution lives behind `AccessEvaluator`, owned by Identity. Vault does not know groups
  exist, which is what keeps the module boundary intact.
- Positive logic throughout: `$hasRevealGrant && $isAssignedToAsset`, not `!$isUnauthorized`.

### 2.4 Controller — `Http/Controllers/RevealCredentialController.php`

```php
public function __invoke(RevealCredentialRequest $request): JsonResponse
{
    $revealed = $this->revealService->reveal($request->toCommand());

    try {
        return RevealedCredentialResource::make($revealed)
            ->response()
            ->withHeaders(self::NO_STORE_HEADERS);
    } finally {
        $revealed->secret->wipe();
    }
}
```

Seven lines, one decision: **lifecycle**. The `finally` guarantees zeroization even if serialisation
throws. `NO_STORE_HEADERS` stops the browser, the bfcache and any corporate proxy from retaining a
response containing plaintext.

### 2.5 Service — `Services/CredentialRevealService.php`

Orchestrates `authorize → decrypt → audit → return`, and owns two guarantees:

```php
private function auditRevealOrWipe(SecretString $secret, /* … */): void
{
    try {
        $this->events->dispatch(new CredentialViewed(/* identifiers only */));
    } catch (Throwable $auditFailure) {
        $secret->wipe();

        throw $auditFailure;
    }
}
```

**No log ⇒ no secret.** The audit listener is synchronous, so if it fails the plaintext is destroyed
before the exception propagates. This is `Security > Performance` made concrete: everything else in
the system queues its audit writes; this one path pays ~1 ms to be certain.

Denials are audited too, through a `CredentialRevealDenied` event, before the 403 is thrown.

### 2.6 Encryption — `Services/EnvelopeEncryptionService.php`

```php
public function decrypt(EncryptedPayload $payload, string $additionalAuthenticatedData): SecretString
{
    $dataKey = $this->kms->unwrapDataKey($payload->wrappedDek, $payload->kekVersion);

    try {
        $plaintext = openssl_decrypt(
            $payload->ciphertext, self::CIPHER, $dataKey, OPENSSL_RAW_DATA,
            $payload->iv, $payload->authTag, $additionalAuthenticatedData,
        );
    } finally {
        sodium_memzero($dataKey);
    }

    if ($plaintext === false) {
        throw DecryptionFailedException::authenticationTagMismatch();
    }

    return new SecretString($plaintext);
}
```

Four security properties in fifteen lines:

1. **The KEK never enters this process.** The KMS returns an unwrapped DEK; the master key stays
   inside the HSM boundary.
2. **The DEK is zeroized in a `finally`** — it is wiped even when `openssl_decrypt` throws.
3. **AAD binds the ciphertext to its row** (`credential:{uuid}:v{version}`). An attacker with
   database write access cannot move a privileged credential's ciphertext into a row they can read:
   the GCM tag fails.
4. **Failure reveals nothing.** One exception for every failure mode; distinguishing them would be
   a padding oracle.

`SecretString` (`ValueObjects/SecretString.php`) is the return type rather than `string`: it has no
`__toString`, throws on `__serialize`, and redacts itself in `__debugInfo`. A secret therefore
cannot reach a log line, a queue payload, or a stack trace — the type system enforces what a code
review would otherwise have to catch.

### 2.7 Audit — `Modules/Audit/Listeners/RecordCredentialViewed.php`

Consumes the event and writes through `HmacChainedAuditRecorder`, which computes
`HMAC(key, canonical(entry) ‖ previous_hmac)` inside a serialisable transaction. Editing or
deleting any row breaks every subsequent link. The database additionally carries
`CREATE RULE … DO INSTEAD NOTHING` for `UPDATE` and `DELETE`, so the application role cannot rewrite
history even if this class had a bug.

Notably, this listener does **not** implement `ShouldQueue`, and the class comment says why.

### 2.8 Resources

Two classes, deliberately:

| Class | Contains a secret? | Used by |
|---|---|---|
| `RevealedCredentialResource` | Yes — the single `->expose()` call in the HTTP layer | the reveal endpoint only |
| `CredentialSummaryResource` | Structurally cannot | every list and detail endpoint |

Splitting them means widening a list response into a leak requires *changing the resource class*,
which review will catch — rather than adding one field to a shared resource, which it might not.

### 2.9 Exceptions — `Modules/Vault/Exceptions/`

`VaultException` is the module base; each subclass declares `httpStatus()`, `errorCode()` and
`publicMessage()`. `app/Exceptions/Handler.php` maps them into the standard envelope and logs
`DecryptionFailedException` at **critical** severity, because a tag mismatch is a potential
integrity attack rather than routine noise.

`UnauthorizedCredentialAccessException` returns a message that reveals nothing about whether the
asset exists; the true reason goes to the audit log.

### 2.10 Tests

`Modules/Vault/Tests/Feature/RevealCredentialTest.php` — 10 feature tests covering the full matrix:
administrator success, Password User with assignment, Password User **without** assignment,
Auditor refused even when assigned, unknown asset, malformed UUID, unauthenticated, MFA-incomplete
session, list endpoints containing no secret, and rate limiting.

Every test asserts **both** the HTTP outcome **and** the audit trail:

```php
private function assertAudited(/* … */): void
{
    $this->assertDatabaseHas('audit_logs', [/* action, outcome, actor, target */]);
    $this->assertDatabaseMissing('audit_logs', ['context->secret' => self::KNOWN_PLAINTEXT]);
}
```

A reveal that succeeds without a log entry fails the suite, as does one that logs the secret.

`Modules/Vault/Tests/Unit/EnvelopeEncryptionServiceTest.php` — 9 unit tests including the two that
matter most: **ciphertext moved between rows must fail** (AAD binding) and **KEK rotation must not
change the ciphertext** (rewrap is a metadata operation).

---

## 3. Frontend

### 3.1 Typed API client — `features/vault/api/credentials.api.ts`

```ts
const CONFIRM_REVEAL_HEADER = 'X-Confirm-Reveal';

export async function revealCredential(assetId: string, credentialId: string) {
  const payload = await apiGet<RevealedCredentialPayload>(
    `/assets/${assetId}/credentials/${credentialId}/reveal`,
    { [CONFIRM_REVEAL_HEADER]: 'true' },
  );
  …
}
```

The header is a named constant, and the backend requires it — so a link prefetch, a speculative GET
or a chat-client URL preview cannot trigger a decryption and an audit entry.

`shared/api/client.ts` uses a **relative** base URL (`/api/v1`). The browser is not the server: an
absolute host would break behind a corporate reverse proxy. One response interceptor converts every
failure into a typed `ApiError` carrying the server's stable `code`, so components branch on codes,
never on human-readable messages.

### 3.2 Caching strategy — `features/vault/hooks/useRevealCredential.ts`

**The central frontend decision: a reveal is a mutation, not a query.**

| If it were a query | Consequence |
|---|---|
| cached by default | plaintext sits in memory for 5 minutes after the user hides it |
| `refetchOnWindowFocus` | alt-tabbing re-decrypts and writes a new audit entry the user never asked for |
| automatic retry | one click produces several audit entries |
| replayed from cache on remount | secret reappears without a reveal action |

As a mutation with `gcTime: 0` and `retry: false`, it runs exactly once per explicit gesture and is
evicted the moment the component unmounts — which keeps the audit log an accurate record of human
intent, not of React's lifecycle.

The contrast is deliberate and visible: `useAssetCredentials` in the same folder is an ordinary
cached query, because credential **metadata** is not secret.

### 3.3 The card — `features/vault/components/CredentialRevealCard.tsx`

| Requirement | Implementation |
|---|---|
| "Show" requires click confirmation | `ConfirmRevealPrompt`, an `alertdialog` that states the audit consequence in words |
| Auto-hide timer, default 30 s | `useAutoHideTimer`, duration from `auto_hide_seconds` in the response |
| Copy to clipboard | `useClipboard` with 2-second success feedback |
| Loading / error / empty states | pending spinner, `role="alert"` error, disabled-copy empty state |
| ARIA labels | every control labelled with the credential name; `role="timer"` + `aria-live="polite"` for the countdown |
| RBAC-aware rendering | `<Can permission={PERMISSIONS.copyCredential}>` and a reveal check; Auditors see metadata and a "Reveal not permitted" note |

The auto-hide timer measures against `Date.now()` rather than accumulating ticks, because browsers
throttle timers in background tabs to once per minute — a tick-counting implementation would leave
a secret on screen indefinitely in exactly the situation where hiding it matters most.

The secret lives in `useState` and nowhere else: not in the query cache, not in Zustand, not in web
storage. `useEffect(() => hide, [hide])` clears it on unmount.

### 3.4 RBAC in the UI — `shared/rbac/`

`permissions.ts` mirrors the backend `Permission` enum as a const union, so a typo is a compile
error rather than a silently hidden button. `<Can>` makes every gated region greppable.

The doc comment on `useCan` states the rule plainly: **this is a UX affordance only.** A user who
edits client state to reveal the button gains nothing — the API re-authorizes and returns 403 with
an audit entry. That is what "defense in depth" means here: two layers, neither trusted alone.

### 3.5 Directionality — `CredentialValue.tsx`

```tsx
<output dir="ltr" …>
```

The surrounding layout mirrors for Arabic and Persian through CSS logical properties, but the
credential value itself is pinned to LTR. A password is a byte sequence, not prose: rendering it
RTL would visually reorder the characters and the user would type the wrong thing.

### 3.6 Tests — `features/vault/__tests__/CredentialRevealCard.test.tsx`

10 behaviour-level tests, all passing:

```
✓ does not show the secret before the user asks for it
✓ requires an explicit confirmation step before decrypting
✓ reveals the secret once the user confirms
✓ hides the secret again on request
✓ auto-hides the secret when the timer elapses
✓ copies the revealed secret to the clipboard
✓ surfaces an authorization failure without exposing anything
✓ offers reveal and copy to a Password User
✓ offers neither reveal nor copy to an Auditor
✓ still shows the Auditor the non-secret metadata
```

They drive the component the way a user does and assert on what is visible — no internal state, no
implementation details — so a refactor of the hooks keeps them green while a regression in the
security behaviour fails them.

---

## 4. Principle Compliance

| Principle | Where it is visible |
|---|---|
| **DRY** | one `EnvelopeEncryptionService` for credentials *and* MFA seeds; one `ApiEnvelope`; one Axios interceptor for all error normalisation; one query-key factory per feature |
| **KISS** | no repository interface with a single implementation, no CQRS, no event sourcing; `useDeferredValue` instead of a hand-rolled debounce |
| **YAGNI** | `SsoProvider` interface only, no adapter; two KMS adapters that are both real, no stubs; no credential-rotation engine |
| **SRP** | controller = lifecycle, service = orchestration, encryption service = crypto, recorder = audit, policy = authorization |
| **Nesting ≤ 2** | guard clauses throughout; `max-depth: 2` enforced by ESLint, flat structure enforced by PHPStan level 8 review |
| **No magic values** | `CredentialType`, `AuditAction`, `Permission`, `SettingKey` as backed enums; `PERMISSIONS`, `API_ERROR_CODES`, `EXPIRING_SOON_THRESHOLD_SECONDS` as named TS constants |
| **Positive logic** | `isAuthorized`, `hasRevealGrant`, `isAssignedToAsset`, `isRevealable` |
| **Comments explain why** | every comment in the reveal path states a security or business rationale, never restates the code |
| **Type safety** | `declare(strict_types=1)` everywhere; TS strict + `noUncheckedIndexedAccess` + `exactOptionalPropertyTypes`; zero `any` |
| **Dead code** | none; `useClipboard` was consolidated into the card rather than left duplicated |

**Conflict resolution — `Security > Clarity > Simplicity > Performance` — applied three times:**

1. Synchronous audit write on reveal. Slower, but an unlogged reveal is impossible.
2. `SecretString` instead of `string`. One more type to learn, but plaintext cannot be logged.
3. Reveal as a mutation with `gcTime: 0`. Loses caching, gains an honest audit trail.

---

**Previous:** [Deliverable 3 — Project Structure](./03-project-structure.md) ·
**Index:** [README](../README.md)

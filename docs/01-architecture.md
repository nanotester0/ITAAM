# Deliverable 1 — ITAAM Architecture Overview

> **Scope of this document:** validating the architecture against the stated constraints,
> defining module boundaries, communication patterns, the request lifecycle, and the exact
> points at which plaintext credential material exists in the system.

---

## 1. Architecture Validation

Before designing anything, the prescribed architecture is validated against the stated
context. The specification mandates a modular monolith; this section confirms that mandate
is technically correct rather than merely accepting it.

| Force | Measurement | Implication |
|---|---|---|
| Team size | 2–5 developers | A distributed system needs ~1 team per service to own its lifecycle. At 5 devs, per-service CI, observability and on-call would consume more capacity than feature work. **Monolith.** |
| Concurrency | 50–500 concurrent users | One PHP-FPM pool of ~4 replicas × 32 workers absorbs this with headroom. Peak load is measured in hundreds of requests/second, not tens of thousands. **No scale pressure toward services.** |
| Data volume | 1k–10k credential entries | Trivially small. Fits in a single PostgreSQL primary; the entire hot working set fits in RAM. **No sharding, no read replicas required at launch.** |
| Domain coupling | Vault ↔ Audit ↔ Identity are transactionally coupled | "Decrypt a credential and record that it was decrypted" must be atomic-ish. Across services this requires sagas or an outbox; in a monolith it is one database transaction. **Monolith removes an entire class of consistency bugs.** |
| Security surface | Credential vault | Every service boundary is a new network hop carrying plaintext or key material, a new mTLS certificate to rotate, a new authN/authZ context to propagate, and a new place to leak. **Fewer processes = smaller attack surface.** This is the dominant argument. |
| Deployment | Docker, cloud-agnostic, single-region | A monolith is a single image with a single rollback unit. |

**Verdict: the modular monolith is correct.** It wins on the highest-priority axis in the
stated conflict-resolution order (`Security > Clarity > Simplicity > Performance`) and loses
on none of them at this scale.

### 1.1 The discipline that makes it "modular", not just "a monolith"

A monolith degenerates into a big ball of mud when module boundaries are conventions rather
than constraints. Three enforced rules prevent that:

1. **No cross-module Eloquent model access.** `Vault` may never `use Modules\Asset\Models\Asset`.
   It depends on `Modules\Asset\Contracts\AssetDirectory`, an interface owned by `Asset`.
2. **Contracts are the only public surface.** Each module exposes `Contracts/` (interfaces) and
   `Events/` (immutable DTO-like event objects). Everything else — `Models`, `Services`,
   `Repositories` — is internal.
3. **Boundaries are tested, not trusted.** A Deptrac layer configuration fails CI when a module
   imports another module's internals. Without this, rule 1 and 2 are aspirational.

This is exactly the seam along which a module could later be extracted into a service: replace
the local implementation binding of a contract with an HTTP/gRPC client implementation. We do
not build that indirection now (**YAGNI**) — we only preserve the option.

---

## 2. Module Map and Dependency Direction

```mermaid
graph TD
    subgraph EDGE["Edge / Delivery"]
        NGINX["Nginx · TLS 1.3 termination<br/>HSTS · CSP · static SPA"]
    end

    subgraph APP["Laravel Modular Monolith (single deployable, stateless)"]
        direction TB

        subgraph HTTP["HTTP Layer — Middleware Pipeline"]
            MW["throttle → sanctum auth → session guard<br/>→ mfa gate → policy authorize"]
        end

        AUTH["<b>Auth</b><br/>login, TOTP MFA, sessions,<br/>lockout, SsoProvider iface"]
        IDENT["<b>Identity</b><br/>users, roles, permissions,<br/>groups, lifecycle"]
        VAULT["<b>Vault</b><br/>envelope encryption,<br/>DEK/KEK lifecycle, reveal"]
        ASSET["<b>Asset</b><br/>assets, categories, tags,<br/>assignments"]
        AUDIT["<b>Audit</b><br/>append-only log,<br/>HMAC chain, export"]
        I18N["<b>I18n</b><br/>locales, translations,<br/>direction metadata"]
        SYS["<b>System</b><br/>settings, health,<br/>feature policy"]
    end

    subgraph EXT["External Dependencies"]
        PG[("PostgreSQL 16<br/>ciphertext, wrapped DEKs,<br/>audit chain")]
        REDIS[("Redis 7<br/>sessions, cache,<br/>queue, rate limits")]
        KMS{{"KMS<br/>AWS KMS · Azure Key Vault · HashiCorp Vault<br/><i>KeyManagementService adapter</i>"}}
    end

    NGINX --> MW
    MW --> AUTH & IDENT & VAULT & ASSET & AUDIT & I18N & SYS

    AUTH -->|"UserDirectory"| IDENT
    VAULT -->|"AssetDirectory"| ASSET
    VAULT -->|"AccessEvaluator"| IDENT
    ASSET -->|"UserDirectory"| IDENT
    AUTH -.->|"events"| AUDIT
    VAULT -.->|"events"| AUDIT
    ASSET -.->|"events"| AUDIT
    IDENT -.->|"events"| AUDIT
    SYS -->|"SettingsRepository"| AUTH & VAULT & AUDIT & I18N

    VAULT <-->|"wrap / unwrap DEK<br/>IAM role · no static keys"| KMS
    APP --- PG
    APP --- REDIS

    classDef mod fill:#0f172a,stroke:#38bdf8,color:#e2e8f0
    classDef ext fill:#1e1b4b,stroke:#a78bfa,color:#ede9fe
    class AUTH,IDENT,VAULT,ASSET,AUDIT,I18N,SYS mod
    class PG,REDIS,KMS ext
```

**Legend:** solid arrow = synchronous dependency on an interface (constructor injection);
dashed arrow = asynchronous domain event (no compile-time dependency on the consumer).

### 2.1 Dependency rules

`Identity` and `System` are **leaf modules** — they depend on nothing else in the domain. This is
deliberate: they are the most-depended-upon modules, so keeping them dependency-free means the
dependency graph is acyclic by construction.

`Audit` depends on nothing and is depended on by nothing at compile time. It only listens. This
is the single most important boundary decision in the system: **no module can break audit
logging by changing its own code, and audit logging can never be bypassed by forgetting to call
it**, because it is wired to events, not invoked imperatively.

| Consumer → Provider | Contract | Why this shape |
|---|---|---|
| `Auth` → `Identity` | `UserDirectory::findByUsername()`, `markAuthenticated()` | Auth must not own the user table; Identity owns user lifecycle. |
| `Vault` → `Asset` | `AssetDirectory::find(AssetId)` returning an `AssetSummary` DTO | Vault needs asset existence + status, never the Eloquent model. |
| `Vault` → `Identity` | `AccessEvaluator::canAccessAsset(UserId, AssetId)` | Assignment logic (direct + group) lives with Identity, which owns groups. |
| `*` → `System` | `SettingsRepository::get(SettingKey)` | Typed, cached settings access; no `config()` sprinkled through domain code. |
| `*` ⇢ `Audit` | Domain events + queued listener | Decouples the write path from the log path. |

### 2.2 Synchronous injection vs. events — the decision rule

> **If the caller's outcome depends on the result, inject the interface. If the caller merely
> announces that something happened, dispatch an event.**

Applied:

- Vault→Asset is synchronous: you cannot decrypt a credential for an asset that does not exist.
- Vault→Audit is an event: the reveal already happened; the log is a consequence, not a gate.
- Identity→Auth session invalidation on role change is an event (`RoleChanged`), consumed by
  `Auth`'s listener that flushes that user's Redis sessions. Identity does not know sessions exist.

**One exception to the async rule, and it matters:** `CREDENTIAL_VIEWED` is audited with a
**synchronous, transactional** listener, not a queued one. Everything else queues. Rationale: if
Redis is down, a queued audit write is lost, and a credential reveal that is not logged is a
silent compliance failure. For the reveal path only, we accept the ~1 ms write cost to guarantee
"no log ⇒ no plaintext." This is `Security > Performance` applied literally.

---

## 3. Request Lifecycle — Middleware Pipeline

Ordering is a security property, not a formality. Each stage is placed so that the cheapest and
most protective checks run before anything expensive or stateful.

```mermaid
sequenceDiagram
    autonumber
    participant C as SPA (React)
    participant N as Nginx (TLS 1.3)
    participant M as Middleware Pipeline
    participant Ctl as RevealCredentialController
    participant Svc as CredentialRevealService
    participant Pol as CredentialPolicy
    participant Enc as EnvelopeEncryptionService
    participant K as KMS Adapter
    participant DB as PostgreSQL
    participant A as Audit (sync listener)

    C->>N: GET /api/v1/assets/{id}/credential<br/>Bearer token + X-Confirm-Reveal
    N->>M: forwarded (HSTS, HTTP/2)
    M->>M: 1. throttle:reveal (10/min/user) → 429
    M->>M: 2. auth:sanctum → 401
    M->>M: 3. session.idle + session.absolute → 401
    M->>M: 4. mfa.verified → 403
    M->>Ctl: authenticated request
    Ctl->>Svc: reveal(AssetId, Actor)
    Svc->>Pol: authorize('reveal', asset)
    Pol-->>Svc: allow / AuthorizationException → 403
    Svc->>DB: SELECT ciphertext, iv, tag, wrapped_dek, key_version
    DB-->>Svc: CredentialRecord
    Svc->>Enc: decrypt(record)
    Enc->>K: unwrap(wrapped_dek, key_version)
    K-->>Enc: plaintext DEK (memory only)
    Enc->>Enc: openssl AES-256-GCM decrypt + tag verify
    Enc->>Enc: sodium_memzero(DEK)
    Enc-->>Svc: SecretString
    Svc->>A: CredentialViewed event (SYNC, same tx)
    A->>DB: INSERT audit_logs (HMAC-chained)
    Svc-->>Ctl: SecretString
    Ctl-->>C: 200 CredentialResource<br/>Cache-Control: no-store
    Note over Svc: finally { $secret->wipe() }
```

### 3.1 Why this order

| # | Stage | Placed here because |
|---|---|---|
| 1 | **Rate limit** | Runs before authentication so credential-stuffing and token-guessing cost the attacker nothing from us — no DB query, no hash comparison. Per-route buckets: `login` 5/min/IP, `reveal` 10/min/user, default 60/min. |
| 2 | **Authenticate (Sanctum)** | Establishes the actor. Nothing downstream may run without one. |
| 3 | **Session guards** | Idle (15 min) and absolute (8 h) lifetimes are checked here, centrally, so no controller can forget. A valid token with a dead session is rejected. |
| 4 | **MFA gate** | A session that has authenticated with a password but not yet passed TOTP is a *partial* session. It may reach `/auth/mfa/verify` and nothing else. Enforcing this in middleware means a new route is secure by default. |
| 5 | **Policy authorization** | Runs inside the service, not middleware, because the decision needs the loaded asset (assignment check). Middleware handles *coarse* authZ; policies handle *resource-level* authZ. |

`Security > Clarity` is why stages 1–4 are middleware rather than base-controller calls: middleware
is declarative in the route file and cannot be silently skipped by a subclass.

---

## 4. Encryption Boundary — Where Plaintext Exists

This is the most security-critical diagram in the design. **Plaintext credential material exists
in exactly two places, both transient.**

```mermaid
graph LR
    subgraph BROWSER["Browser"]
        UI["CredentialRevealCard<br/>React state, 30 s TTL<br/><b>never persisted</b>"]
    end

    subgraph WIRE["Network"]
        TLS["TLS 1.3 only<br/>Cache-Control: no-store"]
    end

    subgraph PHP["PHP-FPM Worker (request scope)"]
        SVC["CredentialRevealService"]
        SEC["SecretString<br/><b>plaintext — zeroized in finally</b>"]
        DEK["DEK (32 B)<br/><b>plaintext — sodium_memzero</b>"]
    end

    subgraph KMSB["KMS"]
        KEK["KEK — never leaves the HSM boundary"]
    end

    subgraph PGB["PostgreSQL"]
        CT["credentials<br/>ciphertext · iv · auth_tag<br/>wrapped_dek · kek_version<br/><b>no plaintext, ever</b>"]
    end

    CT -->|"read"| SVC
    CT -->|"wrapped_dek"| KEK
    KEK -->|"Decrypt API"| DEK
    DEK --> SEC
    SVC --> SEC
    SEC --> TLS --> UI

    style SEC fill:#7f1d1d,stroke:#fca5a5,color:#fff
    style DEK fill:#7f1d1d,stroke:#fca5a5,color:#fff
    style KEK fill:#14532d,stroke:#86efac,color:#fff
    style CT fill:#1e3a8a,stroke:#93c5fd,color:#fff
```

**Invariants enforced by design:**

1. **The KEK never enters application memory.** We send ciphertext to the KMS and receive the
   unwrapped DEK; the KEK stays inside the KMS/HSM. Compromising a PHP worker yields at most the
   DEKs it touched during its lifetime, not the master key.
2. **Encryption/decryption happens only in `EnvelopeEncryptionService`.** No model accessor, no
   Eloquent cast, no controller. One class, one reason to change (**SRP**), one place to audit.
   Deptrac forbids any module other than `Vault` from importing it.
3. **Plaintext is never a model attribute.** `Credential` has no `password` property to
   accidentally serialize. `toArray()` on the model cannot leak what it does not hold — this
   defeats the single most common vault leak (a debug dump or a wildcard API resource).
4. **`SecretString` is not `Stringable` and not `JsonSerializable`.** It cannot be interpolated
   into a log line or a stack trace. Retrieval requires an explicit `->expose()` call, which is
   grep-able in review and appears exactly twice in the codebase.
5. **Response caching is disabled** on the reveal route via `Cache-Control: no-store, private`,
   preventing proxy and bfcache retention behind the corporate proxy.

### 4.2 Envelope encryption and key rotation

```
Credential write:  DEK ← random_bytes(32)
                   ciphertext, tag ← AES-256-GCM(DEK, iv, plaintext, aad = credential_id‖version)
                   wrapped_dek ← KMS.Encrypt(KEK_current, DEK)
                   store {ciphertext, iv, tag, wrapped_dek, kek_version}
                   memzero(DEK)

Credential read:   DEK ← KMS.Decrypt(wrapped_dek)      # KMS selects KEK by embedded version
                   plaintext ← AES-256-GCM-Decrypt(...) # tag mismatch ⇒ hard fail, no output
                   memzero(DEK)
```

**AAD binding:** the credential UUID and row version are bound as Additional Authenticated Data.
An attacker with write access to PostgreSQL cannot swap a low-value asset's ciphertext into a
high-value asset's row — the tag check fails. This is the defense the "ciphertext + IV" column
layout alone does not give you.

| Rotation | Trigger | Cost | Mechanism |
|---|---|---|---|
| **DEK** | Every credential update | O(1) | New random DEK per write. A DEK never encrypts two plaintexts, so GCM nonce reuse is structurally impossible. |
| **KEK** | Scheduled (annual) or on suspicion | O(n) *unwrap+wrap only* | `vault:rewrap-deks` queued job re-wraps `wrapped_dek` under the new KEK version. **Ciphertext is never touched** — no credential is decrypted, no plaintext is created. Rows carry `kek_version`, so old and new coexist; the job is resumable and idempotent. |

This is the property the specification asks for: *KEK rotatable without re-encrypting all
credentials simultaneously*. Envelope encryption gives it for free — rotation is a metadata
operation.

### 4.3 Secret Zero — the bootstrap trust chain

The classic problem: the app needs a credential to reach the KMS that holds the credentials.
We resolve it by never having a Secret Zero to store.

```
Cloud control plane (root of trust)
        │  attests workload identity
        ▼
Instance/Pod identity  ─ AWS: IRSA / EC2 instance profile
                       ─ Azure: Workload Identity (managed identity)
                       ─ K8s+Vault: ServiceAccount JWT → Vault Kubernetes auth
        │  short-lived, auto-rotated token injected by the platform
        ▼
KMS adapter authenticates with ambient credentials (SDK default chain)
        │  authorized by IAM/RBAC policy scoped to ONE key + Encrypt/Decrypt only
        ▼
KEK operations (wrap / unwrap) — key material never returned
```

**Enforced consequences:**

- No `KMS_SECRET_KEY` in `.env`, in the image, in CI, or in a Kubernetes `Secret`.
- The container image contains zero secrets and is safe to store in a public-ish registry.
- KMS IAM policy grants `Encrypt`/`Decrypt` on one key ARN — not `*`, and never `ScheduleKeyDeletion`.
- Startup **fails closed**: `KeyManagementService::healthCheck()` runs in the readiness probe. A
  pod that cannot reach the KMS never receives traffic. It does not degrade to a local key.
- `APP_KEY` (Laravel's session/cookie key) is distinct from the KEK and has no vault authority;
  compromising it does not expose credentials.

---

## 5. Deployment Topology

```mermaid
graph TB
    U["Users<br/>corporate network"] -->|"HTTPS/TLS 1.3"| LB["Ingress / LB<br/>TLS termination, HSTS preload"]

    LB --> S1["Pod: SPA<br/>Nginx + static bundle<br/>(replicas: 2)"]
    LB --> A1["Pod: API<br/>Nginx + PHP-FPM 8.3<br/>(replicas: 2→8, HPA on CPU)"]

    A1 --> R[("Redis 7<br/>sessions · cache · queue<br/>TLS + AUTH")]
    A1 --> P[("PostgreSQL 16<br/>TLS required · at-rest encrypted<br/>PITR backups")]
    A1 --> KMS{{"KMS<br/>via IAM role"}}

    W["Pod: Queue Worker<br/>same image, different cmd<br/>(replicas: 2)"] --> R
    W --> P
    SCH["Pod: Scheduler<br/>retention, rewrap jobs<br/>(replicas: 1)"] --> R

    style S1 fill:#0f172a,stroke:#38bdf8,color:#e2e8f0
    style A1 fill:#0f172a,stroke:#38bdf8,color:#e2e8f0
    style W fill:#0f172a,stroke:#38bdf8,color:#e2e8f0
    style SCH fill:#0f172a,stroke:#38bdf8,color:#e2e8f0
```

**Horizontal scalability requirement is satisfied** because the API tier is stateless: sessions,
cache and queues live in Redis, so any pod can serve any request. The scheduler is the only
singleton (leader-elected), and it performs no request-path work.

The **same image** runs the API, the worker and the scheduler with different commands. One build,
one SBOM, one vulnerability scan, one rollback unit — a direct application of **DRY** to
infrastructure.

**No external CDN at runtime:** fonts, icons and the JS bundle are served from the SPA pod.
Icons are `lucide-react` compiled into the bundle; typography uses the system font stack with a
self-hosted Inter as the only optional web font. This satisfies the corporate-proxy constraint
and removes a third-party script-injection vector.

---

## 6. Architectural Decisions Register

| # | Decision | Alternative rejected | Governing principle |
|---|---|---|---|
| 1 | Modular monolith with contract-enforced boundaries | Microservices | Simplicity; fewer network hops carrying secrets = Security |
| 2 | Custom AES-256-GCM envelope encryption; KMS for key wrapping only | HashiCorp Vault SDK as the vault | Explicit constraint §7; also keeps the crypto path auditable in-repo |
| 3 | `SecretString` value object, non-stringable, explicitly wiped | Plain `string` return | Security — makes accidental logging a compile-time-ish error |
| 4 | Synchronous audit write on reveal; async elsewhere | Uniformly async | Security > Performance for the one action that must never go unlogged |
| 5 | Custom JSON envelope (`{data, meta, errors}`) | JSON:API | Clarity — JSON:API's `included`/relationship graph is ceremony this domain does not need; the envelope is documented in OpenAPI 3.1 |
| 6 | Sanctum SPA token auth | Passport / OAuth2 | Explicit constraint §7; also YAGNI — no third-party clients exist |
| 7 | Policy-based authorization at API *and* UI | Inline role checks | Defense in depth; UI checks are UX-only and never trusted |
| 8 | Deptrac boundary tests in CI | Code review discipline | Boundaries that are not tested erode within one quarter |
| 9 | PostgreSQL `jsonb` for audit metadata, indexed with GIN | EAV tables | Simplicity, with query power retained |
| 10 | Pure SPA, no SSR | Inertia / Livewire | Explicit constraint §7; also removes server-side rendering of secrets entirely |

---

## 7. Threat Model Summary

| Threat | Mitigation | Where implemented |
|---|---|---|
| Database exfiltration (backup theft, SQLi) | Ciphertext only; DEKs wrapped by a KEK the DB server cannot reach | §4 envelope encryption |
| Ciphertext substitution by a DB-write attacker | AAD binds credential id + version; GCM tag fails | `EnvelopeEncryptionService` |
| Compromised app worker | Only DEKs handled during that request leak; KEK never in process memory | §4.3 |
| Stolen session token | Idle 15 min + absolute 8 h + MFA gate + concurrent-session cap | Middleware stages 2–4 |
| Malicious insider (Password User) | Per-asset assignment check in policy; every reveal audited immutably | `CredentialPolicy`, `Audit` |
| Audit log tampering by a DBA | HMAC chain over previous entry; `verify` command detects any edit or deletion | `Audit` module |
| Brute force / credential stuffing | Pre-auth rate limit, lockout after 5, exponential backoff, admin unlock | Middleware stage 1, `Auth` |
| Secret leakage via logs/errors | `SecretString` non-stringable; global exception handler redacts; `password` in `$dontFlash` | `Vault`, exception handler |
| XSS stealing revealed credentials | Strict CSP (no inline, no CDN), React escaping, 30 s auto-hide, `no-store` | Nginx headers, SPA |
| Supply chain | Pinned lockfiles, Semgrep + dependency scan in CI, distroless-ish final stage | CI pipeline |

---

## 8. What This Architecture Deliberately Does *Not* Include

Per **YAGNI**, and to be explicit that these are decisions rather than omissions:

- No service mesh, no API gateway, no message broker beyond Redis queues.
- No read replicas, no sharding, no CQRS — 10k rows does not justify them.
- No event sourcing. The audit log is an append-only *record*, not the source of truth for state.
- No SSO implementation. `SsoProvider` interface is defined (`Auth/Contracts/SsoProvider.php`)
  with SAML/OIDC in mind; no adapter is written.
- No credential rotation engine, no anomaly detection, no mobile app.

Each of these can be added behind an existing contract without restructuring the system.

---

**Next:** [Deliverable 2 — Database Schema & Models](./02-data-model.md)

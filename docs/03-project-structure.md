# Deliverable 3 — Project Folder Structure

> Structure is the cheapest form of architectural enforcement. These layouts make the module
> boundaries from Deliverable 1 *visible*, so that violating them requires deliberately writing
> an import that looks wrong.

---

## 1. Repository Root

```
ITAAM/
├── api/
│   └── openapi.yaml                 # OpenAPI 3.1 — single source of truth for the contract
├── backend/                         # Laravel 11 modular monolith
├── frontend/                        # React 19 + Vite SPA
├── docker/                          # Dockerfiles + Nginx/PHP configs
├── ansible/                         # Ubuntu 26.04 provision, configure, deploy
├── deploy/k8s/                      # Kubernetes manifests (production-ready)
├── docs/                            # This documentation set
├── .github/workflows/ci.yml         # Lint → static analysis → tests → SAST → image
└── docker-compose.yml               # Local development environment
```

**Why a monorepo?** The OpenAPI spec is generated from backend annotations and consumed by the
frontend type generator. In two repositories, that contract drifts within a sprint. One repo, one
atomic commit for "endpoint changed + types regenerated + UI updated."

---

## 2. Backend — Laravel Modular Monolith

```
backend/
├── app/                             # Framework wiring ONLY — no domain logic
│   ├── Exceptions/
│   │   └── Handler.php              # Central error → JSON envelope formatting
│   ├── Http/
│   │   ├── Kernel.php               # Middleware pipeline registration
│   │   └── Middleware/
│   │       ├── EnforceIdleTimeout.php
│   │       ├── EnforceAbsoluteSessionLifetime.php
│   │       ├── RequireVerifiedMfa.php
│   │       └── SetDatabaseUserContext.php    # sets app.current_user_id for RLS
│   ├── Providers/
│   │   ├── AppServiceProvider.php
│   │   └── ModuleServiceProvider.php         # discovers and boots Modules/*
│   └── Support/                              # Cross-cutting, domain-agnostic primitives
│       ├── ApiEnvelope.php                   # {data, meta} / {errors} builder
│       └── Concerns/InteractsWithClock.php
│
├── Modules/                         # ◀── the actual application
│   ├── Auth/
│   ├── Identity/
│   ├── Vault/
│   ├── Asset/
│   ├── Audit/
│   ├── I18n/
│   └── System/
│
├── config/
│   ├── vault.php                    # KMS driver, key versions, reveal TTL
│   ├── audit.php                    # retention, HMAC key version
│   └── modules.php                  # module registry
├── database/
│   ├── migrations/                  # Shared/global migrations (framework tables)
│   └── seeders/RolePermissionSeeder.php
├── tests/
│   ├── TestCase.php
│   └── Pest.php
├── deptrac.yaml                     # ◀── module boundary enforcement (CI-blocking)
├── phpstan.neon                     # level 8
├── .php-cs-fixer.dist.php
└── composer.json
```

### 2.1 Anatomy of a module — `Modules/Vault/`

Every module has the same shape. Predictability beats cleverness: a developer who has seen one
module can navigate all seven.

```
Modules/Vault/
├── Contracts/                       # ◀── PUBLIC API. Other modules may import ONLY this.
│   ├── CredentialReader.php
│   └── KeyManagementService.php     # KMS adapter interface (pluggable provider)
│
├── Events/                          # ◀── PUBLIC. Immutable, no secret payloads.
│   └── CredentialViewed.php
│
├── Enums/
│   ├── CredentialType.php
│   └── KeyState.php
│
├── ValueObjects/
│   ├── SecretString.php             # non-stringable, explicitly zeroized
│   └── EncryptedPayload.php         # ciphertext + iv + tag + wrapped DEK + kek version
│
├── Models/
│   └── Credential.php               # INTERNAL — never imported outside Vault
│
├── Services/
│   ├── EnvelopeEncryptionService.php   # the ONLY place crypto happens
│   └── CredentialRevealService.php     # orchestration: authorize → decrypt → audit
│
├── Policies/
│   └── CredentialPolicy.php
│
├── Http/
│   ├── Controllers/RevealCredentialController.php
│   ├── Requests/RevealCredentialRequest.php
│   └── Resources/RevealedCredentialResource.php
│
├── Exceptions/                      # Typed, per-module
│   ├── VaultException.php           # module base
│   ├── CredentialNotFoundException.php
│   ├── DecryptionFailedException.php
│   └── KeyUnavailableException.php
│
├── Infrastructure/Kms/              # Adapters implementing Contracts/KeyManagementService
│   ├── AwsKmsAdapter.php
│   ├── AzureKeyVaultAdapter.php
│   └── HashiCorpVaultAdapter.php
│
├── Database/
│   ├── Migrations/2024_01_10_000100_create_credentials_table.php
│   └── Factories/CredentialFactory.php
│
├── Tests/
│   ├── Unit/EnvelopeEncryptionServiceTest.php
│   └── Feature/RevealCredentialTest.php
│
├── routes/api.php                   # module-owned routes, prefixed and middleware-grouped
└── VaultServiceProvider.php         # bindings: interface → implementation
```

### 2.2 Structural justifications

| Decision | Rationale |
|---|---|
| **`Modules/` as a first-class root sibling of `app/`** | Laravel's default `app/Models`, `app/Http/Controllers` layout groups by *technical role*, so a single feature is smeared across six directories and no boundary is visible. Grouping by *domain* means a change to credential revealing touches one folder. This is **SRP applied to directories**. |
| **`Contracts/` + `Events/` are the only public surface** | Deptrac has a rule per module: `Vault` may depend on `Asset\Contracts` but not `Asset\Models`. CI fails on violation. This makes the "extractable to a service" property from Deliverable 1 real rather than aspirational. |
| **`app/` contains no domain logic** | It holds framework glue only. If a class would still make sense after swapping Laravel for Symfony, it belongs in `Modules/`. |
| **Per-module `Exceptions/` with a module base class** | `catch (VaultException)` handles all vault failures generically in the handler while typed subclasses map to distinct HTTP statuses. Satisfies "typed custom exceptions per domain module". |
| **Per-module `routes/api.php`** | Adding an endpoint never touches a shared 400-line route file — no merge conflicts across a 5-dev team, and route middleware groups stay next to the module they protect. |
| **`Infrastructure/Kms/` inside Vault, not a global `Integrations/`** | Only Vault talks to a KMS. A global integrations folder would invite other modules to reach for key material. Locality of behaviour. |
| **Tests live inside the module** | `Modules/Vault/Tests/` — deleting a module deletes its tests. A central `tests/` directory grows orphaned files. Coverage thresholds are configured *per module*, so Vault and Auth can be gated at 80 %+ while `I18n` is not. |
| **`ValueObjects/SecretString.php`** | Plaintext gets a type. A `string` can be logged, concatenated, and serialised; a `SecretString` cannot. Types are the cheapest security control available. |
| **`deptrac.yaml` at backend root** | Architecture that is not tested is architecture that is not real. |

### 2.3 `deptrac.yaml` — enforced boundaries (abridged)

```yaml
deptrac:
  layers:
    - name: Vault
      collectors: [{ type: directory, value: Modules/Vault/.* }]
    - name: VaultContracts
      collectors: [{ type: directory, value: Modules/Vault/(Contracts|Events)/.* }]
    - name: Asset
      collectors: [{ type: directory, value: Modules/Asset/.* }]
    - name: AssetContracts
      collectors: [{ type: directory, value: Modules/Asset/(Contracts|Events|DataTransferObjects)/.* }]
  ruleset:
    Vault:  [VaultContracts, AssetContracts, IdentityContracts, AuditContracts, SystemContracts, Support]
    Asset:  [AssetContracts, IdentityContracts, AuditContracts, Support]
    Audit:  [AuditContracts, Support]          # Audit depends on nothing else — by design
    Identity: [IdentityContracts, Support]
```

`Vault → AssetContracts` is allowed; `Vault → Asset` is not. That single pair of lines is what
keeps the monolith modular.

---

## 3. Frontend — React 19 + Vite

```
frontend/
├── index.html
├── vite.config.ts                   # Tailwind 4 plugin, /api proxy, path aliases
├── tsconfig.json                    # strict: true, noUncheckedIndexedAccess
├── eslint.config.js                 # flat config, no-restricted-imports for boundaries
│
├── mocks/
│   ├── api-mock-plugin.ts           # dev-only Vite middleware; no MSW in the bundle
│   └── openapi-spec-plugin.ts       # serves /openapi.yaml from api/openapi.yaml
│
└── src/
    ├── main.tsx
    ├── App.tsx
    │
    ├── app/                         # Composition root — wiring, not features
    │   ├── providers/
    │   │   ├── AppProviders.tsx     # single nesting point for all providers
    │   │   ├── QueryProvider.tsx    # TanStack Query defaults (incl. no-cache for secrets)
    │   │   ├── ThemeProvider.tsx    # dark/light via semantic tokens
    │   │   └── DirectionProvider.tsx# <html dir/lang> ← locale.direction from API
    │   ├── router.tsx               # route table + RBAC route guards
    │   └── config.ts                # typed env access, no import.meta.env sprinkling
    │
    ├── features/                    # ◀── mirrors the backend modules 1:1
    │   ├── auth/
    │   ├── docs/                    # in-app Swagger UI (Administrators, /docs)
    │   ├── vault/                   # credential reveal — Deliverable 4
    │   │   ├── api/
    │   │   │   ├── credentials.api.ts      # typed client functions
    │   │   │   └── credentials.keys.ts     # query-key factory
    │   │   ├── hooks/
    │   │   │   ├── useRevealCredential.ts
    │   │   │   └── useAutoHideTimer.ts
    │   │   ├── components/
    │   │   │   ├── CredentialRevealCard.tsx
    │   │   │   ├── CredentialValue.tsx
    │   │   │   └── AutoHideProgress.tsx
    │   │   ├── types.ts
    │   │   └── __tests__/
    │   ├── assets/
    │   ├── identity/
    │   ├── audit/
    │   └── system/
    │
    ├── shared/                      # Used by ≥2 features. Nothing feature-specific.
    │   ├── api/
    │   │   ├── client.ts            # Axios instance: baseURL, CSRF, 401 handling
    │   │   ├── envelope.ts          # unwrap {data,meta} / throw on {errors}
    │   │   ├── errors.ts            # ApiError with typed code enum
    │   │   └── schema.d.ts          # GENERATED from api/openapi.yaml — never edited
    │   ├── auth/
    │   │   └── session.store.ts     # Zustand: current user + permissions only
    │   ├── rbac/
    │   │   ├── permissions.ts       # const union type mirroring backend permission slugs
    │   │   └── useCan.ts + Can.tsx  # declarative UI gating
    │   ├── components/ui/           # Radix + Tailwind primitives (Button, Card, Badge…)
    │   ├── hooks/                   # useCountdown, useClipboard, useOnUnmount
    │   ├── lib/                     # cn(), formatters (locale-aware), constants
    │   └── i18n/
    │       ├── index.ts             # i18next init, namespace-per-module
    │       └── locales/{en,ar,fa}/{common,vault,asset,docs}.json
    │
    └── styles/index.css             # @import "tailwindcss" + semantic design tokens
```

### 3.1 Structural justifications

| Decision | Rationale |
|---|---|
| **`features/` mirrors backend `Modules/` 1:1** | A vault change is `Modules/Vault/` + `features/vault/`. No translation step between the two mental models; onboarding cost drops sharply. |
| **Colocated `api/`, `hooks/`, `components/` per feature** | Grouping by technical role (`/components`, `/hooks`, `/api` at root) means adding one feature edits four unrelated directories and every folder grows without bound. Colocation makes features deletable. |
| **`shared/` has a strict admission rule** | A module enters `shared/` only when used by ≥2 features. Otherwise it stays in the feature. This prevents the `utils/` dumping ground. |
| **`shared/api/schema.d.ts` is generated** | `npm run api:types` regenerates it from `api/openapi.yaml`. CI fails if the file is dirty after regeneration, so the contract cannot silently drift. |
| **Query-key factories per feature** | `credentialKeys.reveal(assetId)` instead of stringly-typed `['credential', id]` arrays scattered across files. **No magic values**, and invalidation is refactor-safe. |
| **`shared/rbac` mirrors backend permission slugs as a TS union** | `'vault.credential.reveal'` is typed. A typo is a compile error, not a silently-hidden button. UI gating is UX only — the API re-authorizes every request (defense in depth). |
| **`mocks/` is a Vite dev-server plugin, not MSW** | It runs in Node inside the dev server, so no mocking code can ever reach the production bundle. Also means the browser calls relative `/api/...` URLs, which is required behind a corporate proxy. |
| **`app/` is a composition root, not a feature** | Providers, router and config are wiring. Keeping them out of `features/` keeps features independently testable. |
| **No `pages/` directory** | Routes are declared in `app/router.tsx` and point at components inside features. A parallel `pages/` tree would duplicate the feature hierarchy. **DRY.** |
| **`styles/index.css` holds semantic tokens only** | `--color-surface`, `--color-danger` — never `--blue-500` in a component. Dark mode and WCAG AA contrast are then a token-file concern, not a per-component concern. |

### 3.2 Import boundaries, enforced by ESLint

```js
// eslint.config.js
'no-restricted-imports': ['error', {
  patterns: [
    { group: ['@/features/*/**'],  message: 'Import from a feature index, not its internals.' },
    { group: ['../../*'],          message: 'Use the @/ alias instead of deep relative paths.' },
  ],
}],
```

The frontend mirror of `deptrac.yaml`: features may not reach into each other's internals, only
through their public entry point.

---

## 4. Why This Structure Survives Growth

The test of a structure is what happens on the tenth feature, not the first.

- **Adding a module** = one directory in `Modules/`, one in `features/`, one line in the module
  registry. No shared file grows.
- **Deleting a module** = deleting two directories. Deptrac immediately reports anything that
  depended on it.
- **Extracting a module to a service** = replace the `ServiceProvider` binding of its contracts
  with an HTTP client implementation. Callers, which only ever imported `Contracts/`, do not change.
- **Onboarding a developer** = "features are folders, boundaries are contracts, CI enforces both."

---

**Previous:** [Deliverable 2 — Data Model](./02-data-model.md) ·
**Next:** [Deliverable 4 — Credential Retrieval Flow](./04-credential-retrieval-flow.md)

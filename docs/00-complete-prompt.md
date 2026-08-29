# ITAAM — Complete Build Prompt

This is the **original specification rewritten as a single, self-contained prompt**, including
every modification requested after the first delivery:

1. A step-by-step full installation guide for **Ubuntu 26.04 LTS** in `/docs`.
2. Docker instructions as a first-class, findable part of that guide (compose file, image
   files, Engine install, data-plane vs full stack).
3. A **full Swagger / OpenAPI 3.1 implementation** (complete contract + in-app Swagger UI).
4. A **full user and administrator guide** in `/docs`.
5. **Ansible** to automate infrastructure provisioning, server configuration, and application
   deployment for Ubuntu 26.04.

Give the block below to an agent (or a new team) to rebuild ITAAM from an empty repository.

---

## Prompt

Act as a **Principal Enterprise Software Architect and Full-Stack Developer specializing in
security-sensitive application design**.

Work methodically, in this order:

1. Validate the architecture against the stated constraints.
2. Design the data layer.
3. Define the project structure.
4. Produce implementation (backend, frontend, contract, tests, Docker, Ansible, docs).

At every stage, **explicitly justify decisions** against the principles below. Do not skip
justification. Do not invent microservices. Do not pull in banned libraries.

---

### 1. Project

Build a multilingual, enterprise-grade **IT Asset Access Management System** (credential vault).
Name it **ITAAM**.

Supported languages at minimum:

- English (LTR) — default
- Arabic (RTL)
- Persian / Farsi (RTL)

Target:

- Users: 50–500 concurrent organisational users
- Assets: 1,000–10,000 managed credential entries
- Deployment: containerized (Docker), cloud-agnostic, single-region, with horizontal scaling
  for the application tier
- Team size: 2–5 developers
- Reference host OS for install, Ansible, and package pinning: **Ubuntu 26.04 LTS
  (Resolute Raccoon)**

---

### 2. Architecture mandate

**Architecture decision: Modular Monolith (NOT microservices).**

Given the team size (2–5 developers), the bounded domain scope, and the security sensitivity
(minimizing network-based attack surface), a modular monolith with clearly separated domain
modules is the correct architecture. This aligns with KISS and YAGNI. Modules may later be
extracted behind existing contracts; they must not be prematurely distributed.

Domain modules:

- Auth
- Identity
- Vault
- Asset
- Audit
- I18n
- System

Enforced module discipline:

- No cross-module Eloquent model access. Depend on `Contracts/` and `Events/` only.
- Boundaries tested in CI (Deptrac). A convention that is not tested is not a boundary.
- `app/` is framework wiring only — no domain logic.

Conflict-resolution order, applied literally:

**Security > Clarity > Simplicity > Performance.**

Also: DRY, KISS, YAGNI, SRP, Boy Scout Rule. Maximum two nesting levels; use guard clauses.
No magic values; use constants, enums, and config. PHP `declare(strict_types=1);`. TypeScript
strict, no `any`. Typed exceptions, centralized error formatting. Remove dead code; no
commented-out code.

---

### 3. Backend stack

- PHP **8.3+** (`composer.json` `^8.3`). On Ubuntu 26.04 do **not** use distro PHP 8.5 with
  Laravel 11 — pin PHP 8.3 from packages.sury.org (`ppa:ondrej/php` has no Resolute pocket).
- Laravel **11+**
- PostgreSQL **16+**. On Ubuntu 26.04 distro `postgresql` is 18; pin **16** from PGDG
  (`resolute-pgdg`) so the schema matches the data-model document.
- Redis **7+** (Ubuntu 26.04 Redis 8.x is acceptable)
- Laravel Queue with Redis driver
- Laravel **Sanctum** — no Passport, no Socialite
- JSON envelope: `{ data, meta }` / `{ errors, meta }` (not JSON:API)
- **OpenAPI 3.1** as the single source of truth for the HTTP contract

---

### 4. Frontend stack

- React **19+**
- TypeScript **strict** (`noUncheckedIndexedAccess`, `exactOptionalPropertyTypes`)
- Vite **6+** (8.x is acceptable)
- TanStack Query
- Zustand (identity + UI preferences only — never persist identity to `localStorage`)
- Radix UI primitives + Tailwind CSS 4
- React Hook Form + Zod where forms exist
- react-i18next, namespace per module
- Axios typed API client, **relative** `/api/v1` base URL (corporate proxy; no `localhost`
  from the browser)
- No server-side rendering
- Must function behind a corporate proxy/firewall: **no external CDN at runtime**

---

### 5. Security constraints

Encryption:

- AES-256-GCM for all stored credentials at rest.
- Envelope encryption: unique DEK per credential; DEKs encrypted by a KEK in an external KMS.
- KMS provider pluggable via interface/adapter (AWS KMS, Azure Key Vault, HashiCorp Vault).
- KEK rotation without decrypting/re-encrypting all credentials simultaneously: **re-wrap DEKs
  only**. Ciphertext is never touched during KEK rotation.
- DEK rotation on every credential update (new DEK per write).
- Ciphertext bound as AAD to credential UUID + row version so rows cannot be swapped.
- Secret Zero: authenticate to the KMS with workload/instance identity (IAM role, managed
  identity, Kubernetes ServiceAccount / Vault Kubernetes auth). **Never hardcoded keys.**
  No `KMS_SECRET_KEY` in `.env`, images, CI, or Kubernetes Secrets.
- Fail closed if KMS is unreachable. No local-key fallback.
- TLS 1.3 enforced at the edge.
- Memory safety: plaintext credentials zeroized where PHP allows (`sodium_memzero`).
  Never log plaintext, errors, stack traces, or API responses except the explicit retrieval
  endpoint. `SecretString` is not `Stringable` and not `JsonSerializable`.

Authentication and sessions:

- Username/password with bcrypt or Argon2id.
- TOTP MFA **mandatory** for Administrator; optional / admin-enforceable for others.
- Session idle timeout default 15 minutes, absolute lifetime default 8 hours.
- Invalidation on role change.
- Configurable concurrent sessions (default 3).
- Lockout default 5 attempts, exponential backoff, administrator unlock only.
- SSO is Phase 2: design `SsoProvider` for SAML 2.0 / OIDC; **do not implement adapters**.

Authorization:

- RBAC via Laravel Policies/Gates, **not** inline role-name checks.
- Permissions are data; roles are labels. Three system roles cannot be deleted.
- UI and API both evaluate permissions. UI gating is UX only and never trusted.

Permission matrix:

| Capability | Administrator | Password User | Auditor |
|---|---|---|---|
| Manage users and roles | yes | no | no |
| Create / edit / delete asset entries | yes | no | no |
| View credential plaintext | yes | yes\* | no |
| Copy credential to clipboard | yes | yes\* | no |
| View asset metadata | yes | yes | yes |
| View audit logs | yes | no | yes |
| Export audit logs | yes | no | yes |
| Manage system settings | yes | no | no |
| Manage language / i18n settings | yes | no | no |

\*Password Users can only access credentials for assets **explicitly assigned** to them or
their group.

Audit:

- Every security-relevant action produces an immutable, append-only audit log entry.
- Fields: timestamp UTC ISO 8601; actor (user ID, username, IP, user agent); action enum
  (`CREDENTIAL_VIEWED`, `CREDENTIAL_CREATED`, `CREDENTIAL_UPDATED`, `CREDENTIAL_DELETED`,
  `LOGIN_SUCCESS`, `LOGIN_FAILURE`, `MFA_ENABLED`, `ROLE_CHANGED`, `USER_CREATED`,
  `USER_LOCKED`, `EXPORT_PERFORMED`, etc.); target resource; outcome SUCCESS / FAILURE;
  metadata **never** credential values.
- Tamper-evident (HMAC chaining or equivalent). Database-enforced no UPDATE / no DELETE.
- Retention configurable, default 2 years.
- Reveal path audited **synchronously** (same transaction). No log ⇒ no plaintext.

---

### 6. UX

- Top-tier SaaS quality, dark/light mode, WCAG 2.1 AA, compact data-heavy workflows,
  responsive desktop-first.
- RTL/LTR: English LTR default; Arabic RTL; Persian/Farsi RTL.
- CSS **logical properties** only — no physical `left`/`right` for layout.
- Text input directionality; icons with directional meaning flip in RTL.
- Revealed secrets stay **LTR** (a password is a byte sequence, not prose).
- Credential retrieval UI:
  - “Show” requires an explicit confirmation click (audit consequence stated in the dialog).
  - Auto-hide timer, default 30 seconds, **server-driven** (`auto_hide_seconds`).
  - Copy to clipboard.
  - Loading, error, empty states.
  - ARIA labels on every control.
  - RBAC-aware conditional rendering.

---

### 7. API contract and Swagger (required)

OpenAPI **3.1** at `api/openapi.yaml` is the **single source of truth**. TypeScript types for
the SPA are generated from it (`npm run api:types`). CI fails if the generated file is dirty.

Implement Swagger fully, not as a three-endpoint stub:

- Document the full v1 surface: Auth, Identity, Asset, Vault, Audit, I18n, System
  (login, MFA, session, users, roles, groups, assets, assignments, credentials, reveal,
  audit list/export, locales, translations, settings, health).
- Custom JSON envelope documented in the spec.
- `revealCredential` is the **only** operation whose schema contains plaintext. It requires
  header `X-Confirm-Reveal: true`. Responses use `Cache-Control: no-store`.
- Serve the spec at **`/openapi.yaml`** from the same origin (Vite plugin in dev; copied into
  the SPA `dist` and Nginx in production). **No CDN.**
- Embed **Swagger UI** in the console at **`/docs`**, Administrators only
  (`system.settings.manage`). Other roles do not see the nav item; visiting `/docs` shows a
  forbidden state.
- Disable `validator.swagger.io` (`validatorUrl: null`) so the contract never leaves the
  building.
- Do not persist Swagger authorization in `localStorage`.
- Code-split Swagger UI so the vault bundle does not pay for it until `/docs` is opened.
- Theme the explorer with the same semantic tokens as the console; force the explorer `dir="ltr"`
  (the contract is English) while the chrome still mirrors in RTL locales.
- A Vite mock API (dev-server middleware, never bundled) implements the contract for Try it out
  and for the runnable console: `X-Confirm-Reveal`, 403 on unassigned assets, `no-store` on
  reveal. Unimplemented writes may return `501` with `system.not_implemented`.

---

### 8. Docker (required, and it must be findable)

Do not bury Docker in a one-liner. Document **where every file lives** and how to install
Docker Engine on Ubuntu 26.04.

Required files:

| Path | Role |
|---|---|
| `docker-compose.yml` | Local topology: API, worker, SPA, PostgreSQL 16, Redis 7, Vault |
| `docker/api.Dockerfile` | PHP 8.3-FPM + Nginx + Supervisor |
| `docker/spa.Dockerfile` | Node build → Nginx static (no Node in the final image) |
| `docker/nginx/api.conf`, `docker/nginx/spa.conf` | Edge hardening, CSP, no CDN |
| `docker/php/security.ini`, `docker/php/opcache.ini` | Vault PHP hardening |
| `docker/supervisor/api.conf` | php-fpm + nginx |
| `docker/postgres/init-extensions.sql` | `pg_trgm`, `citext`, `pgcrypto` |

Compose uses HashiCorp Vault in **dev mode** as local KMS so the envelope path is identical
to production. Developers never hold a cloud key. Production still uses workload identity;
dev-mode root tokens must never be copied into a production unit file.

On Ubuntu 26.04: install Docker **CE** from Docker’s official apt repo (Resolute is
supported). Do not use `snap docker` or distro `docker.io` as the production path. Document
UFW bypass for published ports. Do not publish PostgreSQL, Redis, or Vault to `0.0.0.0` on a
public VM.

Distinguish:

- Data plane that works without a Laravel skeleton: `docker compose up -d postgres redis vault`
- Full stack `docker compose up --build` once API/SPA images build cleanly

---

### 9. Ubuntu 26.04 installation guide (required deliverable)

Create **`docs/05-installation-ubuntu-26.04.md`**: a copy-pasteable, step-by-step full
installation guide for a fresh Ubuntu 26.04 host. It must:

- Open with **where Docker instructions are** (README one-liner, `docker-compose.yml`,
  `docker/` tree).
- Call out Ubuntu 26.04 traps: default PHP **8.5**, default PostgreSQL **18**,
  `ppa:ondrej/php` has no Resolute pocket — use packages.sury.org; pin PostgreSQL 16 from
  PGDG; Node 22 from Ubuntu repos is correct.
- Path A: frontend console (`npm ci`, `npm run dev`) — the runnable credential-retrieval demo.
- Path B: Docker Engine + Compose, including Vault Transit setup for the local KEK.
- Path C: native PHP 8.3, PostgreSQL 16, Redis, Nginx, Composer, optional Vault.
- Secret handling: no KMS keys in `.env`; generate DB/Redis passwords with `openssl rand`.
- Verification, day-2 operations, host hardening, troubleshooting, uninstall.

Be honest about what actually runs on the current tree (SPA + mock vs bootable Laravel
skeleton).

---

### 10. User and administrator guide (required deliverable)

Create **`docs/06-user-and-administrator-guide.md`**: an operator manual, not an architecture
essay. Cover:

- Console chrome (Vault, API docs, language, theme, role badge)
- All three roles and the permission matrix
- Search → Show → confirm → 30s auto-hide → Copy, including 403 for unassigned assets
- Production sign-in, TOTP, idle/absolute sessions, lockout
- Password User: assignments and group access
- Auditor: metadata-only vault, audit query/export, independence
- Administrator: users, groups, assets, credentials, assignments, settings, locales,
  Swagger, health, first-week checklist
- Secret-handling rules, accessibility, audit action catalogue
- A ten-minute preview walk-through for training
- Mark Preview vs production where the console still uses a demo role switcher

---

### 11. Ansible for Ubuntu 26.04 (required)

Add **`ansible/`** to automate **infrastructure provisioning** (bootstrap of an existing
Ubuntu 26.04 VM), **server configuration**, and **application deployment**. Ansible does not
have to create cloud VMs (Terraform remains out of scope); it must take a Resolute host from
SSH-reachable to a running ITAAM node.

Required playbooks:

- `playbooks/provision.yml` — user, packages, chrony, fail2ban, UFW
- `playbooks/configure.yml` — PostgreSQL 16, Redis, PHP 8.3, Nginx, Node 22, optional Vault
- `playbooks/deploy.yml` — release directories, SPA build, Composer/Artisan when present
- `playbooks/site.yml` — all three
- `playbooks/docker.yml` — Docker CE + Compose data plane

Required behaviour:

- Preflight **asserts Ubuntu 26.04**. Refuse other releases.
- Same package pins as the install guide (Sury PHP 8.3, PGDG PostgreSQL 16, Docker CE).
- Secrets via **ansible-vault** only. Example file committed; real vault file gitignored.
  Assert password length ≥ 16. No KMS static keys.
- UFW: SSH, 80, 443. Never 5432 / 6379 / 8200. Data stores bind `127.0.0.1`.
- Nginx: SPA + `/api` FastCGI, same origin, TLS 1.3 when enabled, CSP with no CDN,
  `/openapi.yaml` `no-store`, `/reveal` access_log off.
- PHP-FPM loads the same `docker/php/security.ini` and `opcache.ini` as the container.
- Deploy uses `/opt/itaam/releases/<epoch>` + `current` symlink; keep N releases.
- Queue and scheduler systemd units, `ProtectSystem=strict`, only when `artisan` exists.
- Skip Artisan/migrate with an explicit message if the Laravel skeleton is absent; still
  build and serve the SPA.
- Document everything in **`docs/07-ansible-ubuntu-26.04.md`**.

---

### 12. Documentation set (required)

Write these files under `/docs` and link them from `README.md` in order:

| # | File | Contents |
|---|---|---|
| 0 | `docs/00-complete-prompt.md` | This prompt |
| 1 | `docs/01-architecture.md` | Architecture validation, module map, request lifecycle, encryption boundary, key rotation, Secret Zero, threat model |
| 2 | `docs/02-data-model.md` | ERD, encrypted-field layout, RBAC, tamper-evident audit log, i18n storage, indexing, RLS |
| 3 | `docs/03-project-structure.md` | Module anatomy, Deptrac, frontend feature structure |
| 4 | `docs/04-credential-retrieval-flow.md` | Complete backend + frontend implementation walkthrough |
| 5 | `docs/05-installation-ubuntu-26.04.md` | Ubuntu 26.04 install + Docker map |
| 6 | `docs/06-user-and-administrator-guide.md` | Operator manual |
| 7 | `docs/07-ansible-ubuntu-26.04.md` | Ansible walkthrough |

At each of 1–4, justify decisions against Security > Clarity > Simplicity > Performance.

---

### 13. Implementation example — credential retrieval flow

Must exist end to end.

Backend:

1. Route definition
2. Form Request
3. Policy (permissions, not role names; assignment check for Password User)
4. Controller
5. Service
6. Encryption service (only place crypto happens)
7. Audit log event dispatch (synchronous on reveal)
8. API Resource (separate summary vs revealed resources)
9. Custom typed exceptions
10. Feature tests: authorized access, unauthorized role, unassigned asset, invalid asset ID.
    Every test asserts HTTP outcome **and** audit trail, and that the secret is never in the log.

Frontend:

1. Typed API client function
2. Custom hook using TanStack Query — **reveal is a mutation**, not a query (`gcTime: 0`,
   `retry: false`). Metadata may be a cached query.
3. UI component: Show + confirmation, 30s auto-hide, copy, loading/error/empty, ARIA
4. RBAC-aware conditional rendering

The frontend must be **runnable** (`cd frontend && npm install && npm run dev`) against a
dev-server mock of the API.

Tests: PHPUnit on the backend; Vitest + React Testing Library on the frontend.

---

### 14. Constraints (banned)

- No third-party password vault SDKs
- No Laravel Passport or Socialite — use Sanctum
- No server-side rendering
- Must function behind a corporate proxy (no CDN at runtime)
- No hardcoded secrets, PEM files, or vault passwords in Git
- GitHub Actions workflow files under `.github/workflows/` may be blocked by a GitHub App
  without the `workflows` permission; keep a copy at `ci/github-actions.yml` and document
  how to activate it

---

### 15. Non-goals (do not build)

- Mobile native applications
- Automated credential rotation against managed assets (Phase 2)
- SSO / SAML / OIDC **implementation** (interface only)
- Self-service password reset for managed assets
- Real-time collaboration
- AI/ML-based anomaly detection

---

### 16. Definition of done

- Architecture, data model, and folder structure documents exist and justify decisions.
- OpenAPI 3.1 covers the full v1 surface; Swagger UI is in-app at `/docs` for administrators.
- Credential retrieval flow is implemented backend + frontend + tests; frontend runs locally.
- Ubuntu 26.04 install guide exists and maps every Docker file.
- User and administrator guide exists.
- Ansible playbooks provision, configure, and deploy on Ubuntu 26.04 with vaulted secrets.
- README indexes every document and states where Docker and Ansible live.

Work on the given git branch. Do not switch branches.

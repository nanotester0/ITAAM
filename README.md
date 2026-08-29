# ITAAM — IT Asset Access Management System

A multilingual, enterprise-grade credential vault for organisational IT assets: network hardware,
servers, cloud accounts, and applications.

Architecture, data model, and a complete reference implementation of the credential retrieval flow.

---

## Documentation

Read in order — each deliverable justifies its decisions against the stated principles.

| | Deliverable | Contents |
|---|---|---|
| 0 | **[Complete build prompt](docs/00-complete-prompt.md)** | Original specification rewritten with every later requirement (Ubuntu 26.04 install, Docker map, Swagger, operator guide, Ansible) |
| 1 | **[Architecture Overview](docs/01-architecture.md)** | Architecture validation, module map, communication patterns, request lifecycle, the encryption boundary, key rotation, Secret Zero, threat model |
| 2 | **[Database Schema & Models](docs/02-data-model.md)** | ERD, encrypted-field layout, RBAC tables, tamper-evident audit log, categorisation, i18n storage, indexing strategy |
| 3 | **[Project Folder Structure](docs/03-project-structure.md)** | Module anatomy, enforced boundaries, frontend feature structure |
| 4 | **[Credential Retrieval Flow](docs/04-credential-retrieval-flow.md)** | Complete backend + frontend implementation walkthrough |
| 5 | **[Installation — Ubuntu 26.04 LTS](docs/05-installation-ubuntu-26.04.md)** | Step-by-step host install, Docker Engine + Compose, native PHP 8.3 / PostgreSQL 16 / Redis |
| 6 | **[User and Administrator Guide](docs/06-user-and-administrator-guide.md)** | Console, roles, reveal/copy, sessions, Password User, Auditor, Administrator operations |
| 7 | **[Ansible — Ubuntu 26.04](docs/07-ansible-ubuntu-26.04.md)** | Provision, configure, and deploy with Ansible (native PHP-FPM or Docker Engine) |

The API contract lives in **[`api/openapi.yaml`](api/openapi.yaml)** (OpenAPI 3.1) and is the single
source of truth from which the SPA's TypeScript types are generated. Interactive **Swagger UI** is
embedded in the console at **`/docs`** (Administrators only), loading that same file from
`/openapi.yaml` — same origin, no CDN, no `validator.swagger.io`.

---

## Run the credential retrieval flow

The frontend is fully runnable. A dev-server middleware mock reproduces the API contract —
including the `X-Confirm-Reveal` requirement, the RBAC denial for unassigned assets, and
`Cache-Control: no-store` — so the flow exercises real behaviour rather than a happy path.

```bash
cd frontend
npm install
npm run dev          # http://localhost:5173
```

Things worth trying:

- **Reveal a credential** — select `core-sw-01`, click *Show*, confirm, watch the 30-second
  auto-hide countdown.
- **Switch to Arabic or Persian** (header) — the layout mirrors via CSS logical properties, while
  the credential value itself stays LTR because a password is a byte sequence, not prose.
- **Switch role to Auditor** (header) — reveal and copy controls disappear; metadata remains.
- **Switch to Password User, then open `edge-fw-01` or `aws-prod`** — assets not assigned to the
  viewer return a 403 and the UI shows an authorization error rather than a secret.
- **Toggle light/dark** — semantic colour tokens only; contrast ratios are documented in
  `src/styles/index.css`.
- **API docs (Administrator)** — header → *API docs*, or `http://localhost:5173/docs`. Try it out
  talks to the mock at `/api/v1`. Reveal still requires `X-Confirm-Reveal: true`. Switch to
  Auditor and the nav item disappears.

```bash
npm run test         # 14 behaviour-level tests, all passing
npm run typecheck    # TypeScript strict, zero errors
npm run lint         # ESLint strict-type-checked, zero errors
npm run build        # production bundle
```

Full stack (requires Docker). **Where the Docker files live:**

| File | Role |
|---|---|
| [`docker-compose.yml`](docker-compose.yml) | Local topology: API, worker, SPA, PostgreSQL 16, Redis 7, Vault |
| [`docker/api.Dockerfile`](docker/api.Dockerfile) | PHP 8.3-FPM + Nginx + Supervisor |
| [`docker/spa.Dockerfile`](docker/spa.Dockerfile) | Node build → Nginx static |
| [`docker/nginx/`](docker/nginx/) · [`docker/php/`](docker/php/) · [`docker/postgres/`](docker/postgres/) | Runtime hardening and DB extensions |

Install Docker Engine on Ubuntu 26.04 and bring the stack up with the
**[Ubuntu 26.04 installation guide](docs/05-installation-ubuntu-26.04.md)** (Path B). Short form:

```bash
docker compose up -d postgres redis vault   # data plane (works on this branch)
docker compose up --build                   # full stack, once API/SPA images build
# SPA http://localhost:5173 · API http://localhost:8080
```

Ansible (Ubuntu 26.04 VM over SSH) — see **[docs/07-ansible-ubuntu-26.04.md](docs/07-ansible-ubuntu-26.04.md)**:

```bash
cd ansible
ansible-galaxy collection install -r requirements.yml
ansible-playbook playbooks/site.yml -i inventories/staging/hosts.yml --ask-vault-pass
```

---

## Stack

| Layer | Choice |
|---|---|
| Backend | PHP 8.3, Laravel 11, Sanctum (SPA tokens) |
| Database | PostgreSQL 16 — `jsonb`, row-level security, partitioned audit log |
| Cache / queue / sessions | Redis 7 |
| Frontend | React 19, TypeScript strict, Vite, Tailwind CSS 4, Radix UI |
| Server state | TanStack Query · Client state: Zustand (identity + UI preferences only) |
| i18n | react-i18next, namespace per module — English (LTR), Arabic (RTL), Persian (RTL) |
| Contract | OpenAPI 3.1 → generated TypeScript types · in-app Swagger UI |
| Delivery | Multi-stage Docker, Ansible (Ubuntu 26.04), Kubernetes-ready, GitHub Actions |

> **CI:** the pipeline lives at [`ci/github-actions.yml`](ci/github-actions.yml). Copy it to
> `.github/workflows/ci.yml` to activate — it is kept outside that directory on this branch only
> because the integration that pushed it lacks the GitHub `workflows` permission scope.

---

## Security model at a glance

| Control | Implementation |
|---|---|
| **Encryption at rest** | AES-256-GCM envelope encryption; unique DEK per credential, wrapped by a KMS-held KEK |
| **Ciphertext binding** | Credential UUID + row version bound as AAD — ciphertext cannot be moved between rows |
| **Key rotation** | KEK rotation re-wraps DEKs only; **no credential is ever decrypted during rotation** |
| **Secret Zero** | Workload identity (IRSA / managed identity / Kubernetes auth). No static key exists to steal |
| **Plaintext handling** | `SecretString` — non-stringable, non-serialisable, zeroized with `sodium_memzero` in a `finally` |
| **Authorization** | Policy-based, permission-driven (not role-name checks), enforced at API *and* UI |
| **Audit** | Append-only, HMAC-chained, database-enforced immutability; the reveal path is written **synchronously** so an unlogged reveal is impossible |
| **Sessions** | 15-minute idle, 8-hour absolute, mandatory MFA for administrators, concurrent-session cap |
| **Defense in depth** | PostgreSQL row-level security as a backstop behind the application policy |

Full threat model: [docs/01-architecture.md §7](docs/01-architecture.md#7-threat-model-summary).

---

## Repository layout

```
api/openapi.yaml            OpenAPI 3.1 contract (source of truth; Swagger UI at /docs)
backend/                    Laravel modular monolith
  app/                      Framework wiring only — no domain logic
  Modules/                  Auth · Identity · Vault · Asset · Audit · I18n · System
  deptrac.yaml              Module boundaries, enforced in CI
frontend/                   React SPA (runnable)
  src/features/             Mirrors the backend modules 1:1
  src/shared/               api client · rbac · ui · i18n · hooks
  mocks/                    Dev-only API mock (Vite middleware, never bundled)
docker/                     Multi-stage Dockerfiles, Nginx + PHP hardening
docs/                       Architecture, install, operator guide, Ansible
ansible/                    Ubuntu 26.04 provision / configure / deploy
ci/github-actions.yml       Lint → static analysis → tests → SAST → image scan
```

---

## Scope

**Built:** modular monolith architecture, complete data model, envelope encryption with pluggable
KMS, RBAC policies, tamper-evident audit logging, and a full working implementation of the
credential retrieval flow (backend + frontend + tests).

**Interface only, per specification:** SSO / SAML 2.0 / OIDC (`Auth/Contracts/SsoProvider`).

**Explicitly out of scope:** mobile apps, automated credential rotation, self-service password
reset for managed assets, real-time collaboration, ML anomaly detection.

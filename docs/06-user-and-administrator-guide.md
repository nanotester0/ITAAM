# ITAAM User and Administrator Guide

How to use the IT Asset Access Management System day to day. Architecture and install
are elsewhere; this document is the operator manual.

| Audience | Start at |
|---|---|
| Anyone opening the console for the first time | [§2 The console](#2-the-console) |
| Password User | [§4 Retrieving a credential](#4-retrieving-a-credential) then [§6](#6-password-user) |
| Auditor | [§7](#7-auditor) |
| Administrator | [§8](#8-administrator) |
| Security / compliance reviewer | [§3 Roles](#3-roles-and-what-they-may-do) and [§11](#11-what-the-audit-log-records) |

Related:

- Install the host: [Installation — Ubuntu 26.04](./05-installation-ubuntu-26.04.md)
- HTTP contract: [`api/openapi.yaml`](../api/openapi.yaml) and in-app Swagger at `/docs`
- Why reveal works this way: [Credential retrieval flow](./04-credential-retrieval-flow.md)

---

## 1. What ITAAM is

ITAAM is a **credential vault for organisational IT assets**: network hardware, servers,
cloud accounts, and applications. It is not a personal password manager and not a
self-service reset portal.

You search for an asset, you see **metadata** (name, type, hostname, labels), and — if
you are allowed — you **reveal** one secret at a time. The secret is decrypted for that
request only, shown on screen for a short window (default **30 seconds**), then hidden.
A permanent audit entry is written **before** the secret is returned.

What ITAAM never does:

- Email you a password.
- Store plaintext in the database, in logs, or in the browser’s cache.
- Let a Password User open credentials for assets they were not assigned.
- Let an Auditor see or copy a secret.
- Speak SAML/OIDC yet (the interface exists; Phase 2).

### 1.1 Two layers of “the product”

Be precise about which screen you are on.

| Layer | What it is | What you can do today |
|---|---|---|
| **Console** (`/` after `npm run dev`) | The working vault UI | Search assets, reveal/copy with confirmation, Arabic/Persian RTL, dark/light, role demo |
| **API contract** (`/docs`, OpenAPI 3.1) | The full HTTP surface | Auth, users, groups, assets, credentials, assignments, audit, settings. Some writes return `501` on the development mock until the Laravel skeleton is booted |

This guide describes **intended production behaviour**. Where the current console is a
preview (role switcher instead of a login form), that is called out as **Preview**.

---

## 2. The console

### 2.1 Open it

After [Path A in the install guide](./05-installation-ubuntu-26.04.md#4-path-a--frontend-console-works-today):

```
http://127.0.0.1:5173
```

Behind a corporate reverse proxy the address is whatever your organisation publishes.
The browser only ever calls **relative** `/api/v1/...` URLs, so it works without a
public hostname and without a CDN.

**Preview.** There is no login page. The header seeds a demonstration session as
**Ava Rahimi**, Administrator. Use the role selector to act as the other two roles.
In production, identity comes from `GET /api/v1/auth/session` after username/password
(and TOTP for administrators).

### 2.2 Chrome (every page)

Left to right (mirrored in Arabic and Persian):

| Control | What it does |
|---|---|
| **ITAAM** name | Product identity |
| **Vault** | Asset search and credential cards (`/`) |
| **API docs** | Swagger UI (`/docs`). **Administrators only** — hidden for other roles |
| **Role** | Preview only. Administrator / Password User / Auditor |
| **Language** | English (LTR), العربية (RTL), فارسی (RTL) |
| **Sun / moon** | Light / dark. Preference is stored locally; it is not a secret |
| **Role badge** | Reminds you which permission set is active |

### 2.3 Language and direction

- English is the default and is left-to-right.
- Arabic and Persian switch the **chrome** to right-to-left using CSS logical
  properties. You do not get a second stylesheet.
- A **password is a byte sequence**, not prose. The revealed value stays left-to-right
  so characters are not visually reordered. Copy/paste still yields the real secret.

Pick the language from the header. In production the administrator can enable or
disable locales; the SPA reads direction from locale data, never from `if (locale === 'ar')`.

### 2.4 Colour theme

Toggle with the sun/moon button. Contrast is designed for WCAG 2.1 AA. Theme is the
one piece of UI state kept in `localStorage` — a colour scheme has no security value.
Identity is **never** written there.

---

## 3. Roles and what they may do

Roles are labels. **Permissions** are what the API and the UI actually check. The
three system roles cannot be deleted (deleting Administrator would lock the organisation
out of its own vault).

| Capability | Administrator | Password User | Auditor |
|---|---|---|---|
| Manage users and roles | yes | no | no |
| Create / edit / delete assets | yes | no | no |
| View asset metadata | yes | yes | yes |
| Reveal credential plaintext | yes (any asset) | yes, **assigned assets only** | no |
| Copy credential to clipboard | yes | yes, assigned only | no |
| View audit logs | yes | no | yes |
| Export audit logs | yes | no | yes |
| Manage system settings | yes | no | no |
| Manage locales / i18n | yes | no | no |
| Open API docs (`/docs`) | yes | no | no |
| MFA | **mandatory** | optional / admin-enforceable | optional / admin-enforceable |

The Password User footnote from the specification, applied literally:

> Password Users can only access credentials for assets explicitly assigned to them
> or their group.

Hiding a button in the UI is **not** security. The API re-authorizes every request.
A user who forges a Show button still gets HTTP 403 and an audit entry.

---

## 4. Retrieving a credential

This is the primary workflow for Administrator and Password User.

### 4.1 Find the asset

1. The left pane is **Search assets**.
2. Type a fragment of the **name**, **hostname**, or a **tag** (for example `core`,
   `10.20`, `database`). Search is substring/trigram, not full-text English.
3. Click a row. The right pane loads that asset’s credential **metadata** — labels,
   types, usernames, rotation dates. **No secret is transferred yet.**

Demo inventory (Preview):

| Asset | Type | Assigned to the demo viewer? |
|---|---|---|
| `core-sw-01 · Distribution Switch` | Network device | yes |
| `edge-fw-01 · Perimeter Firewall` | Network device | **no** |
| `app-db-primary · PostgreSQL 16` | Server | yes |
| `aws-prod · Root Billing Console` | Cloud account | **no** |
| `grafana-stage · Observability` | Application | yes |

### 4.2 Read the card (still no secret)

Each card shows:

- Label (for example `Console — enable secret`)
- Username hint (not treated as confidential)
- Type: Password, API key, SSH key, or Certificate
- Last rotation, or “Never rotated”

An Auditor stops here. Show and Copy are replaced by **Reveal not permitted**.

### 4.3 Show — confirmation is mandatory

1. Click **Show**.
2. Read the confirmation: the credential will be decrypted **and this action will be
   recorded in the audit log against your account**.
3. Click **Reveal credential**, or **Cancel**.

There is no “don’t ask again.” A prefetch, a speculative GET, or a chat-client URL
preview cannot decrypt: the API requires the header `X-Confirm-Reveal: true`, which
only the confirmed click sends.

While decrypting, the button reads **Decrypting**.

### 4.4 While the secret is visible

- The value appears in a monospace field, always LTR.
- A countdown (**Hides in Ns**) runs. Default is **30 seconds**, configured by an
  administrator (`vault.reveal.auto_hide_seconds`, range 5–300). The client does not
  pick the duration.
- **Copy** becomes enabled. It writes to the system clipboard and flashes **Copied**.
- **Hide** conceals the value immediately and cancels the timer.
- Navigating away, switching asset, or closing the tab destroys the value. It is not
  in React Query’s cache, not in Zustand, not in `localStorage`.

If you leave the tab in the background, the timer still expires against wall-clock
time. A throttled browser timer cannot leave a secret on screen indefinitely.

### 4.5 When reveal is refused

| What you see | Meaning | What to do |
|---|---|---|
| **You are not assigned to this asset.** | Password User, no assignment (or expired) | Ask an administrator for an assignment. Do not retry in a loop — every denial is audited |
| **This credential no longer exists.** | Deleted or wrong id | Refresh the asset |
| **Integrity check failed. Security has been notified.** | GCM tag mismatch — possible tampering | Stop. This is not a retry-able error |
| **The key service is unavailable. Try again shortly.** | KMS unreachable. ITAAM fails closed | Wait; do not paste secrets into a ticket |
| **Reveal not permitted** (no Show button) | Your role cannot reveal | Expected for Auditor |

Try Preview: switch to **Password User**, open `edge-fw-01` or `aws-prod`, click Show
and confirm. You get the assignment error. The secret never appears.

### 4.6 Rate limit

Reveals are limited per user (default **10 per minute**). Hitting the cap returns HTTP
429. Wait; do not script around it. The limit exists so a stolen session cannot bulk
export the vault.

---

## 5. Sign-in, sessions, and lockout

**Preview.** The console skips this screen. The following is production behaviour
from the Auth module and OpenAPI contract.

### 5.1 Sign in

1. Open the ITAAM URL over HTTPS (TLS 1.3 at the edge).
2. Enter **username** and **password**. Passwords are stored as Argon2id hashes.
3. Rate limit: **5 attempts per minute per IP** on the login route.
4. **Administrator:** password success issues a *partial* session. You must enter a
   six-digit TOTP before any other route. That is not optional and not
   administrator-overridable.
5. **Password User / Auditor:** MFA if the administrator enforced it on the account;
   otherwise the session is full immediately.

Failed passwords increment a counter. After **5** failures the account **locks** with
exponential backoff. Unlock is an administrator action (`POST /users/{id}/unlock`).
You cannot self-service unlock.

### 5.2 Session lifetime

| Rule | Default | Notes |
|---|---|---|
| Idle timeout | **15 minutes** | No activity → 401. Re-authenticate |
| Absolute lifetime | **8 hours** | Even a busy session dies. Re-authenticate |
| Concurrent sessions | **3** | Oldest sessions are invalidated when the cap is exceeded |
| Role change | immediate | Every session for that user is flushed |

Do not “keep me logged in.” There is no such control. Close the browser when you
leave a shared workstation.

### 5.3 Sign out

Use **Log out** when the chrome exposes it (production). It invalidates the Sanctum
cookie. Closing the tab is not a substitute if someone else can use the same browser
profile within the idle window.

---

## 6. Password User

You retrieve secrets for the assets your team is responsible for. You cannot invite
users, edit the inventory, or read the audit log.

### 6.1 Daily loop

1. Sign in (and MFA if enforced).
2. Search for the device, server, or application.
3. Confirm the hostname and environment (Production is marked distinctly).
4. Reveal only the credential you need, copy it, paste it into the target system,
   then **Hide** or wait for auto-hide.
5. Sign out when finished.

### 6.2 Assignments

Access is **per asset**, not “everything in production.” An administrator (or a group
you belong to) must hold a `reveal_credential` assignment that has not expired.

If Show fails with **You are not assigned to this asset**:

- You may still be looking at the right box — you are simply not on its access list.
- Ask an administrator. Tell them the asset name, not a guessed password.
- Do not ask a colleague to reveal it on a screen-share and leave it up.

Group membership is the scalable path: “Network operations” sees every switch they
are assigned as a group, without a row per person per device.

### 6.3 What you must not do

- Paste a revealed secret into Slack, email, a ticket, or a screenshot.
- Store it in a browser password manager that syncs off-corporate devices, unless
  that is an approved organisational control.
- Shoulder-surf an Administrator session and use their role selector (Preview) or
  their unlocked workstation (production).
- Retry a 403 in a script. That is a probing pattern; it is logged.

---

## 7. Auditor

You prove who did what, without ever holding the keys.

### 7.1 What you see in the vault

- The same asset search as everyone else.
- Credential **metadata**: label, type, username hint, rotation date.
- **Reveal not permitted** instead of Show/Copy.

You cannot decrypt. The UI hides the controls; the API would 403 and audit the denial
if they were invoked anyway.

### 7.2 Audit log (production / API)

Requires `audit.log.view`.

Typical questions:

| Question | Filter |
|---|---|
| Who revealed `core-sw-01` last night? | `action=CREDENTIAL_VIEWED`, time range, then match `target_id` |
| Was a lockout real or an attack? | `LOGIN_FAILURE`, `USER_LOCKED` |
| Did an export leave the building? | `EXPORT_PERFORMED` |
| Was a reveal denied? | `CREDENTIAL_VIEWED` is success-only on the happy path; denials are recorded as failure outcomes on the same family of events |

Each row has:

- Timestamp UTC, ISO 8601
- Actor (user id, username snapshot, IP, user agent)
- Action enum
- Outcome `success` / `failure`
- Target type and id
- `context` — field **names**, never secret values

The log is **append-only**. Nobody, including an administrator with database access
using the application role, can `UPDATE` or `DELETE` a row. Tampering breaks an HMAC
chain; verification is a maintenance command, not a UI toggle.

### 7.3 Export

Requires `audit.log.export`. Produces CSV. The export itself writes `EXPORT_PERFORMED`.
Treat the file as controlled: it names people and assets, even though it contains no
passwords.

Default retention is **2 years** (730 days), configurable. Older partitions are
dropped as a whole; that is the only deletion path and it uses a separate database
role.

### 7.4 Independence

Do not share an Administrator account “just to look at settings.” Use an Auditor
identity. If you must be both people, use two accounts — role change in production
kills sessions, and mixing duties contaminates the trail.

---

## 8. Administrator

You run the vault: people, inventory, secrets, policy, and the contract explorer.
You can reveal **any** credential (`vault.credential.reveal_any`) without an
assignment. That power is why MFA is mandatory and why every reveal is logged
synchronously.

### 8.1 First-week checklist

1. Enrol TOTP before you do anything else. A password-only Administrator session is
   a partial session and cannot reach the vault.
2. Confirm locales: English plus Arabic and/or Persian if those teams will use the
   console. Set `i18n.default_locale`.
3. Review session and lockout settings (defaults below) and change them only with a
   recorded reason.
4. Create **groups** that match how work is actually done (Network operations,
   Database administrators), then assign assets to groups, not to individuals,
   unless the access is exceptional.
5. Create Password Users and Auditors. Never share the built-in Administrator
   identity.
6. Store the first production credentials **after** KMS health is green
   (`GET /system/health` must show `database`, `redis`, and `kms` all `ok`).
7. Run a reveal on a low-value test asset and confirm the audit row exists.

### 8.2 Users

API: `GET/POST /users`, `PATCH /users/{id}`, `POST /users/{id}/lock`,
`POST /users/{id}/unlock`. Permission: `identity.user.manage`.

**Invite**

- Username, email, display name, one or more roles, preferred locale.
- Status starts as `invited` until they complete first sign-in (production).
- Administrators are MFA-enforced by role; you cannot turn that off.

**Change a role**

- `PATCH` with a new `roles` array.
- **Every session for that user is invalidated immediately.** Tell them they will
  have to sign in again. This is intentional: a demotion must not leave a vault
  session alive.

**Lock / unlock**

- Lock when someone leaves, when a device is stolen, or when lockout has already
  fired and you have verified it was not the real person.
- Unlock is the only way out of a lockout. There is no email magic link.

**Statuses:** `active`, `invited`, `disabled`, `locked`.

Do not delete Administrator. System roles have `is_system: true`.

### 8.3 Groups

API: `GET/POST /groups`, `PATCH/DELETE /groups/{id}`.

Use groups for standing access. A contractor who needs one firewall for two weeks
gets a **user** assignment with `expires_at`, not a group seat.

### 8.4 Assets

API: `GET/POST /assets`, `GET/PATCH/DELETE /assets/{id}`.
Permissions: `asset.create`, `asset.update`, `asset.delete`. Everyone may
`asset.metadata.view`.

When creating an asset, set:

| Field | Guidance |
|---|---|
| Name | What operators actually search for (`core-sw-01 · Distribution Switch`) |
| Type | `network_device`, `server`, `cloud_account`, `application` |
| Environment | `production` / `staging` / `development` — production is visually distinct |
| Host address | Optional; searchable |
| Tags | Short, stable (`network`, `tier-1`) |

**Delete** is a soft-delete on the asset. Credentials on that asset are
**hard-deleted**. There is no recycle bin for secrets. Confirm you meant it.

### 8.5 Assignments

API: `GET/POST /assets/{id}/assignments`.

Exactly one of `user_id` or `group_id`. Access level:

- `read_metadata` — see the asset, not the secret
- `reveal_credential` — Show/Copy for Password Users

`expires_at` is how you time-box contractors. The policy treats an expired row as
no assignment.

Administrators do not need an assignment to reveal. Still prefer assigning the
people who do the work, so the audit trail shows the operator, not you.

### 8.6 Credentials

API:

- List metadata: `GET /assets/{id}/credentials` (no secret field exists on this schema)
- Store: `POST /assets/{id}/credentials` — plaintext **once**, over TLS, then envelope
  encryption (unique DEK, wrapped by KMS KEK)
- Rotate / relabel: `PATCH .../credentials/{id}` — any secret change allocates a **new DEK**
- Destroy: `DELETE` — hard delete, no `deleted_at`
- Reveal: `GET .../reveal` with `X-Confirm-Reveal: true`

Rules of storage:

- Paste the secret in the create/rotate form, submit, and forget it. The response is
  metadata only.
- Never put the live password in the **label** or **username hint**.
- Rotate when a person leaves, when a vendor incident lands, or on your organisation’s
  cadence. ITAAM does not auto-rotate (Phase 2 / non-goal).
- After rotate, the old ciphertext is gone. Sessions that had the old value on screen
  auto-hide; they cannot recover it from the app.

KEK rotation (annual or on suspicion) is a **re-wrap of DEKs only**. No credential is
decrypted. That is an operations job (`vault:rewrap-deks`), not a console click in this
version.

### 8.7 System settings

API: `GET /system/settings`, `PATCH /system/settings/{key}`.
Permission: `system.settings.manage`. Each change writes `SETTING_CHANGED`.

| Key | Default | Effect |
|---|---|---|
| `auth.session.idle_timeout_minutes` | 15 | Idle 401 |
| `auth.session.absolute_lifetime_hours` | 8 | Hard session cap |
| `auth.session.concurrent_limit` | 3 | Concurrent sessions per user |
| `auth.lockout.failed_attempts` | 5 | Failures before lock |
| `auth.lockout.base_backoff_seconds` | 30 | Backoff base |
| `vault.reveal.auto_hide_seconds` | 30 | On-screen TTL after Show (5–300) |
| `vault.reveal.rate_limit_per_minute` | 10 | Reveals per user per minute |
| `audit.retention_days` | 730 | Two years |
| `i18n.default_locale` | `en` | Console default |

Do not set auto-hide to 300 “for convenience” on a trading-floor workstation. The
default exists because a secret left on a monitor is the common failure.

### 8.8 Locales

Permission: `i18n.locale.manage`.

- UI chrome (buttons, errors) ships in files: `frontend/src/shared/i18n/locales/{en,ar,fa}/`.
- Administrator-editable copy (category names, custom labels) lives in
  `GET /i18n/translations`.
- Enabling Hebrew later is data (`direction: rtl`), not a code change.

### 8.9 API documentation (Swagger)

Header **API docs** or `https://<host>/docs`.

- Loads `/openapi.yaml` from **this origin**. No CDN. The public Swagger validator is
  disabled so the contract never leaves the building.
- **Try it out** is a real API call with your session cookie.
- `revealCredential` still requires `X-Confirm-Reveal: true` and still writes
  `CREDENTIAL_VIEWED`. Do not “just test” production secrets from Swagger.
- Password Users and Auditors do not see the nav item. Opening `/docs` as them shows
  that documentation is limited to administrators.

On the development mock, mutating operations that are not implemented return
`501` with code `system.not_implemented`. Reads used by the console (assets,
credentials, reveal, session, health, settings, locales, users, roles, groups,
audit) succeed.

### 8.10 Health

`GET /system/health` is public so the load balancer can probe it. It is **fail-closed**:
HTTP 503 unless PostgreSQL, Redis, **and** the KMS all answer. A vault that cannot
unwrap DEKs must not take traffic. There is no “degrade to a local key.”

---

## 9. Handling secrets safely (every role that can see one)

1. Reveal on a machine you control, not a hotel kiosk.
2. Confirm the **hostname and environment** on the card before you paste.
3. Copy, paste, Hide. Do not photograph the screen.
4. If you pasted into the wrong host, rotate that credential (Administrator) and
   treat the destination as compromised.
5. SSH keys and certificates are multi-line; the card keeps formatting. Do not
   re-wrap them in an email.
6. Browser extensions that read the DOM can read a revealed secret. Corporate policy
   should restrict them on vault workstations.
7. The clipboard may retain the value after **Copied**. Clear it (copy something
   else) if you share the workstation.

---

## 10. Accessibility

- Keyboard: Show, confirmation, Copy, Hide are real buttons. Confirmation is an
  `alertdialog` and focuses the confirm action.
- Screen readers: each control is labelled with the credential name
  (“Reveal the credential for Console — enable secret”). The countdown is a live timer.
- Visible focus ring is required, not optional.
- Reduced-motion: OS setting is honoured; animations collapse.
- Colour is not the only signal: Production is a danger badge **and** the word
  “Production.”

If a control cannot be reached without a mouse, that is a defect — report it.

---

## 11. What the audit log records

Every security-relevant action produces a row. Reveals are **synchronous**: if the
log write fails, you do not get the secret.

| Action | When |
|---|---|
| `LOGIN_SUCCESS` / `LOGIN_FAILURE` | Sign-in |
| `MFA_ENABLED` / `MFA_DISABLED` / `MFA_CHALLENGE_FAILED` | TOTP lifecycle |
| `CREDENTIAL_VIEWED` | Successful reveal (sync) |
| `CREDENTIAL_CREATED` / `_UPDATED` / `_DELETED` | Vault writes |
| `ASSET_CREATED` / `_UPDATED` / `_DELETED` | Inventory |
| `ASSET_ASSIGNMENT_GRANTED` / `_REVOKED` | Who may reveal |
| `USER_CREATED` / `_LOCKED` / `_UNLOCKED` / `_DEACTIVATED` | Identity |
| `ROLE_CHANGED` | Also kills sessions |
| `EXPORT_PERFORMED` | Audit CSV |
| `SETTING_CHANGED` / `LOCALE_CHANGED` | Policy |
| `KEK_ROTATED` | Re-wrap job |
| `LOGOUT_PERFORMED` | Sign-out |

Denials (wrong role, unassigned asset, missing confirm header) are failures with
the same actor and target. That is how you detect probing.

The HMAC chain makes silent edits evident. If verification fails, treat the log as
compromised and escalate — do not “fix” rows by hand.

---

## 12. Troubleshooting (operators)

| Symptom | Likely cause | What to do |
|---|---|---|
| Signed out in the middle of work | Idle 15 min or absolute 8 h | Sign in again. Expected |
| “Account locked” | 5 bad passwords, or admin lock | Administrator unlocks after identity check |
| Show → assigned error | No (or expired) assignment | Administrator grants access |
| Show → integrity failure | Ciphertext/tag mismatch | Stop. Security incident, not a retry |
| Show → key service unavailable | KMS down | Wait. Do not fall back to a spreadsheet |
| 429 on reveal | 10/minute cap | Wait a minute |
| Arabic layout looks “backwards” | It is RTL | Credential value should still read LTR |
| API docs missing | Not an Administrator | Expected |
| Swagger Try it out 501 | Mock has no write implementation | Use the console for reveal; wait for API skeleton for writes |
| Dark mode reset | Different browser / cleared site data | Theme is local only |
| Role selector does nothing useful in production | It is Preview-only | Production uses real accounts |

Install and host issues: [Installation guide §10](./05-installation-ubuntu-26.04.md#10-troubleshooting).

---

## 13. Preview walk-through (ten minutes)

Use this to train a new operator on a laptop with Path A running.

1. Open `http://127.0.0.1:5173`. Confirm the badge says **Administrator**.
2. Search `core`. Select **core-sw-01**.
3. On **Console — enable secret**, click **Show**, read the audit warning, confirm.
4. Watch the 30-second bar. Click **Copy**, then **Hide**.
5. Switch language to **فارسی**. Confirm the chrome flipped and the (hidden) secret
   field would stay LTR.
6. Switch role to **Auditor**. Confirm Show/Copy are gone and **API docs** disappeared.
7. Switch role to **Password User**. Open **edge-fw-01**, confirm Show, observe
   **You are not assigned to this asset.**
8. Switch back to **Administrator**. Open **API docs**. Run `getHealth` and
   `listAssets`. Do not reveal production-like secrets from Swagger on a shared screen.

Nothing in that list requires a backend process. It is the mock API and the real UI.

---

## 14. What this guide does not cover

Intentionally out of scope for ITAAM, so also out of scope here:

- Native mobile apps
- Automated credential rotation against network devices
- SSO / SAML 2.0 / OIDC (interface only)
- Self-service password reset for managed assets
- Real-time collaboration
- ML anomaly detection

For those, see the architecture non-goals in [Deliverable 1 §8](./01-architecture.md#8-what-this-architecture-deliberately-does-not-include).

---

**Previous:** [Installation — Ubuntu 26.04](./05-installation-ubuntu-26.04.md) ·
**Next:** [Ansible — Ubuntu 26.04](./07-ansible-ubuntu-26.04.md) ·
**Contract:** [`api/openapi.yaml`](../api/openapi.yaml) ·
**Index:** [README](../README.md)

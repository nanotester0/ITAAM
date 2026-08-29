# Deliverable 2 — Database Schema, Models & Indexing Strategy

> **Design order:** entities and relationships → encrypted-field layout → RBAC tables →
> audit log → categorization/tagging → i18n storage → indexing strategy.
> Every table is justified against `Security > Clarity > Simplicity > Performance`.

---

## 1. Global Conventions

| Convention | Choice | Rationale |
|---|---|---|
| Primary keys | `uuid` (v7, time-ordered) | UUIDs prevent enumeration of assets/users through the API. v7 keeps B-tree inserts sequential, avoiding the write amplification of v4 on a 10k–1M row table. |
| Column naming | `snake_case` | PostgreSQL folds unquoted identifiers to lowercase; matches the stated PHP/DB convention. |
| Timestamps | `timestamptz`, stored UTC | Locale-aware formatting is a presentation concern; storage is unambiguous. Required for ISO-8601 audit entries. |
| Soft deletes | Only on `assets` and `users` | Referential history matters for audit trails. Deliberately **absent** on `credentials` — a deleted credential must be gone, not recoverable from a `deleted_at` filter bug. |
| Enums | PostgreSQL `text` + `CHECK`, mirrored by PHP 8.3 backed enums | Native PG enums cannot have values removed and require `ALTER TYPE` migrations. `text + CHECK` is simpler to evolve. **No magic strings** — the PHP enum is the single source of truth. |
| Nullability | Explicit `NOT NULL` unless a null carries meaning | A nullable column is a state to handle; most should not exist. |

---

## 2. Entity-Relationship Diagram

```mermaid
erDiagram
    USERS ||--o{ USER_ROLE : "has"
    ROLES ||--o{ USER_ROLE : "granted to"
    ROLES ||--o{ ROLE_PERMISSION : "grants"
    PERMISSIONS ||--o{ ROLE_PERMISSION : "granted by"
    USERS ||--o{ GROUP_USER : "member of"
    GROUPS ||--o{ GROUP_USER : "contains"

    USERS ||--o| MFA_SECRETS : "enrols"
    USERS ||--o{ AUTH_ATTEMPTS : "generates"
    USERS ||--o{ SESSIONS : "opens"

    ASSET_CATEGORIES ||--o{ ASSETS : "classifies"
    ASSET_CATEGORIES ||--o{ ASSET_CATEGORIES : "parent of"
    ASSETS ||--o{ ASSET_TAG : "tagged"
    TAGS ||--o{ ASSET_TAG : "applied to"

    ASSETS ||--o{ CREDENTIALS : "secured by"
    ASSETS ||--o{ ASSET_ASSIGNMENTS : "assigned via"
    USERS ||--o{ ASSET_ASSIGNMENTS : "direct grant"
    GROUPS ||--o{ ASSET_ASSIGNMENTS : "group grant"

    USERS ||--o{ AUDIT_LOGS : "actor of"
    LOCALES ||--o{ TRANSLATIONS : "provides"

    USERS {
        uuid id PK
        citext username UK
        citext email UK
        text password_hash "argon2id"
        text status "active|invited|disabled|locked"
        text preferred_locale FK
        boolean is_mfa_enforced
        smallint failed_attempt_count
        timestamptz locked_until
        timestamptz password_changed_at
        timestamptz deleted_at
    }

    ROLES {
        uuid id PK
        text slug UK "administrator|password_user|auditor"
        boolean is_system "immutable"
    }

    PERMISSIONS {
        uuid id PK
        text slug UK "vault.credential.reveal"
        text module
    }

    USER_ROLE {
        uuid user_id PK_FK
        uuid role_id PK_FK
        uuid granted_by FK
        timestamptz granted_at
    }

    ROLE_PERMISSION {
        uuid role_id PK_FK
        uuid permission_id PK_FK
    }

    GROUPS {
        uuid id PK
        citext name UK
    }

    GROUP_USER {
        uuid group_id PK_FK
        uuid user_id PK_FK
    }

    MFA_SECRETS {
        uuid id PK
        uuid user_id UK_FK
        bytea secret_ciphertext "envelope encrypted"
        bytea secret_iv
        bytea secret_auth_tag
        bytea wrapped_dek
        text kek_version
        text_array recovery_code_hashes
        timestamptz confirmed_at
    }

    ASSETS {
        uuid id PK
        text name
        text asset_type "network|server|cloud|application"
        text environment "production|staging|development"
        uuid category_id FK
        inet host_address
        integer port
        text criticality "low|medium|high|critical"
        jsonb metadata
        uuid created_by FK
        timestamptz deleted_at
    }

    CREDENTIALS {
        uuid id PK
        uuid asset_id FK
        text label
        text credential_type "password|api_key|ssh_key|certificate"
        text username_hint "non-secret"
        bytea ciphertext
        bytea iv "96-bit GCM nonce"
        bytea auth_tag "128-bit"
        bytea wrapped_dek
        text kek_version
        integer version "AAD component"
        timestamptz rotated_at
        timestamptz expires_at
    }

    ASSET_ASSIGNMENTS {
        uuid id PK
        uuid asset_id FK
        uuid user_id FK "nullable"
        uuid group_id FK "nullable"
        text access_level "read_metadata|reveal_credential"
        timestamptz expires_at
        uuid granted_by FK
    }

    AUDIT_LOGS {
        bigint id PK "monotonic sequence"
        timestamptz occurred_at
        text action "backed enum"
        text outcome "success|failure"
        uuid actor_id FK "nullable"
        text actor_username "denormalised snapshot"
        inet actor_ip
        text actor_user_agent
        text target_type
        uuid target_id
        jsonb context "never secret values"
        bytea entry_hmac "chain link"
        bytea previous_hmac
        text hmac_key_version
    }

    LOCALES {
        text code PK "en|ar|fa"
        text native_name
        text direction "ltr|rtl"
        boolean is_enabled
        boolean is_default
    }

    TRANSLATIONS {
        uuid id PK
        text locale_code FK
        text namespace "module scope"
        text translation_key
        text value
    }

    SETTINGS {
        text key PK
        jsonb value
        text value_type
        uuid updated_by FK
    }

    AUTH_ATTEMPTS {
        bigint id PK
        citext username_attempted
        uuid user_id FK
        inet ip_address
        boolean is_successful
        timestamptz attempted_at
    }
```

---

## 3. Migration Strategy by Concern

### 3.1 Encrypted fields — ciphertext, IV, and DEK reference

```php
Schema::create('credentials', function (Blueprint $table): void {
    $table->uuid('id')->primary();
    $table->foreignUuid('asset_id')->constrained()->cascadeOnDelete();

    // Non-secret descriptors. Safe to list, search, and index.
    $table->string('label');
    $table->string('credential_type');
    $table->string('username_hint')->nullable();

    // --- Envelope encryption payload -------------------------------
    $table->binary('ciphertext');                 // AES-256-GCM output
    $table->binary('iv');                         // 12-byte nonce, unique per write
    $table->binary('auth_tag');                   // 16-byte GCM tag
    $table->binary('wrapped_dek');                // DEK encrypted under the KEK
    $table->string('kek_version', 64);            // which KEK wrapped this DEK
    $table->unsignedInteger('version')->default(1); // bound as AAD
    // ---------------------------------------------------------------

    $table->timestampTz('rotated_at')->nullable();
    $table->timestampTz('expires_at')->nullable();
    $table->timestampsTz();

    $table->index(['asset_id', 'label']);
    $table->index('kek_version');   // drives the re-wrap job
    $table->index('expires_at');
});
```

**Justifications**

- **`bytea`, not `text`.** Base64 in a text column costs 33 % more storage and invites a
  developer to `SELECT` it into a log line as a readable-looking string. Binary columns are
  opaque in `psql` output.
- **Five columns, not one blob.** A single concatenated blob would require a bespoke framing
  format and a parser — a place for bugs with security consequences. Separate columns make the
  scheme self-documenting and let the re-wrap job update `wrapped_dek` + `kek_version` with a
  narrow `UPDATE` that provably cannot touch ciphertext.
- **`version` as AAD.** Bound into the GCM authentication tag together with the credential UUID.
  Copying row A's ciphertext into row B fails authentication. Without AAD, envelope encryption
  protects confidentiality but not *binding*.
- **`kek_version` indexed.** Key rotation is `WHERE kek_version = 'v1' LIMIT 500` processed in
  chunks. Without the index this becomes a sequential scan per batch.
- **No `password` column, no `plaintext` column, no Eloquent cast.** The model has no property
  that could hold a secret, so `$credential->toArray()`, `dd()`, and Laravel's query log cannot
  leak one. Decryption is only reachable through `EnvelopeEncryptionService`.
- **MFA secrets use the identical layout.** TOTP seeds are credentials too; reusing the column
  shape and the same service is **DRY** and avoids a second, weaker crypto path.

### 3.2 RBAC tables

Three roles are fixed by the specification, but the schema is
**role → permission**, not `users.role` as a string.

```php
Schema::create('role_permission', function (Blueprint $table): void {
    $table->foreignUuid('role_id')->constrained()->cascadeOnDelete();
    $table->foreignUuid('permission_id')->constrained()->cascadeOnDelete();
    $table->primary(['role_id', 'permission_id']);
});

Schema::create('asset_assignments', function (Blueprint $table): void {
    $table->uuid('id')->primary();
    $table->foreignUuid('asset_id')->constrained()->cascadeOnDelete();
    $table->foreignUuid('user_id')->nullable()->constrained()->cascadeOnDelete();
    $table->foreignUuid('group_id')->nullable()->constrained()->cascadeOnDelete();
    $table->string('access_level');            // read_metadata | reveal_credential
    $table->timestampTz('expires_at')->nullable();
    $table->foreignUuid('granted_by')->constrained('users');
    $table->timestampsTz();

    // Exactly one grantee. Enforced by the database, not by application code.
    $table->rawIndex(
        '((user_id IS NOT NULL)::int + (group_id IS NOT NULL)::int)',
        'asset_assignments_single_grantee'
    );
});
```

```sql
ALTER TABLE asset_assignments ADD CONSTRAINT chk_single_grantee
  CHECK (num_nonnulls(user_id, group_id) = 1);

CREATE UNIQUE INDEX uq_assignment_user  ON asset_assignments (asset_id, user_id)  WHERE user_id  IS NOT NULL;
CREATE UNIQUE INDEX uq_assignment_group ON asset_assignments (asset_id, group_id) WHERE group_id IS NOT NULL;
```

**Justifications**

- **Permissions are data, roles are labels.** The permission matrix in §2.3 of the specification
  is seeded into `role_permission`. Adding a fourth role later is a seeder change, not a code
  change — but we ship exactly the three specified roles (**YAGNI**).
- **`is_system` on roles** prevents an administrator from deleting `administrator` and locking
  everyone out. Enforced in the policy *and* by a DB trigger.
- **One assignment table for users and groups.** Two tables would duplicate `access_level`,
  `expires_at`, and `granted_by`, and would force every authorization query to `UNION` (**DRY**
  violation). The `CHECK` constraint keeps the polymorphism honest.
- **`access_level` distinguishes metadata access from reveal access.** The matrix says Password
  Users see metadata for assets broadly but reveal only for assigned assets; one column expresses
  that without a second table.
- **`expires_at` on assignments** supports time-boxed contractor access — a two-line policy check
  (`WHERE expires_at IS NULL OR expires_at > now()`), not a new subsystem.

### 3.3 Audit log — append-only and tamper-evident

```php
Schema::create('audit_logs', function (Blueprint $table): void {
    $table->bigIncrements('id');                    // monotonic = chain order
    $table->timestampTz('occurred_at')->index();
    $table->string('action', 64);
    $table->string('outcome', 16);

    $table->foreignUuid('actor_id')->nullable()->constrained('users')->nullOnDelete();
    $table->string('actor_username');               // snapshot: survives user deletion
    $table->ipAddress('actor_ip')->nullable();
    $table->string('actor_user_agent', 512)->nullable();

    $table->string('target_type', 64)->nullable();
    $table->uuid('target_id')->nullable();

    $table->jsonb('context')->default('{}');        // changed field NAMES only

    $table->binary('entry_hmac');                   // HMAC(key, canonical(entry) ‖ previous_hmac)
    $table->binary('previous_hmac')->nullable();
    $table->string('hmac_key_version', 32);
});
```

```sql
-- Append-only enforced at the database level, not by convention.
CREATE RULE audit_logs_no_update AS ON UPDATE TO audit_logs DO INSTEAD NOTHING;
CREATE RULE audit_logs_no_delete AS ON DELETE TO audit_logs DO INSTEAD NOTHING;

-- Retention (default 2 years) is executed by dropping whole partitions,
-- which is the only deletion path and requires a separate maintenance role.
CREATE TABLE audit_logs (LIKE audit_logs_template INCLUDING ALL)
  PARTITION BY RANGE (occurred_at);
```

**Justifications**

- **`bigIncrements`, not UUID.** The HMAC chain needs a total order, and append-only sequential
  inserts on a monotonic key are the cheapest write pattern PostgreSQL has (right-edge B-tree
  insert, no page splits elsewhere). This is the one table where write throughput matters, so
  enumeration resistance is traded away — audit IDs are not exposed as API resource identifiers.
- **Denormalised `actor_username`.** An audit entry must remain intelligible after the user row
  is deleted. Joining to `users` for a name defeats the point of an immutable record.
- **HMAC chaining.** `entry_hmac = HMAC-SHA256(k, canonical_json(entry) ‖ previous_hmac)`. Editing
  or deleting any row breaks every subsequent link. The verification key lives in the KMS and is
  *not* available to the application role used for normal requests — a compromised app cannot
  forge a valid chain. `hmac_key_version` allows key rotation with a chain-restart marker entry.
- **Monthly range partitioning on `occurred_at`.** Retention becomes `DROP TABLE
  audit_logs_2024_01` — instant, no bloat, no 50-million-row `DELETE`. Time-range queries prune
  to one or two partitions. This is the reason the log stays fast for two years.
- **`jsonb context`, never values.** The recorder passes `['changed_fields' => ['password',
  'username_hint']]` — field *names*. A `SecretString` cannot be JSON-serialised, so the type
  system prevents the mistake rather than a code review catching it.
- **Rules over triggers** for the no-update/no-delete guarantee: `DO INSTEAD NOTHING` is
  unbypassable by the application role, and the partition-drop retention path runs as a distinct
  role that owns the parent table.

### 3.4 Categorization and tagging

**Decision: dedicated tables, not polymorphic.**

```php
Schema::create('asset_categories', function (Blueprint $table): void {
    $table->uuid('id')->primary();
    $table->foreignUuid('parent_id')->nullable()->constrained('asset_categories');
    $table->string('slug')->unique();
    $table->string('translation_key');   // resolved via I18n, not a stored label
    $table->string('icon_name', 64);
});

Schema::create('asset_tag', function (Blueprint $table): void {
    $table->foreignUuid('asset_id')->constrained()->cascadeOnDelete();
    $table->foreignUuid('tag_id')->constrained()->cascadeOnDelete();
    $table->primary(['asset_id', 'tag_id']);
    $table->index('tag_id');             // reverse lookup: assets by tag
});
```

Assets are the only taggable entity in this system. A polymorphic `taggables` table would add a
`taggable_type` column, prevent a real foreign key, and prevent the database from cascading
deletes — all to support entity types that **YAGNI** says we are not building. Should a second
taggable entity ever appear, adding a `document_tag` table is a smaller and safer change than
retrofitting integrity onto a polymorphic table.

Categories are a shallow hierarchy (`parent_id`, max depth 2 enforced in the service). No nested
set, no closure table, no materialised path: with <100 categories, `WITH RECURSIVE` on demand is
simpler and fast enough. **KISS.**

Category names are **not** stored as strings — they store a `translation_key` resolved through
the I18n module, so categories are automatically multilingual.

### 3.5 i18n storage strategy

**Decision: hybrid — files for static UI strings, database for admin-editable content.**

| Content | Storage | Why |
|---|---|---|
| UI chrome (buttons, labels, validation) | JSON files, `frontend/src/i18n/locales/{locale}/{namespace}.json` | Versioned with the code that uses them; changing a button label is a code change reviewable in a PR. Bundled at build time = zero runtime fetch = works behind a corporate proxy. |
| Admin-editable: category names, custom fields, email templates, locale enable/disable | `locales` + `translations` tables | The specification requires *admin-configurable* i18n. These change without a deploy. |

```php
Schema::create('locales', function (Blueprint $table): void {
    $table->string('code', 12)->primary();         // BCP-47: en, ar, fa
    $table->string('native_name');                 // English, العربية, فارسی
    $table->string('direction', 3);                // ltr | rtl
    $table->string('date_format', 32);             // ICU pattern
    $table->boolean('is_enabled')->default(false);
    $table->boolean('is_default')->default(false);
});

Schema::create('translations', function (Blueprint $table): void {
    $table->uuid('id')->primary();
    $table->string('locale_code', 12);
    $table->string('namespace', 64);               // module: vault, asset, audit…
    $table->string('translation_key');
    $table->text('value');
    $table->foreign('locale_code')->references('code')->on('locales')->cascadeOnDelete();
    $table->unique(['locale_code', 'namespace', 'translation_key']);
});
```

- **`direction` lives with the locale**, not hardcoded in the frontend. Adding Hebrew is an admin
  action, and the SPA sets `<html dir>` from the API response. No `if (locale === 'ar')` anywhere
  — that would be a magic value and would need editing for every new RTL language.
- **Namespace per module** matches the react-i18next namespace-per-module requirement exactly, so
  the SPA lazy-loads only the namespaces a route needs.
- A partial unique index guarantees exactly one default locale:
  `CREATE UNIQUE INDEX uq_default_locale ON locales ((is_default)) WHERE is_default;`

---

## 4. Indexing Strategy

Indexes are derived from the four UX flows in §3.3 of the specification, not added speculatively.

### 4.1 Flow → query → index

| Flow | Query shape | Index | Type |
|---|---|---|---|
| **Asset search** (primary flow) | `name ILIKE '%core-switch%'` | `CREATE INDEX idx_assets_name_trgm ON assets USING gin (name gin_trgm_ops)` | GIN trigram |
| Asset filter panel | `WHERE category_id = ? AND environment = ? AND deleted_at IS NULL` | `CREATE INDEX idx_assets_filter ON assets (category_id, environment) WHERE deleted_at IS NULL` | Partial composite |
| Asset list default sort | `ORDER BY name LIMIT 50` | `CREATE INDEX idx_assets_name ON assets (name) WHERE deleted_at IS NULL` | Partial B-tree |
| Assets by tag | `JOIN asset_tag ON … WHERE tag_id = ?` | `PRIMARY KEY (asset_id, tag_id)` + `INDEX (tag_id)` | Composite + reverse |
| **Authorization check** (runs on *every* reveal) | `WHERE asset_id = ? AND (user_id = ? OR group_id IN (…)) AND (expires_at IS NULL OR expires_at > now())` | `uq_assignment_user (asset_id, user_id)`, `uq_assignment_group (asset_id, group_id)` | Partial unique |
| Credential fetch | `WHERE asset_id = ?` | `idx_credentials_asset (asset_id, label)` | Composite |
| Key re-wrap job | `WHERE kek_version = 'v1' LIMIT 500` | `idx_credentials_kek (kek_version)` | B-tree |
| **Audit: time range** | `WHERE occurred_at BETWEEN ? AND ? ORDER BY occurred_at DESC` | Partition pruning + `idx_audit_occurred (occurred_at DESC)` | Partitioned B-tree |
| Audit: actor filter | `WHERE actor_id = ? AND occurred_at > ?` | `idx_audit_actor (actor_id, occurred_at DESC)` | Composite |
| Audit: action filter | `WHERE action = 'CREDENTIAL_VIEWED' AND occurred_at > ?` | `idx_audit_action (action, occurred_at DESC)` | Composite |
| Audit: metadata search | `WHERE context @> '{"changed_fields":["password"]}'` | `idx_audit_context ON audit_logs USING gin (context jsonb_path_ops)` | GIN |
| Login | `WHERE username = ?` | `UNIQUE (username)` on `citext` | Unique |
| Lockout evaluation | `WHERE ip_address = ? AND attempted_at > now() - interval '15 min'` | `idx_auth_attempts_ip (ip_address, attempted_at DESC)` | Composite |
| Translation load | `WHERE locale_code = ? AND namespace = ?` | `UNIQUE (locale_code, namespace, translation_key)` | Covering unique |

### 4.2 Principles applied

1. **Leading column = highest selectivity for the actual predicate.** `idx_audit_actor` is
   `(actor_id, occurred_at DESC)` rather than the reverse, because filtering by actor first
   reduces the row set by orders of magnitude; `occurred_at DESC` then satisfies the sort with no
   extra step.
2. **Partial indexes for soft-deleted rows.** Every asset query carries `deleted_at IS NULL`.
   Making the index partial keeps deleted rows out of it entirely — smaller index, and the
   planner can use it as a covering filter.
3. **Trigram over `tsvector` for asset search.** Users search for fragments of hostnames
   (`core-sw`, `10.0.4`), not natural-language words. Full-text search tokenises on word
   boundaries and would miss those; trigram matches substrings. Correct tool, simpler setup.
4. **`jsonb_path_ops` over default `jsonb_ops`.** The audit UI only ever uses containment (`@>`).
   `jsonb_path_ops` builds an index roughly a third the size with faster containment lookups. We
   give up key-existence queries we do not perform.
5. **Partitioning replaces index bloat management.** Two years of audit data at 10k reveals/day is
   ~7 M rows. Partitioned monthly, each index is small and the retention job is a `DROP`.
6. **Deliberately unindexed:** `credentials.ciphertext` (never a predicate — an index on it would
   leak equality information about secrets), `audit_logs.actor_user_agent`, `assets.metadata`
   (filtering is on the typed columns; the `jsonb` blob is display-only). **Every index is a write
   cost; unused indexes are pure loss.**

### 4.3 Row-Level Security as defense in depth

PostgreSQL RLS is enabled on `credentials` and `asset_assignments` with a policy keyed to a
session variable (`app.current_user_id`) set by a Laravel middleware at connection checkout:

```sql
ALTER TABLE credentials ENABLE ROW LEVEL SECURITY;

CREATE POLICY credential_access ON credentials FOR SELECT
  USING (
    current_setting('app.bypass_rls', true) = 'on'   -- admin/background jobs
    OR EXISTS (
      SELECT 1 FROM asset_assignments a
      WHERE a.asset_id = credentials.asset_id
        AND a.access_level = 'reveal_credential'
        AND (a.expires_at IS NULL OR a.expires_at > now())
        AND (a.user_id = current_setting('app.current_user_id')::uuid
             OR a.group_id IN (SELECT group_id FROM group_user
                               WHERE user_id = current_setting('app.current_user_id')::uuid))
    )
  );
```

This is **not** the primary authorization mechanism — the Laravel policy is, because it produces
proper 403 responses and audit entries. RLS is the backstop: an SQL-injection payload or a
forgotten `where` clause in a future query still cannot return another user's ciphertext. It is
the last layer of the defense-in-depth stack the specification asks for.

---

## 5. Model Layer Rules

```
Modules/Vault/Models/Credential.php
```

| Rule | Implementation | Reason |
|---|---|---|
| No secret attributes | `protected $hidden = ['ciphertext','iv','auth_tag','wrapped_dek'];` **and** these are never assigned to a public property returned by a resource | Two independent barriers |
| No mass assignment | `protected $guarded = ['*'];` — writes go through `CredentialWriter` | A mass-assignment bug on a vault table is unacceptable |
| No cross-module relations | `Credential` has `belongsTo(Asset::class)` — **removed**; Vault holds `asset_id` and calls `AssetDirectory` | Enforces the module boundary from Deliverable 1 |
| Immutable-by-convention audit model | `AuditLogEntry` has no `save()` path; writes go through `AuditRecorder` only | Matches the DB-level `DO INSTEAD NOTHING` rules |
| UUID v7 | `HasUuids` trait overridden with `newUniqueId(): string => Str::uuid7()` | Index locality |
| `strict_types=1` in every file | Enforced by PHP CS Fixer in CI | Stated constraint |

---

**Previous:** [Deliverable 1 — Architecture](./01-architecture.md) ·
**Next:** [Deliverable 3 — Project Structure](./03-project-structure.md)

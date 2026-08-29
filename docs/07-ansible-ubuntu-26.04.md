# ITAAM Ansible — Ubuntu 26.04 LTS (Resolute Raccoon)

Automates **host bootstrap**, **service configuration**, and **application deployment**
for a single-region ITAAM node. It is the machine equivalent of
[the manual install guide](./05-installation-ubuntu-26.04.md): same packages, same
hardening, same “no static KMS keys” rule.

Ansible does **not** create cloud VMs. Provision a Ubuntu **26.04** instance (console,
Terraform, or your hypervisor), then point the inventory at its SSH address.

---

## 1. What is in `ansible/`

```
ansible/
├── ansible.cfg
├── requirements.yml              # ansible.posix, community.general, community.docker
├── group_vars/
│   ├── all.yml                   # non-secret defaults
│   └── all.vault.yml.example     # copy → encrypt; never commit the real file
├── inventories/
│   ├── production/hosts.yml
│   ├── staging/hosts.yml
│   └── local/hosts.yml           # ansible_connection=local
├── playbooks/
│   ├── site.yml                  # provision + configure + deploy
│   ├── provision.yml
│   ├── configure.yml
│   ├── deploy.yml
│   └── docker.yml                # Engine + Compose data plane
└── roles/
    ├── preflight/                # refuse anything that is not Ubuntu 26.04
    ├── common/                   # packages, itaam user, chrony, fail2ban
    ├── firewall/                 # UFW: SSH, 80, 443 — never 5432/6379/8200
    ├── docker/
    ├── postgresql/               # PGDG PostgreSQL 16 + pg_trgm/citext/pgcrypto
    ├── redis/                    # bind 127.0.0.1, requirepass, noeviction
    ├── php/                      # Sury PHP 8.3 + docker/php hardening ini
    ├── composer/
    ├── nodejs/                   # Ubuntu Node 22
    ├── nginx/                    # SPA + /api FastCGI, TLS 1.3
    ├── vault_kms/                # optional local Vault; off in production
    └── itaam_app/                # release dirs, npm build, artisan when present
```

Two runtimes, one inventory:

| `itaam_runtime` | Playbook | Use when |
|---|---|---|
| `native` (default) | `site.yml` | PHP-FPM and Nginx on the metal |
| `docker` | `docker.yml` | Docker Engine; Compose starts PostgreSQL, Redis, Vault |

Do not mix them on the same ports.

---

## 2. Control node

On your laptop or a jump host (any OS Ansible supports):

```bash
sudo apt update
sudo apt install -y ansible-core ansible-lint python3-pip rsync
cd /path/to/ITAAM/ansible
ansible-galaxy collection install -r requirements.yml
```

`ansible-core` 2.16 or newer. The **target** must be Ubuntu 26.04; the control node
need not be.

SSH as a sudoer (`ubuntu` on most clouds):

```bash
ssh -o StrictHostKeyChecking=accept-new ubuntu@YOUR_HOST 'lsb_release -cs'
# expect: resolute
```

---

## 3. Secrets (ansible-vault)

Nothing that can decrypt credentials belongs in Git.

```bash
cd ansible
cp group_vars/all.vault.yml.example group_vars/all.vault.yml
```

Replace the placeholders with `openssl rand -base64 32` values. Then:

```bash
ansible-vault encrypt group_vars/all.vault.yml
```

`all.vault.yml` is gitignored. Run playbooks with `--ask-vault-pass` or
`ANSIBLE_VAULT_PASSWORD_FILE` pointing at a file that is **not** in the repo
(`ansible/.vault_pass` is gitignored).

Rules that will not be bent:

- No `KMS_SECRET_KEY`, no AWS access key, no Azure client secret in vault or `.env`.
  KMS adapters use workload identity.
- `itaam_vault_dev_token` stays empty in production.
- `itaam_app_debug` stays false on anything that can reach real secrets.

---

## 4. Inventory

Edit `inventories/staging/hosts.yml` (or `production/`):

```yaml
itaam-staging-1:
  ansible_host: 203.0.113.20
  ansible_user: ubuntu
```

The same hostname sits in `app`, `data`, and `kms`. That is the modular-monolith
topology: one machine, several roles. Split later by listing different hosts under
`data` if PostgreSQL moves.

`inventories/local/hosts.yml` uses `ansible_connection: local` when the control node
**is** the Ubuntu 26.04 server.

---

## 5. Run

From `ansible/`:

```bash
# 1. OS user, packages, UFW
ansible-playbook playbooks/provision.yml -i inventories/staging/hosts.yml --ask-vault-pass

# 2. PostgreSQL 16, Redis, PHP 8.3, Nginx, Node.js
ansible-playbook playbooks/configure.yml -i inventories/staging/hosts.yml --ask-vault-pass

# 3. SPA build + release symlink (+ artisan migrate when backend/artisan exists)
ansible-playbook playbooks/deploy.yml -i inventories/staging/hosts.yml --ask-vault-pass
```

Or all three:

```bash
ansible-playbook playbooks/site.yml -i inventories/staging/hosts.yml --ask-vault-pass
```

Tags (same names as roles): `--tags postgresql`, `--tags php`, `--tags deploy`.

Check mode (no writes) for provision/configure:

```bash
ansible-playbook playbooks/provision.yml -i inventories/staging/hosts.yml --check --diff
```

Deploy always builds the SPA; `--check` cannot substitute for `npm run build`.

### 5.1 Docker data plane instead of native PostgreSQL/Redis

```bash
ansible-playbook playbooks/docker.yml -i inventories/staging/hosts.yml --ask-vault-pass
```

Installs Docker CE from Docker’s Resolute repo (not `docker.io`), copies
`docker-compose.yml`, and starts **postgres**, **redis**, and **vault** only.
API/SPA image builds are skipped: they need a complete Laravel skeleton and
adjusted build contexts (see install guide §1.1).

Enable Transit after the first Vault start:

```bash
ssh ubuntu@YOUR_HOST
sudo docker compose -f /opt/itaam/compose/docker-compose.yml exec vault \
  vault login local-development-root
sudo docker compose -f /opt/itaam/compose/docker-compose.yml exec vault \
  vault secrets enable transit
sudo docker compose -f /opt/itaam/compose/docker-compose.yml exec vault \
  vault write -f transit/keys/itaam-kek
```

That token is **dev-mode only**.

---

## 6. What each role actually installs

Matches [docs/05](./05-installation-ubuntu-26.04.md). Ubuntu 26.04 defaults that
would be wrong if you `apt install php postgresql` are overridden on purpose.

| Role | Package source | Version | Why not the distro default |
|---|---|---|---|
| `php` | packages.sury.org | **8.3** | 26.04 `php` is 8.5; Laravel 11 is not |
| `postgresql` | apt.postgresql.org (`resolute-pgdg`) | **16** | Distro `postgresql` is 18 |
| `nodejs` | Ubuntu | **22** | Matches `engines.node` |
| `redis` | Ubuntu | 8.x | Satisfies Redis 7+ |
| `nginx` | Ubuntu | 1.28 | TLS 1.3 |
| `docker` | download.docker.com | CE | Distro `docker.io` lags |

PHP-FPM loads the same hardening files as the container image:

- `docker/php/security.ini` → `/etc/php/8.3/fpm/conf.d/99-itaam-security.ini`
- `docker/php/opcache.ini` → `…/99-itaam-opcache.ini` (`validate_timestamps=0`)

A deploy reloads PHP-FPM so OPcache picks up the new release. Editing PHP on disk
without a reload does nothing; that is intentional.

---

## 7. Application layout on the host

```
/opt/itaam/
  current -> releases/1730000000
  releases/
    1730000000/
      frontend/dist/          # Nginx document root
      backend/                # PHP-FPM /api
      api/openapi.yaml
/etc/itaam/                   # tls/, vault-data/ (lab)
/var/log/itaam/
```

`itaam_deploy_method`:

| Value | Behaviour |
|---|---|
| `synchronize` (default) | rsync from the control node’s clone (this working tree) |
| `git` | `git clone` `itaam_git_repo` @ `itaam_git_version` on the target |

The last `itaam_keep_releases` (default 5) directories are kept; older ones are
deleted after the symlink flips.

Systemd (only when `backend/artisan` exists):

- `itaam-queue.service` — `php artisan queue:work redis`
- `itaam-scheduler.service` — `php artisan schedule:work`

Both run as `itaam`, `nologin`, `ProtectSystem=strict`, writable paths limited to
`storage/` and `bootstrap/cache`.

### 7.1 This branch and Artisan

The modular monolith **source** is in `backend/Modules/`. `artisan` and
`composer.lock` are not on this branch yet. Deploy still:

1. Builds the SPA (`npm ci` && `npm run build`) — this works today.
2. Copies `api/openapi.yaml` into `frontend/dist/` so `/openapi.yaml` is served.
3. Writes `backend/.env` (mode `0600`).
4. Skips Composer, migrate, and queue units, and prints why.

`/api/` will 404 until the Laravel skeleton is present. The console static files
will load.

---

## 8. TLS

Default `itaam_tls_enabled: false` (HTTP on port 80) so a first lab run does not
need certificates.

Production:

```yaml
# inventories/production/group_vars/itaam.yml
itaam_tls_enabled: true
itaam_domain: itaam.example.org
itaam_tls_cert_path: /etc/itaam/tls/fullchain.pem
itaam_tls_key_path: /etc/itaam/tls/privkey.pem
itaam_app_url: https://itaam.example.org
```

Place PEM files on the host (certbot, your PKI, or a previous copy). The Nginx
template then:

- redirects 80 → 443
- `ssl_protocols TLSv1.3;`
- sends HSTS

Do not enable `itaam_tls_self_signed` against real users; browsers will click
through and you will have trained them to ignore warnings on a vault.

---

## 9. Firewall

UFW default deny in, allow out. Allowed: SSH, HTTP, HTTPS (HTTPS only when TLS is
on). **Not** opened: 5432, 6379, 8200. PostgreSQL, Redis, and Vault listen on
`127.0.0.1`.

Docker **bypasses UFW** for published ports. `docker.yml` still publishes the
Compose file’s ports; on a public VM change those mappings to `127.0.0.1:` or
remove them before running.

---

## 10. Verification

```bash
ssh ubuntu@YOUR_HOST
lsb_release -cs                    # resolute
php -v | head -1                   # PHP 8.3.x
sudo -u postgres psql -c 'SHOW server_version;'   # 16.x
redis-cli ping                     # PONG (needs -a once requirepass is set)
sudo nginx -t
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1/
```

SPA index should be 200. `/api/v1/system/health` is 404 until Artisan exists, or
200 from the mock only on `npm run dev`, not on this Nginx vhost.

---

## 11. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| Preflight assert fails | Not 26.04 | Image the VM with Resolute |
| `Unable to locate package php8.3` | Sury list missing / wrong suite | Role `php` writes `php.list` for `resolute` |
| `Unable to locate package postgresql-16` | PGDG not refreshed | Re-run `--tags postgresql` |
| Vault play skipped | `itaam_vault_install` is false | Intended in production |
| Deploy skips artisan | No `backend/artisan` | Expected on this branch |
| Nginx 403 on `/` | `www-data` not in `itaam` group | Nginx role appends the group; re-run `--tags nginx` |
| Redis without a password | Vault file not loaded | `--ask-vault-pass`; configure asserts length ≥ 16 |
| `ansible-galaxy` missing collections | First run | `ansible-galaxy collection install -r requirements.yml` |
| `synchronize` fails | No rsync | `common` installs rsync on the target; install it on the control node too |

Manual install fallback: [docs/05](./05-installation-ubuntu-26.04.md).

---

## 12. Related

| Document | When |
|---|---|
| [Ubuntu 26.04 install](./05-installation-ubuntu-26.04.md) | You want the same steps without Ansible |
| [Architecture](./01-architecture.md) | Why one node, why no microservices |
| [User / administrator guide](./06-user-and-administrator-guide.md) | After the node is up |
| [`docker-compose.yml`](../docker-compose.yml) | What `docker.yml` starts |

**Previous:** [User and Administrator Guide](./06-user-and-administrator-guide.md)

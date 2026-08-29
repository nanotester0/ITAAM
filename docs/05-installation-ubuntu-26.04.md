# ITAAM Installation Guide — Ubuntu 26.04 LTS (Resolute Raccoon)

A complete, copy-pasteable install for a fresh Ubuntu 26.04 host. Commands assume a
non-root user with `sudo`. Replace `YOURUSER` with your login if a snippet uses it.

---

## 0. Where are the Docker instructions?

They were never a standalone document. Until this guide they lived in three places:

| What you need | Where it is |
|---|---|
| One-liner to start the stack | [`README.md`](../README.md) → “Full stack (requires Docker)” |
| Compose topology (API, worker, SPA, PostgreSQL, Redis, Vault) | [`docker-compose.yml`](../docker-compose.yml) at the **repository root** |
| API image (PHP 8.3-FPM + Nginx + Supervisor) | [`docker/api.Dockerfile`](../docker/api.Dockerfile) |
| SPA image (Node build → Nginx static) | [`docker/spa.Dockerfile`](../docker/spa.Dockerfile) |
| Nginx (API + SPA) | [`docker/nginx/api.conf`](../docker/nginx/api.conf), [`docker/nginx/spa.conf`](../docker/nginx/spa.conf) |
| PHP hardening + OPcache | [`docker/php/security.ini`](../docker/php/security.ini), [`docker/php/opcache.ini`](../docker/php/opcache.ini) |
| Process manager inside the API image | [`docker/supervisor/api.conf`](../docker/supervisor/api.conf) |
| PostgreSQL extensions (`pg_trgm`, `citext`, `pgcrypto`) | [`docker/postgres/init-extensions.sql`](../docker/postgres/init-extensions.sql) |

**This document is the full Ubuntu 26.04 walkthrough**, including Docker Engine
installation. Jump to [Path B — Docker](#5-path-b--docker-engine--compose-recommended-full-stack) if that is all you need.

---

## 1. What you are installing

ITAAM is a modular monolith: one API process, one SPA, PostgreSQL, Redis, and an
external KMS. Nothing is a microservice.

| Layer | Version this project requires | What Ubuntu 26.04 ships by default | What this guide installs |
|---|---|---|---|
| OS | Ubuntu 26.04 LTS | Resolute Raccoon | Host as-is |
| PHP | **8.3+** (`composer.json`: `^8.3`) | **PHP 8.5** (`php` metapackage) | **PHP 8.3** from [packages.sury.org](https://packages.sury.org/php/) — do **not** use distro PHP 8.5 with Laravel 11 |
| Laravel | 11 | — | via Composer, inside `backend/` |
| PostgreSQL | **16+** | **PostgreSQL 18** | **PostgreSQL 16** from the [PGDG apt repo](https://www.postgresql.org/download/linux/ubuntu/) so the schema matches the architecture docs |
| Redis | **7+** | Redis 8.x | Distro `redis-server` (8.x satisfies “7+”) |
| Node.js | **≥ 22** | Node.js 22.x | Distro `nodejs` |
| Nginx | TLS 1.3 capable | Nginx 1.28 | Distro `nginx` (native path only) |
| Docker Engine | Compose v2 | `docker.io` lags CE | Official Docker CE repo (Path B) |
| KMS (local) | HashiCorp Vault (pluggable) | — | Vault in **dev mode** for local only |

Ubuntu 26.04 defaults that would silently break this project if you `apt install php postgresql`:

- `apt install php` → PHP **8.5**. Laravel 11 is not a PHP 8.5 application. Pin **8.3**.
- `apt install postgresql` → PostgreSQL **18**. Compatible with “16+”, but this guide pins **16** so indexes, `uuid v7`, and partitioning match [`docs/02-data-model.md`](./02-data-model.md).
- `ppa:ondrej/php` **does not publish Ubuntu 26.04 packages**. Use `https://packages.sury.org/php/` (Ondřej Surý’s unified repo).

### 1.1 What actually runs today

Be precise about this branch so you do not debug a missing `artisan` for an hour.

| Surface | Status on this branch |
|---|---|
| **Frontend console** (`frontend/`, Vite + mock API) | Fully runnable. This is the working credential-retrieval demo. |
| **Docker infra** (`postgres`, `redis`, `vault` images) | Runnable. Public images, no build. |
| **Docker API / SPA images** | Designed (`docker/*.Dockerfile`). The API image needs a complete Laravel skeleton (`artisan`, `public/`, `composer.lock`) which this branch does not yet ship. The SPA image copies `docker/nginx/spa.conf` from a `frontend/` build context, so a raw `docker compose up --build` will fail until those seams are closed. |
| **Native Laravel API** | Domain modules are present under `backend/Modules/`. Host packages in Path C prepare the machine; booting the API still requires the Laravel skeleton. |

**If you want to see ITAAM working in a browser in ten minutes: Path A.**
**If you want the production-shaped topology on this host: Path B (infra) + Path A (console), then Path C when the API skeleton is present.**

---

## 2. Choose a path

| Path | Time | Use when |
|---|---|---|
| **A. Frontend console** | ~10 min | You want the multilingual vault UI, reveal confirmation, RTL, RBAC demo |
| **B. Docker Engine + Compose** | ~20 min | You want PostgreSQL 16 + Redis 7 + Vault + (later) API/SPA containers |
| **C. Native host services** | ~45 min | You are preparing a VM that will run PHP-FPM and Nginx on the metal |

You can combine them: B for data stores, A for the UI, C later for the API.

Hardware floor:

| | Minimum | Comfortable |
|---|---|---|
| CPU | 2 vCPU | 4 vCPU |
| RAM | 4 GiB | 8 GiB (Vault + PostgreSQL + Redis + Node together) |
| Disk | 20 GiB free | 40 GiB |
| Arch | `amd64` or `arm64` | same |

---

## 3. Prerequisites (every path)

### 3.1 Confirm the OS

```bash
. /etc/os-release
printf 'ID=%s VERSION_ID=%s CODENAME=%s ARCH=%s\n' \
  "$ID" "$VERSION_ID" "$VERSION_CODENAME" "$(dpkg --print-architecture)"
```

Expected:

```
ID=ubuntu VERSION_ID=26.04 CODENAME=resolute ARCH=amd64
```

`arm64` is also fine. If `VERSION_ID` is not `26.04`, stop — package names in this
guide are for Resolute.

### 3.2 Update the host and install common tools

```bash
sudo apt update
sudo apt upgrade -y
sudo apt install -y \
  ca-certificates curl git gnupg lsb-release unzip \
  software-properties-common apt-transport-https
```

Reboot if the upgrade installed a new kernel (`linux-image-*`).

### 3.3 Create a dedicated application user (recommended on servers)

Skip this on a personal workstation and use your own account.

```bash
sudo adduser --system --group --home /opt/itaam --shell /usr/sbin/nologin itaam
sudo mkdir -p /opt/itaam
sudo chown itaam:itaam /opt/itaam
```

Developers clone into their home directory instead:

```bash
export ITAAM_HOME="$HOME/ITAAM"
```

The rest of this guide uses `$ITAAM_HOME`. Set it once per shell:

```bash
export ITAAM_HOME="${ITAAM_HOME:-$HOME/ITAAM}"
```

### 3.4 Clone the repository

```bash
git clone https://github.com/nanotester0/ITAAM.git "$ITAAM_HOME"
cd "$ITAAM_HOME"
git checkout arena/01a042e3-itaam
```

If you are installing a merged `main`:

```bash
git clone https://github.com/nanotester0/ITAAM.git "$ITAAM_HOME"
cd "$ITAAM_HOME"
```

Confirm you can see the Docker assets:

```bash
ls docker-compose.yml docker/api.Dockerfile docker/spa.Dockerfile
```

---

## 4. Path A — Frontend console (works today)

This is the credential-retrieval flow: asset search, Show → confirm → 30-second
auto-hide, copy, Arabic/Persian RTL, Administrator / Password User / Auditor.

### 4.1 Install Node.js 22

Ubuntu 26.04’s `nodejs` package **is** 22.x. Use it.

```bash
sudo apt install -y nodejs npm
node -v
npm -v
```

`node -v` must print `v22.…`. If it is older (custom image, leftover NodeSource
from 24.04), install Node 22 from NodeSource **instead of** mixing two repos:

```bash
curl -fsSL https://deb.nodesource.com/setup_22.x | sudo -E bash -
sudo apt install -y nodejs
hash -r
node -v
```

### 4.2 Install frontend dependencies

```bash
cd "$ITAAM_HOME/frontend"
npm ci --no-audit --no-fund
```

`npm ci` uses `package-lock.json` exactly. Do not `npm install` on a clean
checkout unless you intend to change the lockfile.

### 4.3 Start the dev server

```bash
npm run dev
```

Vite binds `0.0.0.0:5173` (see `frontend/vite.config.ts`). On the same machine:

```
http://127.0.0.1:5173
```

From another host on the LAN, use the Ubuntu machine’s IP. The mock API is Vite
middleware — there is no separate backend process. Relative `/api/v1/...` calls
stay on the same origin (required behind a corporate proxy).

### 4.4 Verify the console

In another terminal:

```bash
curl -sS -o /dev/null -w 'index: %{http_code}\n' http://127.0.0.1:5173/
curl -sS 'http://127.0.0.1:5173/api/v1/assets?search=core' | head -c 400; echo
```

You should see HTTP 200 and JSON containing `core-sw-01`.

In the browser:

1. Select **core-sw-01 · Distribution Switch**.
2. Click **Show**, confirm the dialog. The secret appears and auto-hides after 30 s.
3. Switch the header locale to **العربية** or **فارسی** — the chrome mirrors (CSS
   logical properties); the password stays LTR.
4. Switch role to **Auditor** — Show/Copy disappear; metadata remains.
5. Switch role to **Password User**, open **edge-fw-01** — reveal returns 403.
6. Switch back to **Administrator** and open **API docs** in the header (`/docs`). Swagger UI
   loads [`api/openapi.yaml`](../api/openapi.yaml) from `/openapi.yaml`. Try *listAssets* or
   *getHealth*. *revealCredential* still requires the `X-Confirm-Reveal: true` header.

### 4.5 Quality gates (optional, recommended)

```bash
cd "$ITAAM_HOME/frontend"
npm run typecheck
npm run lint
npm run format:check
npm run test
npm run build
```

All five must pass on this branch.

Stop the dev server with `Ctrl+C`.

---

## 5. Path B — Docker Engine + Compose (recommended full stack)

This is the Docker install. Files: [`docker-compose.yml`](../docker-compose.yml)
and everything under [`docker/`](../docker/).

### 5.1 Remove unofficial / snap Docker (conflict prevention)

Ubuntu’s `docker.io` and the Docker CE packages cannot coexist cleanly.

```bash
sudo snap remove docker 2>/dev/null || true
sudo apt remove -y docker.io docker-doc docker-compose docker-compose-v2 \
  docker-buildx podman-docker containerd runc 2>/dev/null || true
```

`apt` reporting that none of those packages are installed is success.

### 5.2 Add Docker’s official apt repository

Ubuntu 26.04 (Resolute) is a supported Docker Engine distro.

```bash
sudo apt update
sudo apt install -y ca-certificates curl
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc

sudo tee /etc/apt/sources.list.d/docker.sources >/dev/null <<'EOF'
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: resolute
Components: stable
Architectures: amd64
Signed-By: /etc/apt/keyrings/docker.asc
EOF
```

If you are on `arm64`, change `Architectures: amd64` to `Architectures: arm64`.

Refreshing from `/etc/os-release` instead of hard-coding the suite:

```bash
sudo tee /etc/apt/sources.list.d/docker.sources >/dev/null <<EOF
Types: deb
URIs: https://download.docker.com/linux/ubuntu
Suites: $(. /etc/os-release && echo "${UBUNTU_CODENAME:-$VERSION_CODENAME}")
Components: stable
Architectures: $(dpkg --print-architecture)
Signed-By: /etc/apt/keyrings/docker.asc
EOF
```

```bash
sudo apt update
```

### 5.3 Install Docker Engine, Buildx, and Compose v2

```bash
sudo apt install -y \
  docker-ce docker-ce-cli containerd.io \
  docker-buildx-plugin docker-compose-plugin
```

Enable and start:

```bash
sudo systemctl enable --now docker containerd
sudo systemctl status docker --no-pager
```

### 5.4 Allow your user to run Docker without sudo

```bash
sudo usermod -aG docker "$USER"
```

**Log out and back in** (or reboot). A new group membership is not visible in an
already-open shell. Then:

```bash
docker run --rm hello-world
docker compose version
```

Both must succeed without `sudo`.

### 5.5 Firewall note (UFW)

Docker **bypasses UFW** for published ports. If this host has a public IP, do not
publish PostgreSQL (`5432`), Vault (`8200`), or Redis to `0.0.0.0` on a network
you do not trust. The compose file currently publishes:

| Host port | Service | Safe on a laptop? | Safe on a public VM? |
|---|---|---|---|
| 5173 | SPA | yes | bind to localhost or put behind TLS |
| 8080 | API | yes | TLS terminator in front |
| 5432 | PostgreSQL | laptop only | **no** — remove the ports mapping |
| 8200 | Vault dev | laptop only | **no** — dev mode has a static root token |

To keep databases off the LAN, delete the `ports:` blocks for `postgres`, `redis`
(if added), and `vault` in `docker-compose.yml`, or add:

```yaml
ports:
  - '127.0.0.1:5432:5432'
```

### 5.6 Start the data plane (works on this branch)

From the repository root:

```bash
cd "$ITAAM_HOME"
docker compose up -d postgres redis vault
docker compose ps
```

Wait until Postgres is healthy:

```bash
docker compose exec postgres pg_isready -U itaam -d itaam
docker compose exec redis redis-cli ping
```

Expected: `itaam:5432 - accepting connections` and `PONG`.

Compose credentials are **development-only** (see `docker-compose.yml`):

| Setting | Value | Never use in production |
|---|---|---|
| PostgreSQL user / db | `itaam` / `itaam` | generate unique roles |
| PostgreSQL password | `local_development_only` | yes, never |
| Vault root token | `local-development-root` | Vault **dev mode** — ephemeral, local only |

### 5.7 Enable Vault Transit (local KEK)

Dev-mode Vault starts empty. The envelope-encryption path needs the Transit
engine and one named key (`itaam-kek`, matching `VAULT_TRANSIT_KEY_NAME`):

```bash
docker compose exec vault vault login local-development-root
docker compose exec vault vault secrets enable transit
docker compose exec vault vault write -f transit/keys/itaam-kek
docker compose exec vault vault read transit/keys/itaam-kek
```

In production there is **no root token**. The API authenticates with a workload
identity (IAM role / managed identity / Kubernetes ServiceAccount). That is
Secret Zero — see [`docs/01-architecture.md`](./01-architecture.md) §4.3.

### 5.8 Confirm PostgreSQL extensions

```bash
docker compose exec postgres psql -U itaam -d itaam -c '\dx'
```

You must see `pg_trgm`, `citext`, and `pgcrypto`. They are created by
[`docker/postgres/init-extensions.sql`](../docker/postgres/init-extensions.sql)
on first init. If the volume already existed from an earlier experiment:

```bash
docker compose exec postgres psql -U itaam -d itaam -c \
  'CREATE EXTENSION IF NOT EXISTS pg_trgm;
   CREATE EXTENSION IF NOT EXISTS citext;
   CREATE EXTENSION IF NOT EXISTS pgcrypto;'
```

### 5.9 What `docker compose up --build` does

```bash
cd "$ITAAM_HOME"
docker compose up --build
```

Intended result (once the Laravel skeleton and image contexts are complete):

| URL | Process |
|---|---|
| `http://127.0.0.1:5173` | SPA (Nginx serving the production bundle) |
| `http://127.0.0.1:8080` | API (Nginx → PHP-FPM 8.3) |
| `127.0.0.1:5432` | PostgreSQL 16 |
| `127.0.0.1:8200` | Vault |

On **this branch** that command will fail at image build for the reasons in §1.1.
Use §5.6 for data stores and Path A for the UI until those images build cleanly.

Rebuild a single service later:

```bash
docker compose build api
docker compose up -d api worker
```

### 5.10 Logs, stop, wipe

```bash
docker compose logs -f postgres redis vault
docker compose stop
docker compose down            # keep named volumes
docker compose down -v         # DESTROYS postgres-data and redis-data
```

`down -v` is irreversible. Never run it against a volume that holds real
credentials.

---

## 6. Path C — Native Ubuntu services

Install PHP 8.3, PostgreSQL 16, Redis, Nginx, Composer, and (optionally) Vault
on the host. Use this when containers are not allowed, or when you want the API
to run under systemd.

### 6.1 PHP 8.3 from packages.sury.org

Do **not** `apt install php` — that is 8.5 on 26.04.
Do **not** `add-apt-repository ppa:ondrej/php` — that PPA has no Resolute pocket.

```bash
sudo apt install -y ca-certificates curl lsb-release
curl -fsSLo /tmp/debsuryorg-archive-keyring.deb \
  https://packages.sury.org/debsuryorg-archive-keyring.deb
sudo dpkg -i /tmp/debsuryorg-archive-keyring.deb
rm /tmp/debsuryorg-archive-keyring.deb

echo "deb [signed-by=/usr/share/keyrings/debsuryorg-archive-keyring.gpg] https://packages.sury.org/php/ $(lsb_release -sc) main" \
  | sudo tee /etc/apt/sources.list.d/php.list

sudo apt update
apt-cache policy php8.3
```

The candidate must come from `packages.sury.org`. Then:

```bash
sudo apt install -y \
  php8.3-cli php8.3-fpm php8.3-common \
  php8.3-pgsql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-intl php8.3-bcmath php8.3-readline \
  php8.3-opcache php8.3-redis php8.3-uuid
```

`ext-openssl` and `ext-sodium` ship in `php8.3-common` on this repo. Confirm:

```bash
php8.3 -v
php8.3 -m | grep -E 'openssl|sodium|pdo_pgsql|mbstring|intl|redis'
sudo update-alternatives --set php /usr/bin/php8.3
php -v    # must still be 8.3.x
```

`sodium` is required: credential zeroization uses `sodium_memzero`. If `php -m`
does not list `sodium`, install `php8.3-sodium` explicitly.

Enable FPM:

```bash
sudo systemctl enable --now php8.3-fpm
sudo systemctl status php8.3-fpm --no-pager
```

Apply the same hardening the container uses. Copy, do not invent:

```bash
sudo cp "$ITAAM_HOME/docker/php/security.ini" \
  /etc/php/8.3/fpm/conf.d/99-itaam-security.ini
sudo cp "$ITAAM_HOME/docker/php/opcache.ini" \
  /etc/php/8.3/fpm/conf.d/99-itaam-opcache.ini
```

For a **dev** host, OPcache `validate_timestamps=0` will serve stale PHP after
every edit. Override only on that machine:

```bash
echo 'opcache.validate_timestamps=1
opcache.revalidate_freq=0' \
  | sudo tee /etc/php/8.3/fpm/conf.d/99-itaam-opcache-dev.ini
```

```bash
sudo systemctl reload php8.3-fpm
```

### 6.2 Composer 2

```bash
curl -sS https://getcomposer.org/installer -o /tmp/composer-setup.php
php8.3 /tmp/composer-setup.php --install-dir=/tmp --filename=composer
sudo mv /tmp/composer /usr/local/bin/composer
sudo chmod 755 /usr/local/bin/composer
rm /tmp/composer-setup.php
composer -V
```

Prefer verifying the installer SHA-384 published at
<https://getcomposer.org/download/> before running it on a production host.

When `backend/composer.lock` exists:

```bash
cd "$ITAAM_HOME/backend"
composer install --prefer-dist --no-interaction
```

Until the lockfile and Laravel skeleton are in the tree, `composer install`
pulls packages but there is no `artisan` binary to boot.

### 6.3 PostgreSQL 16 from PGDG

Ubuntu 26.04’s `postgresql` package is version **18**. Pin 16 from apt.postgresql.org
(Resolute is a supported suite).

```bash
sudo apt install -y postgresql-common
sudo /usr/share/postgresql-common/pgdg/apt.postgresql.org.sh
sudo apt update
sudo apt install -y postgresql-16 postgresql-contrib-16
```

If the helper script is missing on a minimal image, configure the repo by hand:

```bash
sudo apt install -y curl ca-certificates
sudo install -d /usr/share/postgresql-common/pgdg
sudo curl -fsSLo /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc \
  https://www.postgresql.org/media/keys/ACCC4CF8.asc

sudo tee /etc/apt/sources.list.d/pgdg.sources >/dev/null <<'EOF'
Types: deb
URIs: https://apt.postgresql.org/pub/repos/apt
Suites: resolute-pgdg
Architectures: amd64
Components: main
Signed-By: /usr/share/postgresql-common/pgdg/apt.postgresql.org.asc
EOF

sudo apt update
sudo apt install -y postgresql-16 postgresql-contrib-16
```

Use `Architectures: arm64` on ARM hosts.

Create the application role and database. Generate a password; do not reuse the
compose demo password on a real host:

```bash
DB_PASSWORD="$(openssl rand -base64 32)"
echo "ITAAM DB password (store in a secret manager, not chat): $DB_PASSWORD"

sudo -u postgres psql <<SQL
CREATE USER itaam WITH PASSWORD '${DB_PASSWORD}' LOGIN;
CREATE DATABASE itaam OWNER itaam;
GRANT ALL PRIVILEGES ON DATABASE itaam TO itaam;
SQL

sudo -u postgres psql -d itaam <<'SQL'
CREATE EXTENSION IF NOT EXISTS pg_trgm;
CREATE EXTENSION IF NOT EXISTS citext;
CREATE EXTENSION IF NOT EXISTS pgcrypto;
SQL
```

`CREATE EXTENSION` needs a superuser (or a role that owns the database and is
allowed to create extensions). The application role `itaam` must **not** be
superuser.

Listen on localhost only (default). Confirm:

```bash
sudo systemctl enable --now postgresql
sudo -u postgres psql -c 'SHOW server_version;'
psql -h 127.0.0.1 -U itaam -d itaam -c 'SELECT extname FROM pg_extension;'
```

Require TLS from remote clients when you eventually open the port — see
`ssl = on` in `/etc/postgresql/16/main/postgresql.conf`. Local sockets are fine
for a single-host install.

### 6.4 Redis 7+

```bash
sudo apt install -y redis-server
```

Ubuntu 26.04 packages Redis 8.x, which satisfies Redis 7+. Bind to localhost and
require a password on any host that is not a locked-down laptop:

```bash
REDIS_PASSWORD="$(openssl rand -base64 32)"
echo "ITAAM Redis password: $REDIS_PASSWORD"

sudo sed -i 's/^#\? bind .*/bind 127.0.0.1 ::1/' /etc/redis/redis.conf
sudo sed -i 's/^#\? protected-mode .*/protected-mode yes/' /etc/redis/redis.conf
echo "requirepass ${REDIS_PASSWORD}" | sudo tee -a /etc/redis/redis.conf >/dev/null

sudo systemctl enable --now redis-server
redis-cli -a "$REDIS_PASSWORD" ping
```

Expected: `PONG`. Redis holds sessions, cache, queues, and rate-limit counters —
never expose it on a public interface.

### 6.5 Nginx

```bash
sudo apt install -y nginx
sudo systemctl enable --now nginx
```

Site config for the API is the same contract as
[`docker/nginx/api.conf`](../docker/nginx/api.conf): one front controller, no
other PHP files reachable, reveal URLs not written to the access log, TLS 1.3
only in production.

Create a site (adjust `root` when `backend/public` exists):

```bash
sudo tee /etc/nginx/sites-available/itaam.conf >/dev/null <<'NGINX'
server {
    listen 127.0.0.1:8080;
    server_name _;
    root /home/YOURUSER/ITAAM/backend/public;
    index index.php;

    server_tokens off;
    client_max_body_size 8m;

    add_header X-Content-Type-Options "nosniff" always;
    add_header X-Frame-Options "DENY" always;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ ^/index\.php(/|$) {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        fastcgi_read_timeout 30s;
        internal;
    }

    location ~ \.php$ { return 404; }

    location ~ /\.(?!well-known).* { deny all; }

    location ~ /reveal$ {
        access_log off;
        try_files $uri $uri/ /index.php?$query_string;
    }
}
NGINX
```

Replace `YOURUSER` (and `root`) before enabling:

```bash
sudo sed -i "s|/home/YOURUSER/ITAAM|$ITAAM_HOME|g" /etc/nginx/sites-available/itaam.conf
sudo ln -sfn /etc/nginx/sites-available/itaam.conf /etc/nginx/sites-enabled/itaam.conf
sudo nginx -t
sudo systemctl reload nginx
```

Production TLS (Let’s Encrypt), only after DNS points at this host:

```bash
sudo apt install -y certbot python3-certbot-nginx
# sudo certbot --nginx -d itaam.example.org
```

Force TLS 1.3 in the resulting server block:

```
ssl_protocols TLSv1.3;
ssl_prefer_server_ciphers off;
```

### 6.6 HashiCorp Vault (local KMS) — optional if you already run Path B Vault

Production authenticates to AWS KMS / Azure Key Vault / Vault with **workload
identity**. A static token on the host is a Secret Zero and is forbidden outside
local development.

Local Vault via HashiCorp’s apt repo:

```bash
sudo curl -fsSL https://apt.releases.hashicorp.com/gpg \
  | sudo gpg --dearmor -o /usr/share/keyrings/hashicorp-archive-keyring.gpg

echo "deb [signed-by=/usr/share/keyrings/hashicorp-archive-keyring.gpg] https://apt.releases.hashicorp.com $(lsb_release -cs) main" \
  | sudo tee /etc/apt/sources.list.d/hashicorp.list

sudo apt update
sudo apt install -y vault
```

If HashiCorp has not published a `resolute` pocket yet, run Vault as the
`vault` service from Path B (`docker compose up -d vault`) and point PHP at
`http://127.0.0.1:8200`. Do not bake `VAULT_DEV_ROOT_TOKEN_ID` into a unit file
on a shared server.

### 6.7 Application environment

Never commit `.env`. Create it only on the machine, mode `600`.

```bash
install -m 600 /dev/null "$ITAAM_HOME/backend/.env"
```

Fill in (values must match what you created above):

```
APP_NAME=ITAAM
APP_ENV=local
APP_DEBUG=false
APP_URL=http://127.0.0.1:8080

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=itaam
DB_USERNAME=itaam
DB_PASSWORD=replace-with-the-openssl-password

REDIS_HOST=127.0.0.1
REDIS_PASSWORD=replace-with-the-redis-password
CACHE_STORE=redis
SESSION_DRIVER=redis
QUEUE_CONNECTION=redis

VAULT_KMS_DRIVER=hashicorp
VAULT_HASHICORP_ADDR=http://127.0.0.1:8200
VAULT_TRANSIT_KEY_NAME=itaam-kek
VAULT_KEK_VERSION=v1
```

Rules that will not be bent:

- No `KMS_SECRET_KEY`, no AWS access key, no Azure client secret in this file.
  KMS adapters use ambient identity.
- `APP_DEBUG=true` is local-only. Debug pages must never render next to a vault.
- `APP_KEY` (Laravel cookie key) is **not** the KEK. Rotating it does not decrypt
  credentials; leaking it does not either.

Once `artisan` exists:

```bash
cd "$ITAAM_HOME/backend"
php artisan key:generate --force
php artisan migrate --force
php artisan db:seed --class=Database\\Seeders\\RolePermissionSeeder
php artisan config:cache
```

Queue worker and scheduler (same idea as the `worker` service in compose):

```bash
php artisan queue:work redis --tries=3 --max-time=3600
php artisan schedule:work
```

Put those under systemd, running as `itaam`, with `ProtectSystem=strict` and
`ReadWritePaths=` limited to `storage/` and `bootstrap/cache`. Do not run PHP as
root.

### 6.8 Frontend against a real API

Path A’s mock is Vite-only (`apply: 'serve'`). A production SPA is a static
bundle:

```bash
cd "$ITAAM_HOME/frontend"
npm ci --no-audit --no-fund
npm run build
```

Serve `frontend/dist` with Nginx (see [`docker/nginx/spa.conf`](../docker/nginx/spa.conf)):
hashed `/assets/` cached forever, `index.html` `no-store`, CSP with no CDN.
Proxy `/api/` to the PHP-FPM vhost so the browser never calls a second origin.

---

## 7. End-to-end verification checklist

Run these after the path you chose.

### 7.1 Host

```bash
. /etc/os-release && echo "$PRETTY_NAME"
uname -r
```

### 7.2 Path A

```bash
cd "$ITAAM_HOME/frontend"
node -v                    # v22.x
npm run test               # 14 tests
curl -sS -o /dev/null -w '%{http_code}\n' http://127.0.0.1:5173/
```

### 7.3 Path B

```bash
docker compose ps
docker compose exec postgres pg_isready -U itaam -d itaam
docker compose exec redis redis-cli ping
docker compose exec vault vault status
```

### 7.4 Path C

```bash
php -v | head -1           # PHP 8.3.x — not 8.5
php -m | grep sodium
psql --version             # 16.x
redis-cli ping
nginx -t
composer -V
```

### 7.5 Security smoke (any path that serves HTTP)

- Reveal without `X-Confirm-Reveal: true` → HTTP 400.
- Password User + unassigned asset → HTTP 403, envelope `{errors, meta}`.
- Successful reveal → `Cache-Control: no-store`.
- Response body never contains a stack trace.
- `journalctl` / Nginx access log on `/reveal` does not contain the secret
  (API nginx turns `access_log off` for that location).

---

## 8. Day-2 operations

| Task | Command |
|---|---|
| Start console | `cd "$ITAAM_HOME/frontend" && npm run dev` |
| Start data plane | `cd "$ITAAM_HOME" && docker compose up -d postgres redis vault` |
| Follow logs | `docker compose logs -f` |
| Stop data plane | `docker compose stop` |
| PHP-FPM reload after ini change | `sudo systemctl reload php8.3-fpm` |
| Nginx reload | `sudo nginx -t && sudo systemctl reload nginx` |
| PostgreSQL status | `sudo systemctl status postgresql` |

Activate CI on GitHub (the workflow is **not** under `.github/workflows/` on this
branch — the push token lacks the `workflows` permission):

```bash
mkdir -p .github/workflows
cp ci/github-actions.yml .github/workflows/ci.yml
```

Commit that copy from an identity that is allowed to write workflow files.

---

## 9. Hardening that belongs on Ubuntu 26.04

These are host controls. They do not replace the application threat model in
[`docs/01-architecture.md`](./01-architecture.md) §7.

1. **Unattended security updates**
   ```bash
   sudo apt install -y unattended-upgrades
   sudo dpkg-reconfigure -plow unattended-upgrades
   ```
2. **UFW** — default deny in, allow SSH from your admin network only, allow
   80/443 once TLS is on. Do not open 5432, 6379, or 8200.
   ```bash
   sudo ufw default deny incoming
   sudo ufw default allow outgoing
   sudo ufw allow OpenSSH
   sudo ufw enable
   ```
3. **fail2ban** on `sshd` if the host is reachable from the internet.
4. **No plaintext credentials in shell history.** Prefix secret assignments with
   a space if `HISTCONTROL=ignorespace`, or use `read -s`.
5. **Disk encryption** (LUKS) on any laptop that will reveal production-like
   secrets, even in a demo.
6. **Swap.** Secrets live in PHP worker memory. Disable swap on dedicated vault
   VMs or use encrypted swap. `sodium_memzero` cannot wipe a page that was
   swapped out before the call.
7. **Time.** Audit timestamps are UTC. Install `chrony` and stay in sync.

---

## 10. Troubleshooting

| Symptom | Cause | Fix |
|---|---|---|
| `php -v` shows 8.5 | Distro metapackage | Install `php8.3-*` from Sury; `update-alternatives --set php /usr/bin/php8.3` |
| `Unable to locate package php8.3` | `ppa:ondrej/php` or no Sury list | Use §6.1. Confirm `lsb_release -sc` is `resolute` |
| `404` from `ppa.launchpadcontent.net/.../resolute` | Old Ondřej PPA | `sudo add-apt-repository --remove ppa:ondrej/php` |
| `composer: command not found` | Installer not moved to `PATH` | §6.2 |
| `node: command not found` or v18 | Incomplete install | §4.1 |
| `npm ci` fails on `EACCES` | Packages owned by root | Never `sudo npm`. `sudo chown -R "$USER:$USER" frontend/node_modules ~/.npm` |
| `docker: permission denied` | User not in `docker` group, or group not reloaded | §5.4 — log out fully |
| `docker compose: command not found` | Compose v1 / missing plugin | Install `docker-compose-plugin` (§5.3). The command is `docker compose`, two words |
| Postgres healthy but no extensions | Volume created before the init script was mounted | `CREATE EXTENSION` by hand (§5.8) |
| Vault 403 on wrap/unwrap | Transit engine or key missing | §5.7 |
| Port 5173 in use | Another Vite | `lsof -i :5173` then stop it, or `npm run dev -- --port 5174` |
| Browser loads UI, API 404 | You opened the SPA production build without the mock or without an `/api` proxy | Path A uses `npm run dev`, not `npm run preview` against a missing API |
| `apt-get` lock / permission denied | Not using sudo, or another apt | `sudo` the command; `sudo lsof /var/lib/dpkg/lock-frontend` |

---

## 11. Uninstall

Frontend only:

```bash
rm -rf "$ITAAM_HOME/frontend/node_modules" "$ITAAM_HOME/frontend/dist"
```

Docker stack:

```bash
cd "$ITAAM_HOME"
docker compose down -v
```

Docker Engine itself:

```bash
sudo apt purge -y docker-ce docker-ce-cli containerd.io \
  docker-buildx-plugin docker-compose-plugin
sudo rm -rf /var/lib/docker /var/lib/containerd
```

Native packages (destroys local PostgreSQL 16 data):

```bash
sudo apt purge -y php8.3* postgresql-16 redis-server nginx
sudo rm -f /etc/apt/sources.list.d/php.list \
           /etc/apt/sources.list.d/php.sources \
           /etc/apt/sources.list.d/pgdg.sources \
           /etc/apt/sources.list.d/docker.sources \
           /etc/nginx/sites-enabled/itaam.conf
```

---

## 12. Related documents

| Document | Why you open it after install |
|---|---|
| [Architecture](./01-architecture.md) | Why this topology, Secret Zero, encryption boundary |
| [Data model](./02-data-model.md) | What `migrate` will create |
| [Project structure](./03-project-structure.md) | Where to put the next file |
| [Credential retrieval flow](./04-credential-retrieval-flow.md) | The path you just clicked in the UI |
| [User and Administrator Guide](./06-user-and-administrator-guide.md) | How to operate the console and administer the vault |
| [Ansible — Ubuntu 26.04](./07-ansible-ubuntu-26.04.md) | The same host steps, automated |
| [`api/openapi.yaml`](../api/openapi.yaml) | HTTP contract (Swagger UI at `/docs`) |
| [`docker-compose.yml`](../docker-compose.yml) | The Docker map |

**Previous:** [Deliverable 4 — Credential Retrieval Flow](./04-credential-retrieval-flow.md) ·
**Next:** [User and Administrator Guide](./06-user-and-administrator-guide.md)

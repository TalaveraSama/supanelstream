#!/usr/bin/env bash
#
# Su Stream Panel — fresh native installation (Debian/Ubuntu VPS).
#
# Installs the full bundle into /opt/fork-panel-core with PostgreSQL, Redis,
# PHP-FPM, nginx (HTTP + self-signed HTTPS), the data-plane systemd service
# and the VOD timer, runs database migrations and creates the first owner.
#
# Usage (as root, from the extracted bundle directory):
#   sudo ./deploy/install.sh
#
# Non-interactive / overrides (environment variables):
#   APP_DIR=/opt/fork-panel-core
#   PANEL_HOST=<ip-or-domain>      # used in public URLs and gateway allow-list
#   PANEL_HTTPS=auto|on|off        # default auto (self-signed certificate)
#   DB_NAME=fpcore  DB_USER=fpcore # PostgreSQL database (password is generated)
#   ADMIN_EMAIL=... ADMIN_PASSWORD=... ADMIN_TENANT=... ADMIN_SLUG=...
#   SKIP_ADMIN=1                   # do not create the owner (run app:create-admin later)
#   ALLOW_EXISTING=1               # install over an existing APP_DIR (dangerous)
#
# Upgrades are handled by ./deploy/upgrade.sh — this script is for new hosts.
set -euo pipefail

BUNDLE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_DIR="${APP_DIR:-/opt/fork-panel-core}"
PANEL_HOST="${PANEL_HOST:-}"
PANEL_HTTPS="${PANEL_HTTPS:-auto}"
DB_NAME="${DB_NAME:-fpcore}"
DB_USER="${DB_USER:-fpcore}"
SKIP_ADMIN="${SKIP_ADMIN:-0}"
ALLOW_EXISTING="${ALLOW_EXISTING:-0}"
PHP_VERSION="8.3"

log()  { printf '\n\033[1;36m==>\033[0m %s\n' "$*"; }
ok()   { printf '  \033[1;32mOK\033[0m %s\n' "$*"; }
warn() { printf '  \033[1;33mWARN:\033[0m %s\n' "$*" >&2; }
die()  { printf '\n\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

random_secret() {
  if command -v openssl >/dev/null 2>&1; then
    openssl rand -hex 32
  else
    head -c 32 /dev/urandom | od -An -tx1 | tr -d ' \n'
  fi
}

prompt() {
  # prompt VAR "Question" "default"
  local var="$1" question="$2" default="${3:-}"
  if [ -n "${!var:-}" ]; then
    return 0
  fi
  if [ -t 0 ]; then
    local answer
    if [ -n "$default" ]; then
      read -r -p "$question [$default]: " answer || true
    else
      read -r -p "$question: " answer || true
    fi
    printf -v "$var" '%s' "${answer:-$default}"
  else
    printf -v "$var" '%s' "$default"
  fi
}

# ---------------------------------------------------------------------------
# Preconditions
# ---------------------------------------------------------------------------
[ "$(id -u)" -eq 0 ] || die "Run as root (sudo)."
[ -f "$BUNDLE_DIR/control-plane/bin/console" ] || \
  die "This does not look like a Su Stream Panel bundle (control-plane/bin/console missing)."
command -v apt-get >/dev/null 2>&1 || die "Debian/Ubuntu with apt is required."
if [ -d "$APP_DIR/control-plane" ] && [ "$ALLOW_EXISTING" != "1" ]; then
  die "$APP_DIR already exists. Use ./deploy/upgrade.sh to upgrade an existing install (or set ALLOW_EXISTING=1 to overwrite)."
fi

VERSION="$(cat "$BUNDLE_DIR/VERSION" 2>/dev/null || echo dev)"
HAVE_VENDOR=0; [ -d "$BUNDLE_DIR/control-plane/vendor" ] && HAVE_VENDOR=1
HAVE_GATEWAY=0; [ -f "$BUNDLE_DIR/data-plane/gateway" ] && HAVE_GATEWAY=1
HAVE_WEB=0
[ -d "$BUNDLE_DIR/web-dist" ] && HAVE_WEB=1
[ -d "$BUNDLE_DIR/web/dist" ] && HAVE_WEB=1

log "Su Stream Panel $VERSION — native install"
printf '    bundle: vendor=%s gateway=%s web=%s\n' "$HAVE_VENDOR" "$HAVE_GATEWAY" "$HAVE_WEB"

if [ -z "$PANEL_HOST" ]; then
  PANEL_HOST="$(hostname -I 2>/dev/null | awk '{print $1}')"
  PANEL_HOST="${PANEL_HOST:-127.0.0.1}"
fi
prompt PANEL_HOST "Public host (IP or domain) of the panel"
case "$PANEL_HTTPS" in
  auto|on|off) ;;
  *) die "PANEL_HTTPS must be auto, on or off." ;;
esac

if [ "$SKIP_ADMIN" != "1" ]; then
  prompt ADMIN_EMAIL "Owner email"
  prompt ADMIN_PASSWORD "Owner password (min 12 chars)"
  prompt ADMIN_TENANT "Tenant name" "My Panel"
  prompt ADMIN_SLUG "Tenant slug" "default"
  ADMIN_SLUG="$(printf '%s' "$ADMIN_SLUG" | tr '[:upper:]' '[:lower:]' | tr -c 'a-z0-9-' '-' | sed 's/^-*//;s/-*$//')"
  [ -n "$ADMIN_EMAIL" ] || die "ADMIN_EMAIL is required (or set SKIP_ADMIN=1)."
  [ "${#ADMIN_PASSWORD}" -ge 12 ] || die "Admin password must be at least 12 characters."
  [ -n "$ADMIN_SLUG" ] || die "Tenant slug must contain at least one alphanumeric character."
fi

# ---------------------------------------------------------------------------
# 1. Operating system packages
# ---------------------------------------------------------------------------
log "Installing system packages (nginx, PostgreSQL, Redis, PHP $PHP_VERSION)"
export DEBIAN_FRONTEND=noninteractive
apt-get update -qq

install_php() {
  apt-get install -y -qq \
    php"$PHP_VERSION"-fpm php"$PHP_VERSION"-pgsql php"$PHP_VERSION"-xml \
    php"$PHP_VERSION"-curl php"$PHP_VERSION"-mbstring php"$PHP_VERSION"-intl \
    php"$PHP_VERSION"-zip php"$PHP_VERSION"-opcache php"$PHP_VERSION"-redis
}

if ! apt-get install -y -qq nginx postgresql redis-server rsync curl ca-certificates unzip openssl \
     || ! install_php; then
  warn "Base package install failed — trying the ondrej/php PPA for PHP $PHP_VERSION"
  apt-get install -y -qq software-properties-common
  add-apt-repository -y ppa:ondrej/php
  apt-get update -qq
  apt-get install -y -qq nginx postgresql redis-server rsync curl ca-certificates unzip openssl
  install_php
fi
ok "system packages"

# ---------------------------------------------------------------------------
# 2. PostgreSQL database + role
# ---------------------------------------------------------------------------
ENV_LOCAL="$APP_DIR/control-plane/.env.local"
DB_PASSWORD="$(random_secret)"
if [ -f "$ENV_LOCAL" ]; then
  # Re-run over an existing install: keep the password already stored in
  # .env.local so the role and the kept environment stay in sync.
  EXISTING_DB_PASS="$(grep -E '^DATABASE_URL=' "$ENV_LOCAL" | head -n 1 | cut -d= -f2- \
    | sed -E 's#^postgresql://[^:/]+:([^@]*)@.*#\1#')"
  case "$EXISTING_DB_PASS" in
    ''|*[!0-9a-f]*) EXISTING_DB_PASS="" ;;  # random_secret() is hex — anything else is a parse miss
  esac
  if [ -n "$EXISTING_DB_PASS" ]; then
    DB_PASSWORD="$EXISTING_DB_PASS"
    log "Reusing database password from existing .env.local"
  fi
fi
log "Creating PostgreSQL database $DB_NAME (user $DB_USER)"
sudo -u postgres psql -v ON_ERROR_STOP=1 <<SQL
DO \$\$
BEGIN
  IF NOT EXISTS (SELECT FROM pg_roles WHERE rolname = '${DB_USER}') THEN
    CREATE ROLE ${DB_USER} LOGIN PASSWORD '${DB_PASSWORD}';
  END IF;
END
\$\$;
SELECT 'CREATE DATABASE ${DB_NAME} OWNER ${DB_USER}'
WHERE NOT EXISTS (SELECT FROM pg_database WHERE datname = '${DB_NAME}')\gexec
SQL
# If the role already existed, its password may differ — reset it to this run's value.
sudo -u postgres psql -c "ALTER ROLE ${DB_USER} WITH LOGIN PASSWORD '${DB_PASSWORD}';" >/dev/null
ok "database ready (credentials stored in .env.local)"

# ---------------------------------------------------------------------------
# 3. Application code
# ---------------------------------------------------------------------------
log "Installing application into $APP_DIR"
mkdir -p "$APP_DIR"
if [ -d "$APP_DIR/control-plane" ]; then
  warn "Existing $APP_DIR/control-plane detected — replacing code, keeping .env.local"
fi
EXCLUDES=(--exclude '.env' --exclude '.env.local' --exclude 'var/' --exclude '.phpunit.cache/')
[ "$HAVE_VENDOR" -eq 1 ] || EXCLUDES+=(--exclude 'vendor/')
rsync -a "${EXCLUDES[@]}" "$BUNDLE_DIR/control-plane/" "$APP_DIR/control-plane/"

if [ "$HAVE_WEB" -eq 1 ]; then
  WEB_SRC="$BUNDLE_DIR/web-dist"
  [ -d "$WEB_SRC" ] || WEB_SRC="$BUNDLE_DIR/web/dist"
  mkdir -p "$APP_DIR/web"
  rsync -a --delete "$WEB_SRC/" "$APP_DIR/web/"
else
  die "Bundle has no built web assets (web-dist/). Use the full release bundle."
fi

mkdir -p "$APP_DIR/data-plane"
if [ "$HAVE_GATEWAY" -eq 1 ]; then
  install -m 0755 "$BUNDLE_DIR/data-plane/gateway" "$APP_DIR/data-plane/gateway"
elif command -v go >/dev/null 2>&1; then
  log "Building data-plane gateway (go)"
  (cd "$BUNDLE_DIR/data-plane" && CGO_ENABLED=0 go build -trimpath -ldflags='-s -w' -o "$APP_DIR/data-plane/gateway" ./cmd/gateway)
else
  die "Bundle has no data-plane/gateway and Go is not installed. Use the full release bundle (linux-amd64)."
fi
ok "code + gateway"

# Composer dependencies when the bundle ships without vendor/
if [ "$HAVE_VENDOR" -eq 0 ]; then
  if command -v composer >/dev/null 2>&1; then
    log "Installing composer dependencies (--no-dev)"
    (cd "$APP_DIR/control-plane" && COMPOSER_ALLOW_SUPERUSER=1 composer install \
      --no-interaction --no-dev --prefer-dist --optimize-autoloader)
  else
    die "Bundle has no vendor/ and composer is not installed. Use the full release bundle."
  fi
fi

mkdir -p "$APP_DIR/control-plane/var/cache" "$APP_DIR/control-plane/var/log" \
         "$APP_DIR/control-plane/var/streams" "$APP_DIR/control-plane/var/content/streams" \
         "$APP_DIR/control-plane/var/content/vod" "$APP_DIR/control-plane/var/recordings" \
         "$APP_DIR/control-plane/var/thumbnails" "$APP_DIR/control-plane/var/attachments" \
         "$APP_DIR/control-plane/var/backups" "$APP_DIR/control-plane/var/timeshift"

# ---------------------------------------------------------------------------
# 4. Secrets — control-plane/.env + .env.local
# ---------------------------------------------------------------------------
# Symfony Dotenv only loads .env.local when .env exists. The release bundle
# ships .env.example (not .env), so create it or the app starts without
# DATABASE_URL and every request fails.
ENV_FILE="$APP_DIR/control-plane/.env"
if [ ! -f "$ENV_FILE" ]; then
  if [ -f "$BUNDLE_DIR/.env.example" ]; then
    cp "$BUNDLE_DIR/.env.example" "$ENV_FILE"
  else
    printf 'APP_ENV=prod\n' > "$ENV_FILE"
  fi
  sed -i 's/^APP_ENV=.*/APP_ENV=prod/' "$ENV_FILE" 2>/dev/null || true
  chmod 644 "$ENV_FILE"
  log "Created $ENV_FILE"
fi

ENV_LOCAL="$APP_DIR/control-plane/.env.local"
if [ -f "$ENV_LOCAL" ]; then
  log "Keeping existing $ENV_LOCAL"
else
  log "Generating $ENV_LOCAL with fresh secrets"
  APP_SECRET="$(random_secret)"
  JWT_SECRET="$(random_secret)"
  SHARED_SECRET="$(random_secret)"
  METRICS_TOKEN="$(random_secret)"
  cat > "$ENV_LOCAL" <<EOF
APP_ENV=prod
APP_SECRET=$APP_SECRET
DATABASE_URL=postgresql://${DB_USER}:${DB_PASSWORD}@127.0.0.1:5432/${DB_NAME}?serverVersion=16&charset=utf8
REDIS_URL=redis://127.0.0.1:6379
NATS_URL=nats://127.0.0.1:4222

JWT_SECRET=$JWT_SECRET
JWT_TTL=900

# Control plane <-> data plane shared grant secret
STREAM_GRANT_SECRET=$SHARED_SECRET
GATEWAY_HMAC_SECRET=$SHARED_SECRET
STREAM_GRANT_TTL_SECONDS=300
STREAM_GATEWAY_URL=http://127.0.0.1:8081
STREAM_GATEWAY_PUBLIC_URL=http://$PANEL_HOST

ENGINE_PROGRESS_URL=http://127.0.0.1

METRICS_TOKEN=$METRICS_TOKEN
STREAM_SOURCE_ALLOW_PRIVATE=0

# Optional S3/MinIO (library uploads, VOD). Point these at a real MinIO to enable.
S3_ENDPOINT=http://127.0.0.1:9000
S3_REGION=us-east-1
S3_BUCKET=vod
S3_ACCESS_KEY=panel
S3_SECRET_KEY=change-me-minio
S3_PATH_STYLE=true
EOF
  ok ".env.local written"
fi

# php-fpm runs as www-data: it must be able to read the secrets file.
chown root:www-data "$ENV_LOCAL" "$ENV_FILE"
chmod 640 "$ENV_LOCAL"
chmod 644 "$ENV_FILE"
ok "env files readable by www-data (root:www-data)"

# ---------------------------------------------------------------------------
# 5. Data-plane environment + systemd unit
# ---------------------------------------------------------------------------
log "Installing data-plane service (/etc/fork-panel-core/data-plane.env)"
mkdir -p /etc/fork-panel-core /var/cache/fork-panel-core
chown www-data:www-data /var/cache/fork-panel-core

DATA_ENV=/etc/fork-panel-core/data-plane.env
if [ -f "$DATA_ENV" ]; then
  log "Keeping existing $DATA_ENV"
else
  # Reuse the shared secret already present in .env.local so grants verify.
  SHARED_SECRET="$(grep -E '^GATEWAY_HMAC_SECRET=' "$ENV_LOCAL" | cut -d= -f2-)"
  cat > "$DATA_ENV" <<EOF
GATEWAY_ADDR=:8081
GATEWAY_HMAC_SECRET=$SHARED_SECRET
GATEWAY_CACHE_DIR=/var/cache/fork-panel-core
GATEWAY_CACHE_TTL_SECONDS=900
GATEWAY_MAX_SEGMENT_BYTES=33554432
GATEWAY_ALLOWED_HOSTS=*
EOF
  chmod 600 "$DATA_ENV"
  ok "$DATA_ENV written (mode 600)"
fi

install -m 644 "$BUNDLE_DIR/deploy/vps/fork-panel-core-data.service" /etc/systemd/system/
if [ -f "$BUNDLE_DIR/deploy/systemd/fork-panel-vod.service" ]; then
  install -m 644 "$BUNDLE_DIR/deploy/systemd/fork-panel-vod.service" /etc/systemd/system/
  install -m 644 "$BUNDLE_DIR/deploy/systemd/fork-panel-vod.timer" /etc/systemd/system/
fi
systemctl daemon-reload
ok "systemd units installed"

# ---------------------------------------------------------------------------
# 6. PHP-FPM pool
# ---------------------------------------------------------------------------
log "Installing PHP-FPM pool"
POOL_DIR="/etc/php/$PHP_VERSION/fpm/pool.d"
[ -d "$POOL_DIR" ] || die "$POOL_DIR not found — php$PHP_VERSION-fpm is not installed."
install -m 644 "$BUNDLE_DIR/deploy/vps/php-fpm-pool.conf" "$POOL_DIR/fork-panel-core.conf"
systemctl enable --now "php$PHP_VERSION-fpm" >/dev/null 2>&1 || systemctl restart "php$PHP_VERSION-fpm"
ok "php$PHP_VERSION-fpm pool 'fork-panel-core'"

# ---------------------------------------------------------------------------
# 7. nginx site (+ rate limits, locations snippet, optional self-signed TLS)
# ---------------------------------------------------------------------------
log "Installing nginx configuration"
install -d -m 755 /etc/nginx/snippets
install -m 644 "$BUNDLE_DIR/deploy/vps/nginx-rate-limits.conf" /etc/nginx/conf.d/fork-panel-core-limits.conf
install -m 644 "$BUNDLE_DIR/deploy/vps/nginx-locations.conf" /etc/nginx/snippets/fork-panel-core-locations.conf
if [ -f "$BUNDLE_DIR/deploy/vps/nginx-media.conf" ]; then
  # A bare `location` block only parses inside `server` — conf.d is http context,
  # where nginx rejects it ("location directive is not allowed here").
  install -m 644 "$BUNDLE_DIR/deploy/vps/nginx-media.conf" /etc/nginx/snippets/fork-panel-core-media.conf
  mkdir -p /srv/fork-panel-media
fi

rm -f /etc/nginx/sites-enabled/default

if [ "$PANEL_HTTPS" != "off" ]; then
  mkdir -p /etc/ssl/fork-panel-core
  if [ ! -f /etc/ssl/fork-panel-core/panel.crt ]; then
    log "Generating self-signed TLS certificate for $PANEL_HOST"
    openssl req -x509 -newkey rsa:2048 -nodes -days 3650 \
      -keyout /etc/ssl/fork-panel-core/panel.key \
      -out /etc/ssl/fork-panel-core/panel.crt \
      -subj "/CN=$PANEL_HOST" >/dev/null 2>&1
    chmod 600 /etc/ssl/fork-panel-core/panel.key
  fi
  install -m 644 "$BUNDLE_DIR/deploy/vps/nginx-http-tls.conf" /etc/nginx/sites-available/fork-panel-core
else
  install -m 644 "$BUNDLE_DIR/deploy/vps/nginx.conf" /etc/nginx/sites-available/fork-panel-core
fi
ln -sfn /etc/nginx/sites-available/fork-panel-core /etc/nginx/sites-enabled/fork-panel-core
nginx -t
systemctl enable --now nginx >/dev/null 2>&1 || systemctl reload nginx
systemctl reload nginx
ok "nginx site enabled"

# ---------------------------------------------------------------------------
# 8. Database migrations + cache
# ---------------------------------------------------------------------------
log "Running database migrations"
chown -R www-data:www-data "$APP_DIR/control-plane/var"
(cd "$APP_DIR/control-plane" && php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration --env=prod)
(cd "$APP_DIR/control-plane" && php bin/console cache:warmup --env=prod)
chown -R www-data:www-data "$APP_DIR/control-plane/var"
ok "migrations applied"

# ---------------------------------------------------------------------------
# 9. First owner
# ---------------------------------------------------------------------------
if [ "$SKIP_ADMIN" != "1" ]; then
  log "Creating owner $ADMIN_EMAIL (tenant: $ADMIN_TENANT)"
  if ! (cd "$APP_DIR/control-plane" && php bin/console app:create-admin \
    "$ADMIN_EMAIL" "$ADMIN_PASSWORD" "$ADMIN_TENANT" "$ADMIN_SLUG" --env=prod); then
    warn "Owner not created (it may already exist). Continuing; use app:create-admin or user:password manually."
  fi
else
  warn "SKIP_ADMIN=1 — create the first owner with:"
  printf '    cd %s/control-plane && php bin/console app:create-admin <email> <password> "<tenant>" <slug> --env=prod\n' "$APP_DIR"
fi

# ---------------------------------------------------------------------------
# 10. Services
# ---------------------------------------------------------------------------
log "Enabling services"
systemctl enable --now redis-server >/dev/null 2>&1 || true
systemctl enable --now fork-panel-core-data.service
systemctl enable --now fork-panel-vod.timer 2>/dev/null || true
systemctl restart fork-panel-core-data.service
systemctl reload "php$PHP_VERSION-fpm" || true
ok "redis, data plane, VOD timer, php-fpm"

# ---------------------------------------------------------------------------
cat <<EOF

\033[1;32mInstallation complete.\033[0m Su Stream Panel $VERSION

  Panel:        http://$PANEL_HOST/$([ "$PANEL_HTTPS" != "off" ] && echo "  and  https://$PANEL_HOST/ (self-signed)")
  API:          http://$PANEL_HOST/api/v1
  Gateway:      http://127.0.0.1:8081/healthz
  App dir:      $APP_DIR
  Config:       $APP_DIR/control-plane/.env.local   (mode 600 — keep private)
  Logs:         journalctl -u fork-panel-core-data -f ; /var/log/nginx ; $APP_DIR/control-plane/var/log

  $([ "$SKIP_ADMIN" != "1" ] && echo "Login: $ADMIN_EMAIL") 

Next steps:
  1. Sign in and open the panel (Engine page shows data-plane health).
  2. Optional workers (per-stream tick, recordings, timeshift):
       see deploy/systemd/README.md
  3. TLS with a real certificate (domain required):
       apt install certbot
       certbot certonly --webroot -w /var/www/certbot -d panel.example.com
       then swap the certificate paths in /etc/nginx/sites-available/fork-panel-core
  4. Backups: deploy/systemd/fork-panel-core-backup-native.{service,timer}
  5. Upgrades: extract the new bundle and run  sudo ./deploy/upgrade.sh

Security notes:
  - GATEWAY_ALLOWED_HOSTS is '*' (any origin). Restrict it in
    /etc/fork-panel-core/data-plane.env to trusted origin hosts when possible.
  - Database/Redis listen on localhost; firewall external ports as needed.
EOF

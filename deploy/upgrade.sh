#!/usr/bin/env bash
#
# Su Stream Panel — in-place upgrade for the native VPS deployment.
#
# Installs a release bundle over an existing installation (the layout in
# docs/vps-deployment.md): /opt/fork-panel-core with control-plane/, web/,
# data-plane/gateway. Keeps the live secrets (control-plane/.env.local and
# /etc/fork-panel-core/data-plane.env), runs database migrations and restarts
# the services. A timestamped backup is taken before anything changes.
#
# Usage (as root, from the extracted bundle directory):
#   sudo ./deploy/upgrade.sh
#
# Overrides (environment):
#   APP_DIR=/opt/fork-panel-core
#   BACKUP_DIR=/var/backups/fork-panel-core
#   PHP_FPM=php8.3-fpm
#   DATA_SERVICE=fork-panel-core-data
#   SKIP_MIGRATIONS=1
#   SKIP_SERVICES=1
set -euo pipefail

BUNDLE_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
APP_DIR="${APP_DIR:-/opt/fork-panel-core}"
BACKUP_DIR="${BACKUP_DIR:-/var/backups/fork-panel-core}"
PHP_FPM="${PHP_FPM:-php8.3-fpm}"
DATA_SERVICE="${DATA_SERVICE:-fork-panel-core-data}"

log() { printf '\n\033[1;36m==>\033[0m %s\n' "$*"; }
die() { printf '\033[1;31mERROR:\033[0m %s\n' "$*" >&2; exit 1; }

[ "$(id -u)" -eq 0 ] || die "Run as root (sudo)."
if ! command -v rsync >/dev/null 2>&1; then
  echo "rsync not found, trying to install it..."
  apt-get update -qq && apt-get install -y -qq rsync || die "rsync is required: apt install rsync"
fi
[ -f "$BUNDLE_DIR/control-plane/bin/console" ] || die "This does not look like a Su Stream Panel bundle (control-plane/bin/console missing)."
[ -d "$APP_DIR/control-plane" ] || die "$APP_DIR/control-plane not found — this script upgrades an existing install; see docs/vps-deployment.md for a fresh install."

VERSION="$(cat "$BUNDLE_DIR/VERSION" 2>/dev/null || echo unknown)"
WITH_VENDOR=0
[ -d "$BUNDLE_DIR/control-plane/vendor" ] && WITH_VENDOR=1

log "Su Stream Panel $VERSION -> $APP_DIR (vendor in bundle: $WITH_VENDOR)"

# ---------------------------------------------------------------------------
# 1. Backup the current release
# ---------------------------------------------------------------------------
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
BACKUP="$BACKUP_DIR/pre-upgrade-$STAMP"
mkdir -p "$BACKUP"

log "Backing up current release to $BACKUP"
rsync -a --exclude 'var/cache/*' --exclude 'var/log/*' "$APP_DIR/control-plane/" "$BACKUP/control-plane/"
[ -d "$APP_DIR/web" ] && rsync -a "$APP_DIR/web/" "$BACKUP/web/"
[ -f "$APP_DIR/data-plane/gateway" ] && cp -a "$APP_DIR/data-plane/gateway" "$BACKUP/gateway.old"
echo "$VERSION" > "$BACKUP/PREVIOUS_VERSION"

# ---------------------------------------------------------------------------
# 2. Sync control-plane code (secrets and runtime state stay in place)
# ---------------------------------------------------------------------------
log "Updating control-plane code"
EXCLUDES=(--exclude '.env' --exclude '.env.local' --exclude 'var/' --exclude '.phpunit.cache/')
if [ "$WITH_VENDOR" -eq 0 ]; then
  EXCLUDES+=(--exclude 'vendor/')
fi
rsync -a --delete "${EXCLUDES[@]}" "$BUNDLE_DIR/control-plane/" "$APP_DIR/control-plane/"

# Keep a local-only dev .env out of the way if the target never had one;
# .env.local (APP_ENV=prod + secrets) is the file that matters.
if [ ! -f "$APP_DIR/control-plane/.env.local" ] && [ -z "${ALLOW_MISSING_ENV_LOCAL:-}" ]; then
  die "$APP_DIR/control-plane/.env.local not found after sync; restore it from $BACKUP or set ALLOW_MISSING_ENV_LOCAL=1."
fi

# ---------------------------------------------------------------------------
# 3. Dependencies (only when the bundle ships without vendor/)
# ---------------------------------------------------------------------------
if [ "$WITH_VENDOR" -eq 0 ]; then
  if [ -d "$APP_DIR/control-plane/vendor" ] && cmp -s "$APP_DIR/control-plane/composer.lock" "$BACKUP/control-plane/composer.lock"; then
    log "composer.lock unchanged and vendor present — reusing existing vendor/"
  else
    if command -v composer >/dev/null 2>&1; then
      log "Installing composer dependencies (--no-dev)"
      (cd "$APP_DIR/control-plane" && COMPOSER_ALLOW_SUPERUSER=1 composer install --no-interaction --no-dev --prefer-dist --optimize-autoloader)
    else
      die "Bundle has no vendor/ and composer is not installed on this host. Install the full bundle (with vendor) or install composer."
    fi
  fi
fi

# ---------------------------------------------------------------------------
# 4. Database migrations + cache
# ---------------------------------------------------------------------------
if [ "${SKIP_MIGRATIONS:-0}" != "1" ]; then
  log "Running database migrations"
  (cd "$APP_DIR/control-plane" && php bin/console doctrine:migrations:migrate --no-interaction --allow-no-migration)
else
  log "SKIP_MIGRATIONS=1 — skipping migrations"
fi

log "Clearing and warming the cache"
(cd "$APP_DIR/control-plane" && php bin/console cache:clear --no-warmup && php bin/console cache:warmup)

mkdir -p "$APP_DIR/control-plane/var/cache" "$APP_DIR/control-plane/var/log" \
         "$APP_DIR/control-plane/var/streams" "$APP_DIR/control-plane/var/content/streams" \
         "$APP_DIR/control-plane/var/content/vod"
chown -R www-data:www-data "$APP_DIR/control-plane/var"

# ---------------------------------------------------------------------------
# 5. Web assets
# ---------------------------------------------------------------------------
if [ -d "$BUNDLE_DIR/web-dist" ] || [ -d "$BUNDLE_DIR/web/dist" ]; then
  SRC_WEB="$BUNDLE_DIR/web-dist"
  [ -d "$SRC_WEB" ] || SRC_WEB="$BUNDLE_DIR/web/dist"
  log "Publishing web assets ($SRC_WEB -> $APP_DIR/web)"
  mkdir -p "$APP_DIR/web"
  rsync -a --delete "$SRC_WEB/" "$APP_DIR/web/"
fi

# ---------------------------------------------------------------------------
# 6. Data plane binary (present in full bundles)
# ---------------------------------------------------------------------------
if [ -f "$BUNDLE_DIR/data-plane/gateway" ]; then
  log "Installing data-plane gateway binary"
  mkdir -p "$APP_DIR/data-plane"
  install -m 0755 "$BUNDLE_DIR/data-plane/gateway" "$APP_DIR/data-plane/gateway.new"
  mv "$APP_DIR/data-plane/gateway.new" "$APP_DIR/data-plane/gateway"
  if systemctl list-unit-files | grep -q "^$DATA_SERVICE.service"; then
    log "Restarting $DATA_SERVICE"
    systemctl restart "$DATA_SERVICE"
  fi
fi

# ---------------------------------------------------------------------------
# 7. Restart the web stack
# ---------------------------------------------------------------------------
if [ "${SKIP_SERVICES:-0}" != "1" ]; then
  log "Restarting PHP FPM and nginx"
  systemctl restart "$PHP_FPM" 2>/dev/null || echo "WARN: could not restart $PHP_FPM" >&2
  systemctl reload nginx 2>/dev/null || systemctl restart nginx
fi

cat <<EOF

Upgrade complete: Su Stream Panel $VERSION is live.

Verification:
  - Panel:            https://<host>/  (login, then the Engine page)
  - Gateway totals:   curl http://127.0.0.1:8081/v1/stats
  - Health:           curl -fsS http://127.0.0.1:8081/healthz
  - Stream timers:    systemctl list-timers 'fork-panel-stream@*'

Rollback (if needed):
  systemctl stop $PHP_FPM
  rsync -a --delete $BACKUP/control-plane/ $APP_DIR/control-plane/
  rsync -a --delete $BACKUP/web/ $APP_DIR/web/
  [ -f $BACKUP/gateway.old ] && cp -a $BACKUP/gateway.old $APP_DIR/data-plane/gateway
  systemctl start $PHP_FPM && systemctl reload nginx
  systemctl restart $DATA_SERVICE

New optional settings in this release:
  - control-plane/.env.local: ENGINE_PROGRESS_URL=http://127.0.0.1
  - /etc/fork-panel-core/data-plane.env: GATEWAY_OFFLINE_FILE=/var/cache/fork-panel-core/offline.ts
EOF

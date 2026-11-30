#!/usr/bin/env bash
set -euo pipefail

# Native (non-Docker) VPS backup: PostgreSQL + application config.
# Run as root from a systemd timer or cron.

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST="${BACKUP_DIR:-/var/backups/fork-panel-core}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
WORK="$(mktemp -d)"
FINAL="${DEST}/fork-panel-core-${STAMP}.tar.gz"

umask 077
mkdir -p "${DEST}"
cleanup() { rm -rf "${WORK}"; }
trap cleanup EXIT

sudo -u postgres pg_dump -Fc fpcore > "${WORK}/postgres.dump"
cp "${ROOT_DIR}/control-plane/.env.local" "${WORK}/app.env.local"
tar -czf "${WORK}/config.tar.gz" \
  -C "${ROOT_DIR}" compose.yaml deploy docs scripts 2>/dev/null || true

cat > "${WORK}/manifest.txt" <<EOF
created_at=${STAMP}
host=$(hostname)
database=fpcore
EOF

tar -czf "${FINAL}" -C "${WORK}" .
sha256sum "${FINAL}" > "${FINAL}.sha256"
find "${DEST}" -type f -name 'fork-panel-core-*.tar.gz*' -mtime "+${KEEP_DAYS}" -delete
echo "backup=${FINAL}"

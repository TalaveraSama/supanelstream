#!/usr/bin/env bash
set -euo pipefail

# Back up PostgreSQL, configuration and secrets. Keep checksums and retention.
# Usage: ./scripts/backup.sh
# Environment:
#   BACKUP_DIR      default ./backups
#   BACKUP_KEEP_DAYS default 14
#   COMPOSE_FILE    default compose.yaml

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
BACKUP_DIR="${BACKUP_DIR:-${ROOT_DIR}/backups}"
KEEP_DAYS="${BACKUP_KEEP_DAYS:-14}"
COMPOSE_FILE="${COMPOSE_FILE:-${ROOT_DIR}/compose.yaml}"
STAMP="$(date -u +%Y%m%dT%H%M%SZ)"
WORK_DIR="${BACKUP_DIR}/.work-${STAMP}"

umask 077
mkdir -p "${BACKUP_DIR}" "${WORK_DIR}"

cleanup() { rm -rf "${WORK_DIR}"; }
trap cleanup EXIT

echo "[backup] dumping postgres"
docker compose -f "${COMPOSE_FILE}" exec -T postgres \
  pg_dump -U "${POSTGRES_USER:-panel}" -d "${POSTGRES_DB:-panel}" -Fc \
  > "${WORK_DIR}/postgres.dump"

echo "[backup] archiving configuration"
tar -czf "${WORK_DIR}/config.tar.gz" \
  -C "${ROOT_DIR}" \
  .env.example compose.yaml \
  control-plane/.env control-plane/composer.json control-plane/composer.lock \
  deploy 2>/dev/null || true

# Secrets are intentionally included so a restore can run end-to-end. Encrypt
# this archive at rest (age/GPG/KMS) before shipping it off-host.
tar -czf "${WORK_DIR}/secrets.tar.gz" \
  -C "${ROOT_DIR}" .env control-plane/.env 2>/dev/null || true

cat > "${WORK_DIR}/manifest.txt" <<EOF
created_at=${STAMP}
host=$(hostname)
compose_file=${COMPOSE_FILE}
EOF

FINAL="${BACKUP_DIR}/fork-panel-core-${STAMP}.tar.gz"
tar -czf "${FINAL}" -C "${WORK_DIR}" .
sha256sum "${FINAL}" > "${FINAL}.sha256"

echo "[backup] ${FINAL}"
find "${BACKUP_DIR}" -type f -name 'fork-panel-core-*.tar.gz' -mtime "+${KEEP_DAYS}" -delete
find "${BACKUP_DIR}" -type f -name 'fork-panel-core-*.tar.gz.sha256' -mtime "+${KEEP_DAYS}" -delete

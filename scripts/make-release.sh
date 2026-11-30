#!/usr/bin/env bash
#
# Builds installable release bundles for Su Stream Panel.
#
#   scripts/make-release.sh <version>        # e.g. 0.25.0-motor-xuione
#
# Produces in dist/release/:
#   fork-panel-core-<version>-source.tar.gz    source + built web assets + upgrade script
#   fork-panel-core-<version>-web-dist.tar.gz  only the built web assets
#   SHA256SUMS
#
# Full bundles (with vendor/ and the linux-amd64 gateway binary) are built by
# CI on tag push; see .github/workflows/release.yml.
set -euo pipefail

VERSION="${1:-}"
if [ -z "$VERSION" ]; then
  VERSION="$(git describe --tags --always 2>/dev/null || echo dev)"
fi

case "$VERSION" in
  v*) VERSION="${VERSION#v}" ;;
esac

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
OUT="$REPO_ROOT/dist/release"
STAGE="$OUT/fork-panel-core-$VERSION"
NAME="fork-panel-core-$VERSION"

# copytree SRC DST [EXCLUDE...]: copies SRC into DST with GNU tar, so it works
# on hosts without rsync (CI runners and minimal sandboxes).
copytree() {
  local src="$1" dst="$2"
  shift 2
  mkdir -p "$dst"
  tar -C "$src" "$@" -cf - . | tar -C "$dst" -xf -
}

rm -rf "$STAGE"
mkdir -p "$STAGE"

echo "==> Staging $NAME"

# Control plane source (secrets, vendor and runtime state excluded).
copytree "$REPO_ROOT/control-plane" "$STAGE/control-plane" \
  --exclude='./vendor' --exclude='./var' --exclude='./.env' \
  --exclude='./.env.local' --exclude='./.phpunit.cache'

# Built web assets (build them if they are missing or stale).
if [ ! -d "$REPO_ROOT/web/dist" ]; then
  echo "==> Building web assets"
  (cd "$REPO_ROOT/web" && npm ci --no-audit --no-fund && npm run build)
fi
copytree "$REPO_ROOT/web/dist" "$STAGE/web-dist"

# Data plane sources (the full bundle from CI adds data-plane/gateway).
copytree "$REPO_ROOT/data-plane" "$STAGE/data-plane" \
  --exclude='./bin' --exclude='./coverage.out'

copytree "$REPO_ROOT/deploy" "$STAGE/deploy"
copytree "$REPO_ROOT/scripts" "$STAGE/scripts"
chmod +x "$STAGE/scripts/"*.sh "$STAGE/deploy/upgrade.sh" 2>/dev/null || true

cp "$REPO_ROOT/README.md" "$REPO_ROOT/LICENSE" "$REPO_ROOT/compose.yaml" \
   "$REPO_ROOT/.env.example" "$REPO_ROOT/api/openapi.yaml" "$STAGE/" 2>/dev/null || true
cp "$REPO_ROOT/docs/upgrade.md" "$STAGE/UPGRADE.md"
echo "$VERSION" > "$STAGE/VERSION"

echo "==> Packing"
mkdir -p "$OUT"
tar -czf "$OUT/$NAME-source.tar.gz" -C "$OUT" "fork-panel-core-$VERSION"
tar -czf "$OUT/$NAME-web-dist.tar.gz" -C "$STAGE" web-dist

cd "$OUT"
rm -f SHA256SUMS
sha256sum "$NAME-source.tar.gz" "$NAME-web-dist.tar.gz" > SHA256SUMS

echo "==> Done:"
ls -la "$OUT" | grep -v '^total'

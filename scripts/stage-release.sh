#!/usr/bin/env bash
#
# Stages the installable release bundles. Called by .github/workflows/release.yml
# (and usable manually after building web/dist, vendor and the gateway binary).
#
#   scripts/stage-release.sh <version>        # e.g. 0.25.0-motor-xuione
#
# Produces in dist/out/:
#   fork-panel-core-<v>-linux-amd64.tar.gz    full bundle (vendor + gateway + web)
#   fork-panel-core-<v>-source.tar.gz         source + web + scripts (no vendor/binary)
#   fork-panel-core-<v>-web-dist.tar.gz       built web assets only
#   data-plane-gateway-linux-amd64            raw gateway binary
#   SHA256SUMS
#
# Uses GNU tar instead of rsync so it works on any CI runner.
# On failure the exact command is reported to $GITHUB_STEP_SUMMARY when set.
set -euo pipefail

VERSION="${1:-}"
if [ -z "$VERSION" ]; then
  echo "usage: scripts/stage-release.sh <version>" >&2
  exit 2
fi

report() {
  if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
    printf '### Stage-release failed\n\n- line: %s\n- command: `%s`\n' "${1}" "${2}" >> "$GITHUB_STEP_SUMMARY"
  fi
}

trap 'report "$LINENO" "$BASH_COMMAND"' ERR

REPO_ROOT="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_ROOT"

# copytree SRC DST [--exclude PATTERN...]: copies SRC into DST with GNU tar.
copytree() {
  local src="$1" dst="$2"
  shift 2
  mkdir -p "$dst"
  tar -C "$src" "$@" -cf - . | tar -C "$dst" -xf -
}

BASE="dist/release/fork-panel-core-$VERSION"
SRC="$BASE-source"
FULL="$BASE-linux-amd64"
mkdir -p dist/release dist/out

# ---- source staging -------------------------------------------------------
copytree control-plane "$SRC/control-plane" \
  --exclude='./vendor' --exclude='./var' --exclude='./.env' \
  --exclude='./.env.local' --exclude='./.phpunit.cache'
copytree web/dist "$SRC/web-dist" --exclude='*.map'
copytree data-plane "$SRC/data-plane" --exclude='./bin' --exclude='./gateway'
copytree deploy "$SRC/deploy"
copytree scripts "$SRC/scripts"
cp README.md LICENSE compose.yaml .env.example api/openapi.yaml "$SRC/"
cp docs/upgrade.md "$SRC/UPGRADE.md"
echo "$VERSION" > "$SRC/VERSION"

# Bundled scripts must be runnable as documented (sudo ./deploy/upgrade.sh).
find "$SRC/deploy" "$SRC/scripts" -name '*.sh' -exec chmod 0755 {} +

# ---- full bundle ----------------------------------------------------------
cp -a "$SRC" "$FULL"
copytree control-plane/vendor "$FULL/control-plane/vendor"
install -m 0755 data-plane/gateway "$FULL/data-plane/gateway"

# ---- pack -----------------------------------------------------------------
tar -czf "dist/out/fork-panel-core-$VERSION-linux-amd64.tar.gz" \
  -C dist/release "fork-panel-core-$VERSION-linux-amd64"
tar -czf "dist/out/fork-panel-core-$VERSION-source.tar.gz" \
  -C dist/release "fork-panel-core-$VERSION-source"
tar -czf "dist/out/fork-panel-core-$VERSION-web-dist.tar.gz" \
  -C "$SRC" web-dist
cp data-plane/gateway "dist/out/data-plane-gateway-linux-amd64"

(
  cd dist/out
  sha256sum "fork-panel-core-$VERSION-linux-amd64.tar.gz" \
            "fork-panel-core-$VERSION-source.tar.gz" \
            "fork-panel-core-$VERSION-web-dist.tar.gz" \
            data-plane-gateway-linux-amd64 > SHA256SUMS
)

echo "staged: dist/out/fork-panel-core-$VERSION-*"

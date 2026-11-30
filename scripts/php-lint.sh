#!/bin/sh
set -eu

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping PHP lint (use Docker CI for full checks)" >&2
  exit 0
fi

find control-plane -type f -name '*.php' -not -path '*/vendor/*' -print0 |
  xargs -0 -n1 php -l

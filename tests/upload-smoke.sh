#!/usr/bin/env bash
# Functional smoke test for the post upload endpoint.
# Skips gracefully when PHP is not installed, like the other lint scripts.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping upload smoke test"
  exit 0
fi

php "$here/upload-smoke.php"

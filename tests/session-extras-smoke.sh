#!/usr/bin/env bash
# Smoke test for checkSession's combined session lists.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping session extras test"
  exit 0
fi

php "$here/session-extras-smoke.php"

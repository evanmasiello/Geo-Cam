#!/usr/bin/env bash
# Functional tests for password storage and upgrade.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping password tests"
  exit 0
fi

php "$here/password-smoke.php"

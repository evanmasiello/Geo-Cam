#!/usr/bin/env bash
# Golden equivalence test: JSON and SQLite backends must agree.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping golden test"
  exit 0
fi

php "$here/golden-smoke.php"

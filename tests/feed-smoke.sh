#!/usr/bin/env bash
# Functional smoke test for the feed read endpoints.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping feed smoke test"
  exit 0
fi

php "$here/feed-smoke.php"

#!/usr/bin/env bash
# Unit test for expired-session pruning.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping session prune test"
  exit 0
fi

php "$here/session-prune.php"

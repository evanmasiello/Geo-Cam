#!/usr/bin/env bash
# Every endpoint loads and runs without a fatal, on the configured backend.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"

if ! command -v php >/dev/null 2>&1; then
  echo "php not found; skipping endpoint sweep"
  exit 0
fi

php "$here/endpoint-sweep.php"

#!/usr/bin/env bash
# Run all basic lint / compilation checks.
set -uo pipefail

here="$(cd "$(dirname "$0")" && pwd)"
rc=0
for script in lint-php.sh lint-js.sh upload-smoke.sh feed-smoke.sh session-prune.sh session-extras-smoke.sh password-smoke.sh golden-smoke.sh endpoint-sweep.sh; do
  if ! bash "$here/$script"; then
    rc=1
  fi
done
exit $rc

#!/usr/bin/env bash
set -euo pipefail
root="$(cd "$(dirname "$0")/.." && pwd)"
[[ $# == 1 ]] || { printf 'Usage: %s APPROVED_FULL_COMMIT\n' "$0" >&2; exit 2; }
exec "$root/scripts/build-phar-clean.sh" --release "$1"

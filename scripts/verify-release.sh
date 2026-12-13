#!/usr/bin/env bash

# Verify a WebGrapple Sentinel artifact set.
#
# Candidate integrity:
#   ./scripts/verify-release.sh --candidate <asset-directory>
#
# Publication eligibility (requires the matching private build record):
#   ./scripts/verify-release.sh --release <asset-directory> <record-directory> <approved-full-commit>
#
# There is intentionally no implicit directory. Stale ignored artifacts cannot
# be verified by accident.

set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
mode="${1:-}"

fail() {
    printf 'ERROR: %s\n' "$1" >&2
    exit 1
}

case "$mode" in
    --candidate)
        [[ $# -eq 2 ]] || fail 'Usage: verify-release.sh --candidate <asset-directory>'
        asset_dir="$2"
        ;;
    --release)
        [[ $# -eq 4 ]] || fail \
            'Usage: verify-release.sh --release <asset-directory> <record-directory> <approved-full-commit>'
        asset_dir="$2"
        record_dir="$3"
        approved_commit="$4"
        [[ "$approved_commit" =~ ^[a-f0-9]{40}$ ]] || fail 'Approved commit must be a full 40-character SHA.'
        [[ "$record_dir" = /* ]] || [[ "$record_dir" =~ ^[A-Za-z]:[\\/] ]] || fail 'Record directory must be an absolute path.'
        ;;
    *)
        fail 'Expected --candidate <asset-directory> or --release <asset-directory> <record-directory> <commit>.'
        ;;
esac

[[ "$asset_dir" = /* ]] || [[ "$asset_dir" =~ ^[A-Za-z]:[\\/] ]] || fail 'Asset directory must be an absolute path.'
[[ -d "$asset_dir" ]] || fail 'Asset directory does not exist.'
[[ ! -L "$asset_dir" ]] || fail 'Asset directory must not be a symbolic link.'

php -d error_reporting=24575 "$ROOT_DIR/scripts/release-manifest.php" verify "$asset_dir"
php -d phar.require_hash=1 "$ROOT_DIR/scripts/verify-phar.php" "$asset_dir/sentinel.phar"

if [[ "$mode" == '--release' ]]; then
    [[ -d "$record_dir" ]] || fail 'Record directory does not exist.'
    [[ ! -L "$record_dir" ]] || fail 'Record directory must not be a symbolic link.'
    fresh_dir="$(mktemp -d "${TMPDIR:-/tmp}/sentinel-fresh-audit.XXXXXXXX")"
    trap 'rm -rf "$fresh_dir"' EXIT
    php -d error_reporting=24575 \
        "$ROOT_DIR/scripts/verify-nested-dependencies.php" \
        "$asset_dir/sentinel.phar" "$fresh_dir/nested-audit.json"
    set +e
    php -d error_reporting=24575 \
        "$ROOT_DIR/scripts/verify-build-record.php" \
        "$asset_dir" "$record_dir" "$approved_commit" "$fresh_dir/nested-audit.json"
    status=$?
    set -e
    rm -rf "$fresh_dir"
    trap - EXIT
    exit "$status"
fi

printf 'Candidate integrity verification passed. Publication eligibility was not evaluated.\n'

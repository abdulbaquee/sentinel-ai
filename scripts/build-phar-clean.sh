#!/usr/bin/env bash
set -euo pipefail
umask 077

root="$(cd "$(dirname "$0")/.." && pwd)"
cd "$root"

fail() {
    printf 'ERROR: %s\n' "$1" >&2
    exit 1
}

verify_audit() {
    local label="$1"
    shift
    local output
    output="$("$@")" || fail "Dependency audit failed or advisory data unavailable (${label})."
    php -r '
        $raw = stream_get_contents(STDIN);
        $data = json_decode($raw, true);
        if (!is_array($data) || !array_key_exists("advisories", $data) || !array_key_exists("abandoned", $data)) {
            fwrite(STDERR, "Incomplete dependency audit output.\n");
            exit(1);
        }
        if ($data["advisories"] !== [] || $data["abandoned"] !== []) {
            fwrite(STDERR, "Security advisories or abandoned packages detected.\n");
            exit(1);
        }
    ' <<< "$output" || fail "Dependency audit verification failed (${label})."
}

mode="${1:---candidate}"
publishable=false
revision="$(git rev-parse --verify HEAD)"
status="$(git status --porcelain=v1 --untracked-files=all)"
case "$mode" in
    --candidate)
        [[ $# -le 1 ]] || fail "Usage: $0 --candidate"
        ;;
    --release)
        [[ $# -eq 2 ]] || fail "Usage: $0 --release APPROVED_FULL_COMMIT"
        [[ "$2" =~ ^[a-f0-9]{40}$ && "$2" == "$revision" ]] || fail 'Approved commit must be the full HEAD SHA.'
        [[ -z "$status" ]] || fail 'Release requires a clean source tree.'
        [[ "${SENTINEL_SKIP_TESTS:-0}" != 1 ]] || fail 'A release requires tests.'
        ;;
    *) fail 'Expected --candidate or --release APPROVED_FULL_COMMIT.' ;;
esac

command -v php >/dev/null || fail 'PHP CLI is required.'
command -v composer >/dev/null || fail 'Composer is required.'
php -r 'exit(PHP_VERSION_ID >= 80200 && PHP_VERSION_ID < 80400 ? 0 : 1);' \
    || fail 'Packaging requires actual PHP CLI 8.2.x or 8.3.x.'

build="$(mktemp -d "${TMPDIR:-/tmp}/sentinel-build.XXXXXXXX")"
printf 'Private build directory: %s\n' "$build"
source="$build/source"
runtime="$build/runtime"
assets="$build/staged-assets"
record="$build/private"
mkdir "$source" "$runtime" "$assets" "$record"

if [[ "$mode" == --release ]]; then
    git archive "$revision" | tar -xf - -C "$source"
else
    git ls-files --cached --others --exclude-standard -z \
        | rsync -a --from0 --files-from=- ./ "$source/"
fi

cd "$source"
composer validate --strict --no-check-publish
composer check-platform-reqs --lock
composer validate --working-dir=tools/box --strict --no-check-publish
composer check-platform-reqs --working-dir=tools/box --lock
composer install --working-dir=tools/box --no-interaction --prefer-dist --no-progress
composer install --no-interaction --prefer-dist --no-progress
if [[ "${SENTINEL_SKIP_TESTS:-0}" == 1 ]]; then
    printf '%s\n' 'Tests skipped. This candidate is non-publishable.'
else
    php vendor/bin/phpunit --configuration=config/phpunit.xml --fail-on-skipped | tee "$record/tests.log"
fi

verify_audit "application production" composer audit --locked --no-dev --format=json --no-interaction
verify_audit "application full" composer audit --locked --format=json --no-interaction
verify_audit "box toolchain" composer audit --working-dir=tools/box --locked --format=json --no-interaction

if [[ "$mode" == --release ]]; then
    php vendor/bin/phpstan analyse --configuration=config/phpstan.neon --no-progress --memory-limit=256M src
    php vendor/bin/phpcs --standard=PSR12 src
fi

cp -R bin src config "$runtime/"
cp box.json composer.json composer.lock LICENSE "$runtime/"
composer install --working-dir="$runtime" --no-dev --no-interaction --prefer-dist --no-progress \
    --classmap-authoritative
composer check-platform-reqs --working-dir="$runtime" --no-dev
php -d phar.readonly=0 tools/box/vendor/bin/box compile --config=box.json --working-dir="$runtime" --no-parallel

version="$(php -r 'require "src/Version.php"; echo Sentinel\Version::VERSION;')"
cp "$runtime/sentinel.phar" "$assets/sentinel.phar"
cp LICENSE "$assets/LICENSE"
cp "docs/releases/release-notes-v$version.md" "$assets/RELEASE-NOTES.md"
php scripts/release-manifest.php generate "$assets"
scripts/verify-release.sh --candidate "$assets"
php scripts/verify-nested-dependencies.php "$assets/sentinel.phar" "$record/nested-audit.json"
php scripts/verify-runtime-inventory.php "$assets/sentinel.phar" composer.lock
packaged_version="$(php "$assets/sentinel.phar" --version)"
[[ "$packaged_version" == *"$version"* ]] || fail 'Package version smoke test failed.'
php "$assets/sentinel.phar" --help >/dev/null

if [[ "$mode" == --release ]]; then
    [[ "$(git -C "$root" rev-parse --verify HEAD)" == "$revision" ]] || fail 'Source HEAD changed during build.'
    final_status="$(git -C "$root" status --porcelain=v1 --untracked-files=all)"
    [[ -z "$final_status" ]] || fail 'Source tree changed during build.'
    [[ -s "$record/tests.log" ]] || fail 'Missing successful test evidence.'
    publishable=true
fi

source_dirty=false
if [[ -n "$status" ]]; then
    source_dirty=true
fi

php scripts/write-build-record.php \
    "$assets" "$record" "$revision" "$publishable" "$version" "$source_dirty" "$record/nested-audit.json"
if [[ "$publishable" == true ]]; then
    php scripts/write-build-record.php \
        "$assets" "$record" "$revision" verify "$version" "$source_dirty" "$record/nested-audit.json"
    mv "$assets" "$build/publishable"
    printf 'Verified assets: %s/publishable\n' "$build"
else
    mv "$assets" "$build/non-publishable"
    printf 'Non-publishable candidate: %s/non-publishable\n' "$build"
fi

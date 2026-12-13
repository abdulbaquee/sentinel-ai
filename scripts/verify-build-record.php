<?php

declare(strict_types=1);

require_once __DIR__ . '/NestedDependencyAuditor.php';

use Sentinel\Release\NestedDependencyAuditor;

/**
 * Verify publication eligibility from a private build record.
 *
 * Usage: php scripts/verify-build-record.php <asset-dir> <record-dir> <approved-commit> <fresh-nested-evidence>
 */

function fail(string $message): never
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

function runGit(string $root, array $arguments): string
{
    $command = array_merge(['git', '-C', $root], $arguments);
    $process = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
    if (!is_resource($process)) {
        fail('Unable to execute git.');
    }
    $stdout = stream_get_contents($pipes[1]);
    $stderr = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $exit = proc_close($process);
    if ($exit !== 0) {
        fail('git command failed: ' . trim((string) $stderr));
    }
    return trim((string) $stdout);
}

try {
    $root = dirname(__DIR__);
    $assets = $argv[1] ?? '';
    $recordDir = $argv[2] ?? '';
    $approved = $argv[3] ?? '';
    $freshNestedPath = $argv[4] ?? '';
    if (
        $assets === ''
        || $recordDir === ''
        || preg_match('/^[a-f0-9]{40}$/', $approved) !== 1
        || $freshNestedPath === ''
    ) {
        fail('Usage: verify-build-record.php <asset-dir> <record-dir> <approved-commit> <fresh-nested-evidence>');
    }
    if (is_link($assets) || !is_dir($assets) || is_link($recordDir) || !is_dir($recordDir)) {
        fail('Asset and record directories must be regular directories.');
    }

    $recordPath = $recordDir . '/build-record.json';
    $testsPath = $recordDir . '/tests.log';
    $nestedPath = $recordDir . '/nested-audit.json';
    foreach ([$recordPath, $testsPath, $nestedPath, $freshNestedPath] as $path) {
        if (is_link($path) || !is_file($path) || filesize($path) === 0) {
            fail('Required private build evidence is missing: ' . basename($path));
        }
    }

    $record = json_decode((string) file_get_contents($recordPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($record)) {
        fail('Build record is invalid.');
    }
    if (($record['publishable'] ?? null) !== true || ($record['source_dirty'] ?? null) !== false) {
        fail('Build record is not publication-eligible.');
    }
    if (($record['git_revision'] ?? null) !== $approved) {
        fail('Build record does not match the approved source revision.');
    }
    if (($record['nested_audit_schema'] ?? null) !== NestedDependencyAuditor::SCHEMA) {
        fail('Build record does not reference the current nested audit schema.');
    }
    $builtAt = $record['built_at_utc'] ?? null;
    if (!is_string($builtAt)) {
        fail('Build record timestamp is missing.');
    }
    try {
        NestedDependencyAuditor::validateUtcTimestamp($builtAt, true);
    } catch (Throwable $error) {
        fail('Build record timestamp failed validation: ' . $error->getMessage());
    }
    if (runGit($root, ['rev-parse', 'HEAD']) !== $approved) {
        fail('Approved revision is not the current source HEAD.');
    }
    if (runGit($root, ['status', '--porcelain=v1', '--untracked-files=all']) !== '') {
        fail('Source tree is not clean at publication verification time.');
    }

    $artifacts = $record['artifacts'] ?? null;
    if (!is_array($artifacts) || array_keys($artifacts) !== ['LICENSE', 'RELEASE-NOTES.md', 'SHA256SUMS', 'sentinel.phar']) {
        fail('Build record artifact inventory is invalid.');
    }
    foreach ($artifacts as $name => $expected) {
        $path = $assets . '/' . $name;
        if (is_link($path) || !is_file($path) || !is_string($expected)) {
            fail('Artifact is unavailable: ' . $name);
        }
        if (!hash_equals($expected, (string) hash_file('sha256', $path))) {
            fail('Artifact digest does not match the build record: ' . $name);
        }
    }

    $manifest = (string) file_get_contents($assets . '/SHA256SUMS');
    foreach (explode("\n", trim($manifest)) as $line) {
        if (preg_match('/^([a-f0-9]{64})  ([^\s]+)$/', $line, $matches) !== 1) {
            fail('Malformed manifest while checking publication record.');
        }
        if (($artifacts[$matches[2]] ?? null) !== $matches[1]) {
            fail('Manifest digest differs from the build record: ' . $matches[2]);
        }
    }

    if (($record['composer_lock_sha256'] ?? null) !== hash_file('sha256', $root . '/composer.lock')) {
        fail('Application dependency lock differs from the build record.');
    }
    if (($record['build_tool_lock_sha256'] ?? null) !== hash_file('sha256', $root . '/tools/box/composer.lock')) {
        fail('Build tool lock differs from the build record.');
    }
    if (($record['tests_sha256'] ?? null) !== hash_file('sha256', $testsPath)) {
        fail('Test evidence differs from the build record.');
    }
    if (($record['nested_audit_sha256'] ?? null) !== hash_file('sha256', $nestedPath)) {
        fail('Nested audit evidence differs from the build record.');
    }

    $nested = json_decode((string) file_get_contents($nestedPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($nested)) {
        fail('Nested audit evidence is invalid.');
    }
    NestedDependencyAuditor::validateEvidence($nested, $artifacts['sentinel.phar'], true);
    if (($nested['unresolved_advisories'] ?? null) !== []) {
        fail('Recorded nested dependency audit did not pass.');
    }
    if (($record['nested_package_count'] ?? 0) !== ($nested['package_count'] ?? 0)) {
        fail('Nested package count differs from the recorded audit evidence.');
    }

    $freshNested = json_decode((string) file_get_contents($freshNestedPath), true, 512, JSON_THROW_ON_ERROR);
    if (!is_array($freshNested)) {
        fail('Fresh nested audit evidence is invalid.');
    }
    NestedDependencyAuditor::validateEvidence($freshNested, $artifacts['sentinel.phar'], true);
    if (($freshNested['unresolved_advisories'] ?? null) !== []) {
        fail('Fresh nested dependency audit did not pass.');
    }
    if (($freshNested['nested_artifact_sha256'] ?? null) !== ($nested['nested_artifact_sha256'] ?? null)) {
        fail('Fresh nested audit inspected a different archive than the recorded evidence.');
    }
    if (($freshNested['package_count'] ?? 0) !== ($nested['package_count'] ?? 0)) {
        fail('Fresh nested audit package count differs from the recorded evidence.');
    }

    $sourceVersion = (function (): string {
        $contents = (string) file_get_contents(dirname(__DIR__) . '/src/Version.php');
        if (preg_match("/const VERSION = '([^']+)';/", $contents, $matches) !== 1) {
            fail('Unable to read source version.');
        }
        return $matches[1];
    })();
    if (($record['version'] ?? null) !== $sourceVersion) {
        fail('Build version differs from the current source version.');
    }

    fwrite(STDOUT, "Publication eligibility verification passed.\n");
} catch (Throwable $error) {
    fail('Publication verification failed: ' . $error->getMessage());
}

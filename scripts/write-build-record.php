<?php

declare(strict_types=1);

require_once __DIR__ . '/NestedDependencyAuditor.php';

use Sentinel\Release\NestedDependencyAuditor;

[$script, $assets, $directory, $commit, $mode, $version, $sourceDirty, $nestedEvidence] = $argv;
$timestamp = $argv[8] ?? gmdate(NestedDependencyAuditor::UTC_FORMAT);
NestedDependencyAuditor::validateUtcTimestamp($timestamp, true);
$public = ['LICENSE', 'RELEASE-NOTES.md', 'SHA256SUMS', 'sentinel.phar'];
if (scandir($assets) !== array_merge(['.', '..'], $public)) {
    throw new RuntimeException('Unexpected artifact inventory.');
}
$digests = [];
foreach ($public as $asset) {
    $file = $assets . '/' . $asset;
    $hash = !is_link($file) && is_file($file) ? hash_file('sha256', $file) : false;
    if ($hash === false) {
        throw new RuntimeException("Asset unavailable for recording: {$asset}");
    }
    $digests[$asset] = $hash;
}
$tests = $directory . '/tests.log';
$testDigest = is_file($tests) && filesize($tests) > 0 ? hash_file('sha256', $tests) : false;
$nestedDigest = !is_link($nestedEvidence) && is_file($nestedEvidence)
    ? hash_file('sha256', $nestedEvidence)
    : false;
if ($nestedDigest === false) {
    throw new RuntimeException('Nested dependency audit evidence is missing.');
}
$nested = json_decode((string) file_get_contents($nestedEvidence), true, 512, JSON_THROW_ON_ERROR);
if (!is_array($nested)) {
    throw new RuntimeException('Nested dependency audit evidence is invalid.');
}
NestedDependencyAuditor::validateEvidence($nested, $digests['sentinel.phar'], true);
if (($nested['unresolved_advisories'] ?? null) !== []) {
    throw new RuntimeException('Nested dependency audit did not pass.');
}
$recordPath = $directory . '/build-record.json';
$record = [
    'version' => $version,
    'git_revision' => $commit,
    'source_dirty' => $sourceDirty === 'true',
    'publishable' => $mode !== 'false',
    'built_at_utc' => $timestamp,
    'composer_lock_sha256' => hash_file('sha256', 'composer.lock'),
    'build_tool_lock_sha256' => hash_file('sha256', 'tools/box/composer.lock'),
    'php_version' => PHP_VERSION,
    'php_platform' => PHP_OS_FAMILY . ' ' . php_uname('m'),
    'tests_sha256' => $testDigest,
    'nested_audit_sha256' => $nestedDigest,
    'nested_audit_schema' => $nested['schema'],
    'nested_package_count' => (int) $nested['package_count'],
    'artifacts' => $digests,
];
if ($mode === 'verify') {
    if (
        $testDigest === false
        || !is_file($recordPath)
        || is_link($recordPath)
    ) {
        throw new RuntimeException('Release record or test evidence failed verification.');
    }
    $stored = json_decode(
        (string) file_get_contents($recordPath),
        true,
        512,
        JSON_THROW_ON_ERROR
    );
    if (!is_array($stored)) {
        throw new RuntimeException('Stored release record is invalid.');
    }
    if (($stored['git_revision'] ?? null) !== $commit) {
        throw new RuntimeException('Stored release record revision differs from the current source revision.');
    }
    $storedTimestamp = $stored['built_at_utc'] ?? null;
    if (!is_string($storedTimestamp)) {
        throw new RuntimeException('Stored release record timestamp is missing.');
    }
    NestedDependencyAuditor::validateUtcTimestamp($storedTimestamp, true);
    $expected = $record;
    $expected['built_at_utc'] = $storedTimestamp;
    if ($stored !== $expected) {
        throw new RuntimeException('Stored release record differs from current verified evidence.');
    }
    return;
}
$json = json_encode($record, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n";
if (file_put_contents($recordPath, $json) !== strlen($json)) {
    throw new RuntimeException('Unable to write private build record.');
}

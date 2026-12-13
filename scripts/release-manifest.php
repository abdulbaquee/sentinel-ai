<?php

declare(strict_types=1);

/**
 * Generate or verify the public release SHA-256 manifest.
 *
 * Usage:
 *   php scripts/release-manifest.php generate <directory>
 *   php scripts/release-manifest.php verify <directory>
 *
 * The expected asset list below is intentionally explicit. A manifest that
 * contains extra, duplicate, missing or unsafe entries is rejected.
 */

const MANIFEST_NAME = 'SHA256SUMS';
const EXPECTED_ASSETS = [
    'sentinel.phar',
    'RELEASE-NOTES.md',
    'LICENSE',
];
const MIN_EXECUTABLE_BYTES = 1000000;

function fail(string $message): never
{
    fwrite(STDERR, "ERROR: {$message}\n");
    exit(1);
}

function safeAssetName(string $name): bool
{
    if ($name === '' || $name === '.' || $name === '..' || $name === MANIFEST_NAME) {
        return false;
    }

    if ($name !== basename($name) || str_contains($name, '/') || str_contains($name, '\\')) {
        return false;
    }

    return preg_match('/^[A-Za-z0-9][A-Za-z0-9._-]*$/', $name) === 1;
}

function requireAsset(string $directory, string $name, bool $verifySize = true, bool $allowManifest = false): string
{
    if ((!$allowManifest && !safeAssetName($name)) || ($allowManifest && $name !== MANIFEST_NAME)) {
        fail("Unsafe or reserved asset name: {$name}");
    }

    $path = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . $name;

    if (is_link($path)) {
        fail("Asset must not be a symlink: {$name}");
    }

    if (!is_file($path)) {
        fail("Missing asset: {$name}");
    }

    $size = filesize($path);
    if ($size === false || $size <= 0) {
        fail("Asset is empty: {$name}");
    }

    if ($verifySize && str_ends_with($name, '.phar') && $size < MIN_EXECUTABLE_BYTES) {
        fail("Executable asset is too small or truncated: {$name} ({$size} bytes)");
    }

    return $path;
}

function generate(string $directory): void
{
    if (!is_dir($directory)) {
        fail("Asset directory does not exist: {$directory}");
    }

    $assets = EXPECTED_ASSETS;
    sort($assets, SORT_STRING);
    $lines = [];

    foreach ($assets as $asset) {
        $path = requireAsset($directory, $asset);
        $hash = hash_file('sha256', $path);
        if ($hash === false) {
            fail("Unable to hash asset: {$asset}");
        }
        $lines[] = $hash . '  ' . $asset;
    }

    $manifestPath = rtrim($directory, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . MANIFEST_NAME;
    if (file_put_contents($manifestPath, implode("\n", $lines) . "\n") === false) {
        fail("Unable to write manifest: {$manifestPath}");
    }

    fwrite(STDOUT, "Generated {$manifestPath}\n");
}

function verify(string $directory): void
{
    if (!is_dir($directory)) {
        fail("Asset directory does not exist: {$directory}");
    }

    $manifestPath = requireAsset($directory, MANIFEST_NAME, false, true);
    $contents = file_get_contents($manifestPath);
    if ($contents === false || trim($contents) === '') {
        fail('Manifest is empty.');
    }

    $lines = explode("\n", rtrim($contents, "\r\n"));
    $entries = [];
    $expected = EXPECTED_ASSETS;
    sort($expected, SORT_STRING);

    foreach ($lines as $index => $line) {
        $lineNumber = $index + 1;

        if ($line === '') {
            fail("Blank manifest line at line {$lineNumber}.");
        }

        if (preg_match('/^([a-f0-9]{64})  ([^\s]+)$/', $line, $matches) !== 1) {
            fail("Malformed manifest entry at line {$lineNumber}.");
        }

        $hash = $matches[1];
        $name = $matches[2];

        if (!safeAssetName($name)) {
            fail("Unsafe manifest entry at line {$lineNumber}: {$name}");
        }

        if (isset($entries[$name])) {
            fail("Duplicate manifest entry: {$name}");
        }

        $entries[$name] = $hash;
    }

    $names = array_keys($entries);
    sort($names, SORT_STRING);

    foreach ($expected as $asset) {
        if (!isset($entries[$asset])) {
            fail("Manifest is missing expected asset: {$asset}");
        }
    }

    foreach ($names as $name) {
        if (!in_array($name, EXPECTED_ASSETS, true)) {
            fail("Unexpected manifest entry: {$name}");
        }
    }

    if ($names !== $expected) {
        fail('Manifest entries do not match the expected asset list.');
    }

    $artifactEntries = array_values(array_diff(scandir($directory) ?: [], ['.', '..', MANIFEST_NAME]));
    sort($artifactEntries, SORT_STRING);
    $unexpectedFiles = array_values(array_diff($artifactEntries, $expected));
    if ($unexpectedFiles !== []) {
        fail('Unexpected file in asset directory: ' . implode(', ', $unexpectedFiles));
    }

    foreach ($expected as $asset) {
        $path = requireAsset($directory, $asset);
        $actual = hash_file('sha256', $path);
        if ($actual === false || !hash_equals($entries[$asset], $actual)) {
            fail("Checksum mismatch: {$asset}");
        }
    }

    fwrite(STDOUT, "Manifest verification passed for " . count($expected) . " assets.\n");
}

$command = $argv[1] ?? '';
$directory = $argv[2] ?? '';

if (!in_array($command, ['generate', 'verify'], true) || $directory === '') {
    fwrite(STDERR, "Usage: php scripts/release-manifest.php generate|verify <directory>\n");
    exit(2);
}

if ($command === 'generate') {
    generate($directory);
} else {
    verify($directory);
}

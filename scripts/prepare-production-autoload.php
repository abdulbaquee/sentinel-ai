<?php

declare(strict_types=1);

/**
 * Mark build-only Composer packages as development packages in the installed
 * metadata so `composer dump-autoload --no-dev` produces a runtime autoloader.
 *
 * This does not change composer.json, composer.lock or installed versions. It
 * only corrects the generated installed.json metadata for isolated builds,
 * where tools (Box) must remain installed to perform the build.
 */

$workingDirectory = $argv[1] ?? '.';
$root = json_decode((string) file_get_contents($workingDirectory . '/composer.json'), true);
$lock = json_decode((string) file_get_contents($workingDirectory . '/composer.lock'), true);
$installedPath = $workingDirectory . '/vendor/composer/installed.json';
$installed = json_decode((string) file_get_contents($installedPath), true);

if (!is_array($root) || !is_array($lock) || !is_array($installed)) {
    fwrite(STDERR, "Unable to read Composer metadata.\n");
    exit(1);
}

$packages = [];
foreach (array_merge($lock['packages'] ?? [], $lock['packages-dev'] ?? []) as $package) {
    if (isset($package['name']) && is_string($package['name'])) {
        $packages[$package['name']] = $package;
    }
}

$runtime = [];
$stack = [];
foreach (array_keys($root['require'] ?? []) as $name) {
    if (isset($packages[$name])) {
        $stack[] = $name;
    }
}

while ($stack !== []) {
    $name = array_pop($stack);
    if (isset($runtime[$name])) {
        continue;
    }

    $runtime[$name] = true;
    foreach (array_keys($packages[$name]['require'] ?? []) as $dependency) {
        if (isset($packages[$dependency]) && !isset($runtime[$dependency])) {
            $stack[] = $dependency;
        }
    }
}

$installedNames = [];
foreach ($installed['packages'] ?? [] as $package) {
    if (isset($package['name']) && is_string($package['name'])) {
        $installedNames[] = $package['name'];
    }
}

$devNames = array_values(array_diff($installedNames, array_keys($runtime)));
$installed['dev-package-names'] = $devNames;

$encoded = json_encode($installed, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
if ($encoded === false || file_put_contents($installedPath, $encoded . "\n") === false) {
    fwrite(STDERR, "Unable to update installed package metadata.\n");
    exit(1);
}

fwrite(STDOUT, sprintf(
    "Prepared production autoload metadata: %d runtime, %d build-only packages.\n",
    count($runtime),
    count($devNames)
));

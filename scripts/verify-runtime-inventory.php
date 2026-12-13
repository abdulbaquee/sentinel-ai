<?php

declare(strict_types=1);

// Run after verify-release.sh, against the same private staging directory.
try {
    $archive = new Phar($argv[1]);
    $root = 'phar://' . $archive->getPath() . '/';
    $lock = json_decode((string) file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
    $installed = json_decode($archive['vendor/composer/installed.json']->getContent(), true, 512, JSON_THROW_ON_ERROR);
    $expected = array_column($lock['packages'], 'version', 'name');
    $actual = array_column($installed['packages'], 'version', 'name');
    ksort($expected);
    ksort($actual);
    if ($expected !== $actual || array_intersect_key(
        $actual,
        array_fill_keys(['humbug/box', 'phpunit/phpunit', 'clue/phar-composer'], true)
    )) {
        throw new RuntimeException('Packaged dependencies differ from the locked production graph.');
    }

    $notices = [];
    $providerFiles = [];
    $entries = 0;
    foreach (new RecursiveIteratorIterator($archive) as $entry) {
        $path = substr($entry->getPathname(), strlen($root));
        ++$entries;
        if (preg_match('~^(?:tests/|tools/|vendor/(?:humbug|phpunit)/)|(?:^|/)\.env(?:$|\.)~', $path)) {
            // A dependency may ship .env templates as part of its own distribution.
            if (!str_starts_with($path, 'vendor/') || !str_ends_with($path, '.env.example')) {
                throw new RuntimeException('Unexpected private or build entry: ' . $path);
            }
        }
        if (preg_match('~^vendor/([^/]+/[^/]+)/(.+)$~', $path, $matches) && $entry->getSize() > 0) {
            $providerFiles[$matches[1]] = true;
            if (preg_match('/^(?:licen[cs]e|copying|copyright|notice)(?:[._ -].*)?$/i', basename($matches[2]))) {
                $notices[$matches[1]] = true;
            }
        }
    }
    foreach ($actual as $package => $version) {
        if (!isset($providerFiles[$package], $notices[$package])) {
            throw new RuntimeException('Missing runtime or notice files for ' . $package);
        }
    }
    $frameworkExtensions = [
        'larastan/larastan',
        'phpstan/phpstan-symfony',
        'codeigniter/phpstan-codeigniter',
        'phungduckien/phpstan-cakephp',
        'slam/phpstan-laminas-framework',
        'proget-hq/phpstan-yii2',
    ];
    foreach ($frameworkExtensions as $package) {
        $path = 'vendor/' . $package . '/extension.neon';
        if (!isset($archive[$path]) || $archive[$path]->getSize() === 0) {
            throw new RuntimeException('Missing framework analyzer configuration: ' . $path);
        }
    }

    printf("%d runtime packages, %d with notice files, %d archive entries, %d bytes.\n",
        count($actual), count(array_intersect_key($notices, $actual)), $entries, filesize($argv[1]));
} catch (Throwable $error) {
    fwrite(STDERR, 'Runtime inventory verification failed: ' . $error->getMessage() . "\n");
    exit(1);
}

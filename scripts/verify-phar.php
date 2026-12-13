<?php

declare(strict_types=1);

// Verify archive structure without loading the stub, executing an entry, or reading serialized metadata.
try {
    $path = $argv[1] ?? '';
    if (!is_file($path) || is_link($path)) {
        throw new RuntimeException('Expected a regular PHAR file.');
    }
    $archive = new Phar($path);
    $signature = $archive->getSignature();
    if (!is_array($signature) || !in_array($signature['hash_type'], ['SHA-256', 'SHA-512'], true)) {
        throw new RuntimeException('Expected a SHA-256 or SHA-512 PHAR integrity trailer.');
    }
    $required = [
        'bin/sentinel',
        'vendor/autoload.php',
        'vendor/squizlabs/php_codesniffer/bin/phpcs',
        'vendor/squizlabs/php_codesniffer/bin/phpcbf',
        'vendor/phpstan/phpstan/phpstan.phar',
        'vendor/phpmetrics/phpmetrics/bin/phpmetrics',
        'config/phpstan.neon',
        'src/Utils/assets/report.css',
    ];
    foreach ($required as $entry) {
        if (!isset($archive[$entry]) || !$archive[$entry]->isFile() || $archive[$entry]->getSize() === 0) {
            throw new RuntimeException("Missing or empty PHAR runtime entry: {$entry}");
        }
    }
    fwrite(STDOUT, "PHAR structure verification passed.\n");
} catch (Throwable $error) {
    fwrite(STDERR, 'PHAR structure verification failed: ' . $error->getMessage() . "\n");
    exit(1);
}

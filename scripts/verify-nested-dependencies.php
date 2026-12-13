<?php

declare(strict_types=1);

require_once __DIR__ . '/NestedDependencyAuditor.php';

use Sentinel\Release\NestedDependencyAuditor;

/**
 * Inventory and audit dependencies shipped inside the bundled PHPStan PHAR.
 *
 * Usage: php scripts/verify-nested-dependencies.php <sentinel.phar> <evidence.json>
 */

try {
    $outerPath = $argv[1] ?? '';
    $evidencePath = $argv[2] ?? '';
    if ($outerPath === '' || $evidencePath === '') {
        throw new RuntimeException('Usage: verify-nested-dependencies.php <sentinel.phar> <evidence.json>');
    }

    $auditor = new NestedDependencyAuditor();
    $evidence = $auditor->audit(
        $outerPath,
        static function (array $packages): string {
            $query = http_build_query(['packages' => $packages], '', '&', PHP_QUERY_RFC3986);
            $context = stream_context_create([
                'http' => [
                    'timeout' => 20,
                    'user_agent' => 'WebGrapple-Sentinel-Nested-Audit/2.0',
                    'ignore_errors' => false,
                ],
            ]);
            $raw = @file_get_contents(NestedDependencyAuditor::ADVISORY_ENDPOINT . '?' . $query, false, $context);
            if ($raw === false) {
                throw new RuntimeException('Advisory retrieval failed; nested audit fails closed.');
            }
            return $raw;
        }
    );

    $json = json_encode($evidence, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) . "\n";
    if (file_put_contents($evidencePath, $json) !== strlen($json)) {
        throw new RuntimeException('Unable to write private nested audit evidence.');
    }

    printf(
        "Nested inventory: %d shipped packages, %d metadata-only, %d notices present, %d notices absent, %d unresolved advisories.\n",
        $evidence['package_count'],
        $evidence['metadata_only_count'],
        count($evidence['notice_present']),
        count($evidence['notice_missing']),
        count($evidence['unresolved_advisories'])
    );

    if ($evidence['unresolved_advisories'] !== []) {
        foreach ($evidence['unresolved_advisories'] as $advisory) {
            fwrite(
                STDERR,
                sprintf(
                    "UNRESOLVED: %s %s %s %s\n",
                    $advisory['package'],
                    $advisory['version'],
                    $advisory['cve'] !== '' ? $advisory['cve'] : $advisory['advisory'],
                    $advisory['link']
                )
            );
        }
        exit(1);
    }

    if (($evidence['nested_signature']['strong'] ?? false) !== true) {
        fwrite(STDERR, "Nested executable uses a weak integrity signature.\n");
        exit(1);
    }
} catch (Throwable $error) {
    fwrite(STDERR, 'Nested dependency audit failed: ' . $error->getMessage() . "\n");
    exit(1);
}

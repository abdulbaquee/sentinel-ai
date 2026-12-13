<?php

declare(strict_types=1);

namespace Tests\Release;

use PHPUnit\Framework\TestCase;
use Sentinel\Release\NestedDependencyAuditor;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__, 2) . '/scripts/NestedDependencyAuditor.php';

class NestedDependencyAuditorTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/sentinel-nested-test-' . uniqid('', true);
        mkdir($this->tempDir, 0700, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testValidSyntheticArchiveProducesCompleteEvidence(): void
    {
        $outer = $this->createOuterArchive();
        $before = $this->auditTempDirectories();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );

        NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
        $this->assertSame(NestedDependencyAuditor::SCHEMA, $evidence['schema']);
        $this->assertSame(1, $evidence['package_count']);
        $this->assertSame('pass', $evidence['audit_result']);
        $this->assertSame([], $evidence['unresolved_advisories']);
        $this->assertSame([], array_values(array_diff($this->auditTempDirectories(), $before)));
    }

    public function testNullAdvisoryListIsRejectedWithoutBeingTreatedAsClean(): void
    {
        $outer = $this->createOuterArchive();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('envelope');
        try {
            (new NestedDependencyAuditor())->audit(
                $outer,
                static fn (array $packages): string => '{"advisories":null}'
            );
        } finally {
            $this->assertSame([], glob(sys_get_temp_dir() . '/sentinel-nested-audit-*') ?: []);
        }
    }

    public function testAdvisoryRetrievalFailurePropagatesAndCleansUp(): void
    {
        $outer = $this->createOuterArchive();
        $before = $this->auditTempDirectories();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('retrieval failed');
        try {
            (new NestedDependencyAuditor())->audit(
                $outer,
                static function (array $packages): string {
                    throw new \RuntimeException('Advisory retrieval failed.');
                }
            );
        } finally {
            $this->assertSame([], array_values(array_diff($this->auditTempDirectories(), $before)));
        }
    }

    public function testValidEmptyAdvisoryListForKnownPackageIsAccepted(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{"acme/pkg":[]}}'
        );

        NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
        $this->assertSame('pass', $evidence['audit_result']);
        $this->assertSame([], $evidence['unresolved_advisories']);
    }

    public function testArrayShapedAdvisoriesEnvelopeIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('not an object');
        (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":[]}'
        );
    }

    public function testObjectShapedEmptyAdvisoryListIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('object-shaped');
        (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{"acme/pkg":{}}}'
        );
    }

    public function testMalformedAdvisoryEntryIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('malformed advisory entry');
        (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [
                        ['advisoryId' => 'PKSA-test', 'title' => 'missing affected versions'],
                    ],
                ],
            ])
        );
    }

    public function testAffectedAdvisoryMakesEvidenceFail(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [
                        [
                            'advisoryId' => 'PKSA-test',
                            'affectedVersions' => '<1.0.1',
                            'cve' => 'CVE-0000-0000',
                            'title' => 'synthetic',
                            'link' => 'https://example.invalid/advisory',
                        ],
                    ],
                ],
            ])
        );

        $this->assertSame('fail', $evidence['audit_result']);
        $this->assertCount(1, $evidence['unresolved_advisories']);
        try {
            NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
            $this->fail('Failed advisory evidence must not validate as publishable.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('unresolved advisories', $error->getMessage());
        }
    }

    public function testIncompleteAndStaleEvidenceAreRejected(): void
    {
        $incomplete = [
            'outer_artifact_sha256' => hash('sha256', 'artifact'),
            'unresolved_advisories' => [],
            'audited_at_utc' => gmdate(NestedDependencyAuditor::UTC_FORMAT),
        ];
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('schema');
        NestedDependencyAuditor::validateEvidence($incomplete, null, true);
    }

    public function testYearTwoThousandEvidenceIsRejectedAsStale(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );
        $evidence['audited_at_utc'] = '2000-01-01T00:00:00Z';

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('stale');
        NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
    }

    public function testFutureEvidenceIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );
        $evidence['audited_at_utc'] = gmdate(NestedDependencyAuditor::UTC_FORMAT, time() + 3600);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('future');
        NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
    }

    public function testEvidenceIsBoundToTheOuterArtifactDigest(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('different executable digest');
        NestedDependencyAuditor::validateEvidence($evidence, hash('sha256', 'other'), true);
    }

    public function testWeakSignatureIsRecordedAndRejected(): void
    {
        $outer = $this->createOuterArchive(false);
        $before = $this->auditTempDirectories();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );

        $this->assertFalse($evidence['nested_signature']['strong']);
        $this->assertSame([], array_values(array_diff($this->auditTempDirectories(), $before)));
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('weak signature');
        NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
    }

    public function testRelativeAndMalformedTimestampsAreRejected(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );

        foreach (['now', '2026-02-30T12:00:00Z', '2026-01-01T12:00:00+00:00'] as $timestamp) {
            $candidate = $evidence;
            $candidate['audited_at_utc'] = $timestamp;
            try {
                NestedDependencyAuditor::validateEvidence($candidate, hash_file('sha256', $outer), true);
                $this->fail('Invalid timestamp was accepted: ' . $timestamp);
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('Timestamp', $error->getMessage());
            }
        }
    }

    public function testSignatureDigestAndStrengthMustAgreeWithAlgorithm(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => '{"advisories":{}}'
        );

        $cases = [
            ['SHA-512', '', true, 'invalid format or length'],
            ['SHA-1', str_repeat('A', 40), true, 'weak signature'],
            ['SHA-512', str_repeat('A', 128), false, 'contradicts'],
        ];

        foreach ($cases as [$algorithm, $hash, $strong, $message]) {
            $candidate = $evidence;
            $candidate['nested_signature'] = [
                'hash_type' => $algorithm,
                'hash' => $hash,
                'strong' => $strong,
            ];
            try {
                NestedDependencyAuditor::validateEvidence($candidate, hash_file('sha256', $outer), true);
                $this->fail('Invalid signature evidence was accepted.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString($message, $error->getMessage());
            }
        }
    }

    public function testAffectedAdvisoryWithNullCveIsEvaluated(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-null-cve',
                        'affectedVersions' => '<1.0.1',
                        'cve' => null,
                        'title' => 'synthetic null CVE',
                        'link' => 'https://example.invalid/null-cve',
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('fail', $evidence['audit_result']);
        $this->assertCount(1, $evidence['unresolved_advisories']);
        $this->assertSame('PKSA-null-cve', $evidence['unresolved_advisories'][0]['advisory']);
        $this->assertSame('', $evidence['unresolved_advisories'][0]['cve']);
        try {
            NestedDependencyAuditor::validateEvidence($evidence, hash_file('sha256', $outer), true);
            $this->fail('Unresolved advisory evidence must not be publishable.');
        } catch (\RuntimeException $error) {
            $this->assertStringContainsString('unresolved advisories', $error->getMessage());
        }
    }

    public function testUnaffectedAdvisoryWithNullCveIsAccepted(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-unaffected-null-cve',
                        'affectedVersions' => '<1.0.0',
                        'cve' => null,
                        'title' => 'synthetic unaffected null CVE',
                        'link' => 'https://example.invalid/unaffected',
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('pass', $evidence['audit_result']);
        $this->assertSame([], $evidence['unresolved_advisories']);
    }

    public function testAffectedAdvisoryWithCveRetainsIdentifier(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-with-cve',
                        'affectedVersions' => '<1.0.1',
                        'cve' => 'CVE-0000-0001',
                        'title' => 'synthetic CVE',
                        'link' => 'https://example.invalid/cve',
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('CVE-0000-0001', $evidence['unresolved_advisories'][0]['cve']);
        $this->assertSame('PKSA-with-cve', $evidence['unresolved_advisories'][0]['advisory']);
    }

    public function testAffectedAdvisoryWithOmittedCveIsAccepted(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-omitted-cve',
                        'affectedVersions' => '<1.0.1',
                        'title' => 'synthetic omitted CVE',
                        'link' => 'https://example.invalid/omitted',
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('PKSA-omitted-cve', $evidence['unresolved_advisories'][0]['advisory']);
        $this->assertSame('', $evidence['unresolved_advisories'][0]['cve']);
    }

    public function testInvalidCveTypeIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('invalid CVE field type');
        (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-invalid-cve',
                        'affectedVersions' => '<1.0.1',
                        'cve' => ['not-a-string'],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );
    }

    public function testGenuinePackagistNullCveResponseIsAcceptedAndEvaluated(): void
    {
        $outer = $this->createOuterArchive(true, 'guzzlehttp/psr7', '2.13.3');
        $response = (string) file_get_contents(
            dirname(__DIR__) . '/fixtures/security-advisories-psr7.json'
        );
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => $response
        );

        $this->assertSame('fail', $evidence['audit_result']);
        $this->assertCount(1, $evidence['unresolved_advisories']);
        $this->assertSame('PKSA-hrz5-55gq-w5ft', $evidence['unresolved_advisories'][0]['advisory']);
        $this->assertSame('', $evidence['unresolved_advisories'][0]['cve']);
    }

    public function testGenuineLaravelNullSeverityIsEvaluatedForAffectedVersion(): void
    {
        $outer = $this->createOuterArchive(true, 'laravel/framework', '8.70.0');
        $response = (string) file_get_contents(
            dirname(__DIR__) . '/fixtures/security-advisories-laravel.json'
        );
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => $response
        );

        $this->assertSame('fail', $evidence['audit_result']);
        $this->assertCount(1, $evidence['unresolved_advisories']);
        $this->assertSame('PKSA-p3rx-dfwp-73ny', $evidence['unresolved_advisories'][0]['advisory']);
        $this->assertSame('CVE-2021-43617', $evidence['unresolved_advisories'][0]['cve']);
    }

    public function testGenuineLaravelNullSeverityIsAcceptedForUnaffectedVersion(): void
    {
        $outer = $this->createOuterArchive(true, 'laravel/framework', '8.71.0');
        $response = (string) file_get_contents(
            dirname(__DIR__) . '/fixtures/security-advisories-laravel.json'
        );
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => $response
        );

        $this->assertSame('pass', $evidence['audit_result']);
        $this->assertSame([], $evidence['unresolved_advisories']);
    }

    public function testOmittedSeverityAndRequiredFieldsOnlyAreAccepted(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-required-only',
                        'affectedVersions' => '<1.0.1',
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('PKSA-required-only', $evidence['unresolved_advisories'][0]['advisory']);
        $this->assertSame('', $evidence['unresolved_advisories'][0]['cve']);
    }

    public function testValidSeverityStringIsAccepted(): void
    {
        $outer = $this->createOuterArchive();
        $evidence = (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-valid-severity',
                        'affectedVersions' => '<1.0.1',
                        'severity' => 'high',
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );

        $this->assertSame('PKSA-valid-severity', $evidence['unresolved_advisories'][0]['advisory']);
    }

    public function testInvalidSeverityTypeOrValueIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        foreach ([['high'], 'urgent'] as $severity) {
            try {
                (new NestedDependencyAuditor())->audit(
                    $outer,
                    static fn (array $packages): string => json_encode([
                        'advisories' => [
                            'acme/pkg' => [[
                                'advisoryId' => 'PKSA-invalid-severity',
                                'affectedVersions' => '<1.0.1',
                                'severity' => $severity,
                            ]],
                        ],
                    ], JSON_THROW_ON_ERROR)
                );
                $this->fail('Invalid severity was accepted.');
            } catch (\RuntimeException $error) {
                $this->assertStringContainsString('severity', $error->getMessage());
            }
        }
    }

    public function testInvalidOptionalFieldTypeIsRejected(): void
    {
        $outer = $this->createOuterArchive();
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('malformed optional string field');
        (new NestedDependencyAuditor())->audit(
            $outer,
            static fn (array $packages): string => json_encode([
                'advisories' => [
                    'acme/pkg' => [[
                        'advisoryId' => 'PKSA-title-type',
                        'affectedVersions' => '<1.0.1',
                        'title' => ['not-a-string'],
                    ]],
                ],
            ], JSON_THROW_ON_ERROR)
        );
    }

    private function createOuterArchive(
        bool $strong = true,
        string $package = 'acme/pkg',
        string $version = '1.0.0'
    ): string
    {
        $nested = $this->tempDir . '/nested.phar';
        $outer = $this->tempDir . '/outer.phar';
        $code = <<<'PHP'
$nestedPath = $argv[1];
$outerPath = $argv[2];
$signature = $argv[3] === '1' ? Phar::SHA512 : Phar::SHA1;
$package = $argv[4];
$version = $argv[5];
$installedSource = "<?php return array(\n"
    . "    'versions' => array(\n"
    . "        " . var_export($package, true) . " => array(\n"
    . "            'pretty_version' => " . var_export('v' . $version, true) . ",\n"
    . "            'version' => " . var_export($version . '.0', true) . ",\n"
    . "            'reference' => '0123456789abcdef0123456789abcdef01234567',\n"
    . "            'dev_requirement' => false,\n"
    . "        ),\n"
    . "    ),\n"
    . ");\n";
$nested = new Phar($nestedPath);
$nested->startBuffering();
$nested->addFromString('vendor/composer/installed.php', $installedSource);
$nested->addFromString('vendor/' . $package . '/src/Probe.php', '<?php namespace Acme; final class Probe {}');
$nested->addFromString('vendor/' . $package . '/LICENSE', 'MIT');
$nested->setStub('<?php __HALT_COMPILER(); ?>');
$nested->setSignatureAlgorithm($signature);
$nested->stopBuffering();

$outer = new Phar($outerPath);
$outer->startBuffering();
$outer->addFromString('vendor/phpstan/phpstan/phpstan.phar', file_get_contents($nestedPath));
$outer->setStub('<?php __HALT_COMPILER(); ?>');
$outer->setSignatureAlgorithm($signature);
$outer->stopBuffering();
PHP;

        $process = new Process([
            PHP_BINARY,
            '-d',
            'phar.readonly=0',
            '-r',
            $code,
            $nested,
            $outer,
            $strong ? '1' : '0',
            $package,
            $version,
        ]);
        $process->run();
        $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());

        return $outer;
    }

    /**
     * @return list<string>
     */
    private function auditTempDirectories(): array
    {
        return glob(sys_get_temp_dir() . '/sentinel-nested-audit-*') ?: [];
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_link($path) || is_file($path)) {
                unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirectory($path);
            }
        }
        rmdir($directory);
    }
}

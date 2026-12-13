<?php

declare(strict_types=1);

namespace Tests\Release;

use PHPUnit\Framework\TestCase;
use Sentinel\Release\NestedDependencyAuditor;
use Symfony\Component\Process\Process;

require_once dirname(__DIR__, 2) . '/scripts/NestedDependencyAuditor.php';

class ReleaseIntegrityTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = dirname(__DIR__, 2);
    }

    public function testChecksummedNonPharIsRejected(): void
    {
        $directory = $this->createAssetDirectory('not a phar executable');
        try {
            $generate = $this->runPhp(['scripts/release-manifest.php', 'generate', $directory]);
            $this->assertSame(0, $generate['exit'], $generate['output']);

            $manifest = $this->runPhp(['scripts/release-manifest.php', 'verify', $directory]);
            $this->assertSame(0, $manifest['exit'], $manifest['output']);

            $release = $this->runProcess(['bash', $this->root . '/scripts/verify-release.sh', '--candidate', $directory]);
            $this->assertNotSame(0, $release['exit'], 'A checksummed non-PHAR must not verify.');
            $this->assertStringContainsString('PHAR structure verification failed', $release['output']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testSymlinkedAssetIsRejected(): void
    {
        $directory = $this->createAssetDirectory('placeholder');
        $outside = sys_get_temp_dir() . '/sentinel-outside-license-' . uniqid('', true);
        try {
            file_put_contents($outside, "MIT License\n");
            $generate = $this->runPhp(['scripts/release-manifest.php', 'generate', $directory]);
            $this->assertSame(0, $generate['exit'], $generate['output']);

            unlink($directory . '/LICENSE');
            symlink($outside, $directory . '/LICENSE');

            $verify = $this->runPhp(['scripts/release-manifest.php', 'verify', $directory]);
            $this->assertNotSame(0, $verify['exit'], 'A symlinked asset must be rejected.');
            $this->assertStringContainsString('must not be a symlink', $verify['output']);
        } finally {
            if (is_link($directory . '/LICENSE') || is_file($directory . '/LICENSE')) {
                unlink($directory . '/LICENSE');
            }
            if (is_file($outside)) {
                unlink($outside);
            }
            $this->removeDirectory($directory);
        }
    }

    public function testSymlinkedExecutableIsRejected(): void
    {
        $directory = $this->createAssetDirectory('placeholder');
        $real = $directory . '/real.phar';
        try {
            rename($directory . '/sentinel.phar', $real);
            symlink($real, $directory . '/sentinel.phar');

            $verify = $this->runPhp(['scripts/verify-phar.php', $directory . '/sentinel.phar']);
            $this->assertNotSame(0, $verify['exit'], 'A symlinked executable must be rejected.');
            $this->assertStringContainsString('Expected a regular PHAR file', $verify['output']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testCorruptedPharIsRejected(): void
    {
        $directory = $this->createAssetDirectory('<?php __HALT_COMPILER(); ?>' . "\r\nGARBAGE");

        try {
            $verify = $this->runPhp(['scripts/verify-phar.php', $directory . '/sentinel.phar']);
            $this->assertNotSame(0, $verify['exit'], 'A corrupted PHAR must be rejected.');
            $this->assertStringContainsString('PHAR structure verification failed', $verify['output']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testTruncatedPharIsRejected(): void
    {
        $directory = $this->createAssetDirectory('placeholder');
        $path = $directory . '/sentinel.phar';
        try {
            unlink($path);
            $create = $this->runProcess([
                PHP_BINARY,
                '-d',
                'phar.readonly=0',
                '-r',
                '$p = new Phar($argv[1]); $p->addFromString("a.txt", "hello");'
                    . ' $p->setStub("<?php __HALT_COMPILER(); ?>");',
                $path,
            ]);
            $this->assertSame(0, $create['exit'], $create['output']);
            $bytes = (string) file_get_contents($path);
            file_put_contents($path, substr($bytes, 0, -100));

            $verify = $this->runPhp(['scripts/verify-phar.php', $path]);
            $this->assertNotSame(0, $verify['exit'], 'A truncated PHAR must be rejected.');
            $this->assertStringContainsString('PHAR structure verification failed', $verify['output']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    public function testVerifyReleaseRequiresExplicitArtifactDirectory(): void
    {
        $result = $this->runProcess(['bash', $this->root . '/scripts/verify-release.sh']);

        $this->assertNotSame(0, $result['exit']);
        $this->assertStringContainsString('Expected --candidate', $result['output']);
    }

    public function testPublicationRecordVerificationBindsCommitArtifactsAndEvidence(): void
    {
        $repository = sys_get_temp_dir() . '/sentinel-record-' . uniqid('', true);
        $assets = sys_get_temp_dir() . '/sentinel-record-assets-' . uniqid('', true);
        $recordDir = sys_get_temp_dir() . '/sentinel-record-private-' . uniqid('', true);
        mkdir($repository . '/scripts', 0700, true);
        mkdir($repository . '/src', 0700, true);
        mkdir($repository . '/tools/box', 0700, true);
        mkdir($assets, 0700, true);
        mkdir($recordDir, 0700, true);
        copy(
            $this->root . '/scripts/verify-build-record.php',
            $repository . '/scripts/verify-build-record.php'
        );
        copy(
            $this->root . '/scripts/NestedDependencyAuditor.php',
            $repository . '/scripts/NestedDependencyAuditor.php'
        );

        try {
            file_put_contents($repository . '/composer.lock', "{\"packages\":[]}\n");
            file_put_contents($repository . '/tools/box/composer.lock', "{\"packages\":[]}\n");
            file_put_contents(
                $repository . '/src/Version.php',
                "<?php\nnamespace Sentinel;\nfinal class Version { public const VERSION = '1.0.7'; }\n"
            );
            file_put_contents($repository . '/README.md', "fixture\n");
            foreach ([
                ['git', 'init', '--quiet'],
                ['git', 'config', 'user.email', 'sentinel@example.invalid'],
                ['git', 'config', 'user.name', 'Sentinel Test'],
                ['git', 'add', '.'],
                ['git', 'commit', '--quiet', '-m', 'fixture'],
            ] as $command) {
                $this->runIn($repository, $command);
            }
            $commit = trim($this->runIn($repository, ['git', 'rev-parse', 'HEAD'])['output']);

            file_put_contents($assets . '/LICENSE', "MIT License\n");
            file_put_contents($assets . '/RELEASE-NOTES.md', "# Release\n");
            file_put_contents($assets . '/sentinel.phar', 'phar placeholder');
            $sentinelHash = hash_file('sha256', $assets . '/sentinel.phar');
            $manifest = hash_file('sha256', $assets . '/LICENSE') . "  LICENSE\n"
                . hash_file('sha256', $assets . '/RELEASE-NOTES.md') . "  RELEASE-NOTES.md\n"
                . $sentinelHash . "  sentinel.phar\n";
            file_put_contents($assets . '/SHA256SUMS', $manifest);
            $artifacts = [
                'LICENSE' => hash_file('sha256', $assets . '/LICENSE'),
                'RELEASE-NOTES.md' => hash_file('sha256', $assets . '/RELEASE-NOTES.md'),
                'SHA256SUMS' => hash_file('sha256', $assets . '/SHA256SUMS'),
                'sentinel.phar' => $sentinelHash,
            ];

            file_put_contents($recordDir . '/tests.log', "OK (1 test, 1 assertion)\n");
            $nested = $this->validNestedEvidence($artifacts['sentinel.phar']);
            file_put_contents($recordDir . '/nested-audit.json', json_encode($nested, JSON_PRETTY_PRINT));
            $freshNested = $recordDir . '/fresh-nested-audit.json';
            file_put_contents($freshNested, json_encode($nested, JSON_PRETTY_PRINT));
            $record = [
                'version' => '1.0.7',
                'git_revision' => $commit,
                'source_dirty' => false,
                'publishable' => true,
                'built_at_utc' => gmdate(NestedDependencyAuditor::UTC_FORMAT),
                'composer_lock_sha256' => hash_file('sha256', $repository . '/composer.lock'),
                'build_tool_lock_sha256' => hash_file('sha256', $repository . '/tools/box/composer.lock'),
                'tests_sha256' => hash_file('sha256', $recordDir . '/tests.log'),
                'nested_audit_sha256' => hash_file('sha256', $recordDir . '/nested-audit.json'),
                'nested_audit_schema' => NestedDependencyAuditor::SCHEMA,
                'nested_package_count' => 1,
                'artifacts' => $artifacts,
            ];
            file_put_contents($recordDir . '/build-record.json', json_encode($record, JSON_PRETTY_PRINT));

            $verify = $this->runProcess([
                PHP_BINARY,
                $repository . '/scripts/verify-build-record.php',
                $assets,
                $recordDir,
                $commit,
                $freshNested,
            ]);
            $this->assertSame(0, $verify['exit'], $verify['output']);
            $this->assertStringContainsString('Publication eligibility verification passed', $verify['output']);

            file_put_contents($assets . '/LICENSE', "changed\n");
            $tampered = $this->runProcess([
                PHP_BINARY,
                $repository . '/scripts/verify-build-record.php',
                $assets,
                $recordDir,
                $commit,
                $freshNested,
            ]);
            $this->assertNotSame(0, $tampered['exit']);
            $this->assertStringContainsString('does not match the build record', $tampered['output']);
        } finally {
            $this->removeDirectory($assets);
            $this->removeDirectory($recordDir);
            $this->removeDirectory($repository);
        }
    }

    public function testBuildRecordVerificationReusesTheStoredTimestamp(): void
    {
        $assets = sys_get_temp_dir() . '/sentinel-record-clock-assets-' . uniqid('', true);
        $recordDir = sys_get_temp_dir() . '/sentinel-record-clock-private-' . uniqid('', true);
        mkdir($assets, 0700, true);
        mkdir($recordDir, 0700, true);
        try {
            file_put_contents($assets . '/LICENSE', "MIT License\n");
            file_put_contents($assets . '/RELEASE-NOTES.md', "# Release\n");
            file_put_contents($assets . '/sentinel.phar', 'phar placeholder');
            $sentinelHash = hash_file('sha256', $assets . '/sentinel.phar');
            file_put_contents(
                $assets . '/SHA256SUMS',
                hash_file('sha256', $assets . '/LICENSE') . "  LICENSE\n"
                . hash_file('sha256', $assets . '/RELEASE-NOTES.md') . "  RELEASE-NOTES.md\n"
                . $sentinelHash . "  sentinel.phar\n"
            );
            $nested = $this->validNestedEvidence($sentinelHash);
            file_put_contents($recordDir . '/nested-audit.json', json_encode($nested, JSON_PRETTY_PRINT));
            file_put_contents($recordDir . '/tests.log', "OK (1 test, 1 assertion)\n");
            $command = [
                PHP_BINARY,
                $this->root . '/scripts/write-build-record.php',
                $assets,
                $recordDir,
                str_repeat('0', 40),
                'true',
                '1.0.7',
                'false',
                $recordDir . '/nested-audit.json',
            ];
            $timestamp = gmdate(NestedDependencyAuditor::UTC_FORMAT, time() - 10);
            $write = $this->runProcess(array_merge($command, [$timestamp]));
            $this->assertSame(0, $write['exit'], $write['output']);

            $verifyCommand = $command;
            $verifyCommand[5] = 'verify';
            $verify = $this->runProcess($verifyCommand);
            $this->assertSame(0, $verify['exit'], $verify['output']);

            $recordPath = $recordDir . '/build-record.json';
            $record = json_decode((string) file_get_contents($recordPath), true);
            $validRecord = $record;
            $record['git_revision'] = str_repeat('a', 40);
            file_put_contents($recordPath, json_encode($record, JSON_PRETTY_PRINT));
            $provenance = $this->runProcess($verifyCommand);
            $this->assertNotSame(0, $provenance['exit']);
            $this->assertStringContainsString('revision differs', $provenance['output']);

            $record = $validRecord;
            $record['built_at_utc'] = 'now';
            file_put_contents($recordPath, json_encode($record, JSON_PRETTY_PRINT));
            $malformed = $this->runProcess($verifyCommand);
            $this->assertNotSame(0, $malformed['exit']);
            $this->assertStringContainsString('timestamp', strtolower($malformed['output']));

            $staleRecordDir = sys_get_temp_dir() . '/sentinel-record-clock-stale-' . uniqid('', true);
            mkdir($staleRecordDir, 0700, true);
            try {
                file_put_contents($staleRecordDir . '/tests.log', "OK (1 test, 1 assertion)\n");
                $staleNested = $nested;
                $staleNested['audited_at_utc'] = '2000-01-01T00:00:00Z';
                $staleNestedPath = $staleRecordDir . '/nested-audit.json';
                file_put_contents($staleNestedPath, json_encode($staleNested, JSON_PRETTY_PRINT));
                $staleCommand = $command;
                $staleCommand[3] = $staleRecordDir;
                $staleCommand[8] = $staleNestedPath;
                $stale = $this->runProcess(array_merge(
                    $staleCommand,
                    [gmdate(NestedDependencyAuditor::UTC_FORMAT)]
                ));
                $this->assertNotSame(0, $stale['exit']);
                $this->assertStringContainsString('stale', strtolower($stale['output']));
            } finally {
                $this->removeDirectory($staleRecordDir);
            }
        } finally {
            $this->removeDirectory($assets);
            $this->removeDirectory($recordDir);
        }
    }

    public function testCandidateCannotBePromotedWithoutTheApprovedCommit(): void
    {
        $repository = sys_get_temp_dir() . '/sentinel-promotion-' . uniqid('', true);
        mkdir($repository . '/scripts', 0700, true);
        copy($this->root . '/scripts/build-phar-clean.sh', $repository . '/scripts/build-phar-clean.sh');

        try {
            foreach ([
                ['git', 'init', '--quiet'],
                ['git', 'config', 'user.email', 'sentinel@example.invalid'],
                ['git', 'config', 'user.name', 'Sentinel Test'],
            ] as $command) {
                $this->runIn($repository, $command);
            }
            file_put_contents($repository . '/README.md', "fixture\n");
            $this->runIn($repository, ['git', 'add', 'README.md']);
            $this->runIn($repository, ['git', 'commit', '--quiet', '-m', 'fixture']);

            $process = $this->runIn($repository, [
                'bash',
                $repository . '/scripts/build-phar-clean.sh',
                '--release',
                str_repeat('0', 40),
            ]);

            $this->assertNotSame(0, $process['exit'], 'A candidate must not be promotable without the approved HEAD SHA.');
            $this->assertStringContainsString('Approved commit must be the full HEAD SHA', $process['output']);
        } finally {
            $this->removeDirectory($repository);
        }
    }

    private function createAssetDirectory(string $pharContents): string
    {
        $directory = sys_get_temp_dir() . '/sentinel-integrity-' . uniqid('', true);
        mkdir($directory, 0700, true);
        file_put_contents($directory . '/sentinel.phar', str_pad($pharContents, 1000001, 'p'));
        file_put_contents($directory . '/RELEASE-NOTES.md', "# Release notes\n");
        file_put_contents($directory . '/LICENSE', "MIT License\n");

        return $directory;
    }

    /**
     * @param list<string> $arguments
     * @return array{exit: int, output: string}
     */
    private function runPhp(array $arguments): array
    {
        return $this->runProcess(array_merge([PHP_BINARY], $arguments));
    }

    /**
     * @param list<string> $command
     * @return array{exit: int, output: string}
     */
    private function runIn(string $directory, array $command): array
    {
        return $this->runProcess($command, $directory);
    }

    /**
     * @param list<string> $command
     * @return array{exit: int, output: string}
     */
    private function runProcess(array $command, ?string $directory = null): array
    {
        $process = new Process($command, $directory ?? $this->root);
        $process->setTimeout(120);
        $process->run();

        return [
            'exit' => (int) $process->getExitCode(),
            'output' => $process->getOutput() . $process->getErrorOutput(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function validNestedEvidence(string $outerHash): array
    {
        return [
            'schema' => NestedDependencyAuditor::SCHEMA,
            'outer_artifact_sha256' => $outerHash,
            'nested_artifact' => 'vendor/phpstan/phpstan/phpstan.phar',
            'nested_artifact_sha256' => hash('sha256', 'nested'),
            'nested_signature' => [
                'hash_type' => 'SHA-512',
                'hash' => hash('sha512', 'nested'),
                'strong' => true,
            ],
            'packages' => [
                'react/http' => '1.11.1',
            ],
            'package_count' => 1,
            'metadata_only_count' => 0,
            'unversioned_non_executable' => [],
            'notice_present' => ['react/http'],
            'notice_missing' => [],
            'unresolved_advisories' => [],
            'audit_source' => NestedDependencyAuditor::ADVISORY_ENDPOINT,
            'audited_at_utc' => gmdate(NestedDependencyAuditor::UTC_FORMAT),
            'audit_result' => 'pass',
        ];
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

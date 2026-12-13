<?php

declare(strict_types=1);

namespace Tests\Release;

use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class ReleaseManifestTest extends TestCase
{
    private string $script;

    protected function setUp(): void
    {
        $this->script = dirname(__DIR__, 2) . '/scripts/release-manifest.php';
    }

    public function testValidManifestRoundTrip(): void
    {
        $directory = $this->createValidDirectory();
        try {
            $generate = $this->runManifest('generate', $directory);
            $this->assertSame(0, $generate['exit'], $generate['output']);
            $this->assertFileExists($directory . '/SHA256SUMS');

            $verify = $this->runManifest('verify', $directory);
            $this->assertSame(0, $verify['exit'], $verify['output']);
            $this->assertStringContainsString('Manifest verification passed', $verify['output']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * @dataProvider invalidManifestProvider
     */
    public function testInvalidManifestIsRejected(string $case, string $expectedError): void
    {
        $directory = $this->createValidDirectory();
        try {
            $generate = $this->runManifest('generate', $directory);
            $this->assertSame(0, $generate['exit'], $generate['output']);

            $this->mutateForCase($directory, $case);
            $verify = $this->runManifest('verify', $directory);

            $this->assertNotSame(0, $verify['exit'], 'Manifest should have been rejected: ' . $case);
            $this->assertStringContainsString($expectedError, $verify['output']);
        } finally {
            $this->removeDirectory($directory);
        }
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function invalidManifestProvider(): array
    {
        return [
            'missing artifact' => ['missing_artifact', 'Missing asset'],
            'missing manifest entry' => ['missing_entry', 'missing expected asset'],
            'duplicate entry' => ['duplicate_entry', 'Duplicate manifest entry'],
            'malformed hash' => ['malformed_hash', 'Malformed manifest entry'],
            'unexpected manifest entry' => ['unexpected_entry', 'Unexpected manifest entry'],
            'manifest self-entry' => ['self_entry', 'Unsafe manifest entry'],
            'checksum mismatch' => ['checksum_mismatch', 'Checksum mismatch'],
            'empty executable' => ['empty_executable', 'Asset is empty'],
            'unsafe filename' => ['unsafe_filename', 'Unsafe manifest entry'],
            'unexpected file' => ['unexpected_file', 'Unexpected file in asset directory'],
        ];
    }

    private function createValidDirectory(): string
    {
        $directory = sys_get_temp_dir() . '/sentinel-manifest-test-' . uniqid('', true);
        mkdir($directory, 0755, true);
        file_put_contents($directory . '/sentinel.phar', str_repeat('p', 1000001));
        file_put_contents($directory . '/RELEASE-NOTES.md', "# Release notes\n");
        file_put_contents($directory . '/LICENSE', "MIT License\n");

        return $directory;
    }

    private function mutateForCase(string $directory, string $case): void
    {
        $manifestPath = $directory . '/SHA256SUMS';
        $manifest = (string) file_get_contents($manifestPath);
        $lines = explode("\n", rtrim($manifest, "\n"));

        switch ($case) {
            case 'missing_artifact':
                unlink($directory . '/sentinel.phar');
                break;
            case 'missing_entry':
                $lines = array_values(array_filter(
                    $lines,
                    static fn (string $line): bool => !str_ends_with($line, '  sentinel.phar')
                ));
                file_put_contents($manifestPath, implode("\n", $lines) . "\n");
                break;
            case 'duplicate_entry':
                $lines[] = $lines[0];
                file_put_contents($manifestPath, implode("\n", $lines) . "\n");
                break;
            case 'malformed_hash':
                $lines[0] = 'not-a-sha256  sentinel.phar';
                file_put_contents($manifestPath, implode("\n", $lines) . "\n");
                break;
            case 'unexpected_entry':
                $lines[] = str_repeat('a', 64) . '  extra.txt';
                file_put_contents($directory . '/extra.txt', "extra\n");
                file_put_contents($manifestPath, implode("\n", $lines) . "\n");
                break;
            case 'self_entry':
                $lines[] = str_repeat('a', 64) . '  SHA256SUMS';
                file_put_contents($manifestPath, implode("\n", $lines) . "\n");
                break;
            case 'checksum_mismatch':
                file_put_contents($directory . '/RELEASE-NOTES.md', "# Changed after hashing\n");
                break;
            case 'empty_executable':
                file_put_contents($directory . '/sentinel.phar', '');
                break;
            case 'unsafe_filename':
                $lines[] = str_repeat('a', 64) . '  ../escape.phar';
                file_put_contents($manifestPath, implode("\n", $lines) . "\n");
                break;
            case 'unexpected_file':
                file_put_contents($directory . '/UNEXPECTED.bin', "unexpected\n");
                break;
        }
    }

    /**
     * @return array{exit: int, output: string}
     */
    private function runManifest(string $command, string $directory): array
    {
        $process = new Process([PHP_BINARY, $this->script, $command, $directory]);
        $process->setTimeout(60);
        $process->run();

        return [
            'exit' => (int) $process->getExitCode(),
            'output' => $process->getOutput() . $process->getErrorOutput(),
        ];
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}

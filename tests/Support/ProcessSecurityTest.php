<?php

declare(strict_types=1);

namespace Tests\Support;

use PHPUnit\Framework\TestCase;
use Sentinel\Runner\PhpcsRunner;
use Sentinel\Support\ToolExecutor;
use Sentinel\Utils\ProcessBuilder;
use Sentinel\Utils\ToolResultParser;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

class ProcessSecurityTest extends TestCase
{
    private string $projectRoot;

    protected function setUp(): void
    {
        $this->projectRoot = dirname(__DIR__, 2);
    }

    public function testProcessTimeoutIsPropagated(): void
    {
        $process = new Process([PHP_BINARY, '-r', 'sleep(5);']);
        $process->setTimeout(0.5);

        $this->expectException(ProcessTimedOutException::class);
        try {
            ProcessBuilder::run($process);
        } finally {
            $this->assertFalse($process->isRunning());
        }
    }

    public function testExcessiveAnalyzerOutputIsRejected(): void
    {
        $process = new Process([
            PHP_BINARY,
            '-r',
            'fwrite(STDOUT, str_repeat("x", 17 * 1024 * 1024));',
        ]);
        $process->setTimeout(60);

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Analyzer output exceeded 16 MiB');
        ProcessBuilder::run($process);
    }

    public function testTemporaryDirectoryIsPrivateAndCleanupDoesNotFollowLinks(): void
    {
        $executor = new ToolExecutor();
        $tempDir = $executor->getTempDir();
        $outside = sys_get_temp_dir() . '/sentinel-outside-' . uniqid('', true);
        file_put_contents($outside, 'do not delete');

        try {
            $this->assertDirectoryExists($tempDir);
            $this->assertSame(0700, fileperms($tempDir) & 0777);
            mkdir($tempDir . '/nested', 0700, true);
            file_put_contents($tempDir . '/nested/file.txt', 'temporary');
            symlink($outside, $tempDir . '/escape-link');

            $executor->cleanup();

            $this->assertDirectoryDoesNotExist($tempDir);
            $this->assertFileExists($outside);
            $this->assertSame('do not delete', file_get_contents($outside));
        } finally {
            if (is_file($outside)) {
                unlink($outside);
            }
        }
    }

    public function testAnalyzerHandlesPathsWithSpacesQuotesUnicodeAndShellMetacharacters(): void
    {
        $root = sys_get_temp_dir() . "/sentinel path 'quote' ünïcode \$(touch injected)";
        mkdir($root . '/src', 0755, true);
        file_put_contents($root . '/composer.json', '{"name":"fixture/project"}');
        $fixture = $root . '/src/Fixable.php';
        copy($this->projectRoot . '/tests/fixtures/fixable_autofix.php', $fixture);

        try {
            $process = (new PhpcsRunner($root))->run($fixture, 'PSR12', null, 60);
            $result = (new ToolResultParser($root))->parsePhpcs($process);

            $this->assertSame('success', $result['status']);
            $this->assertSame(8, $result['errors']);
            $this->assertFileDoesNotExist($root . '/injected');
            $this->assertFileDoesNotExist('/tmp/injected');
        } finally {
            $this->removeDirectory($root);
        }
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

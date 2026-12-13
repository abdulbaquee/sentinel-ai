<?php

declare(strict_types=1);

namespace Tests\Command;

use PHPUnit\Framework\TestCase;
use Sentinel\Command\AnalyzeCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class AnalyzeCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/sentinel-analyze-test-' . uniqid('', true);
        mkdir($this->tempDir, 0700, true);
        copy(dirname(__DIR__) . '/fixtures/clean_psr12.php', $this->tempDir . '/Clean.php');
    }

    protected function tearDown(): void
    {
        foreach (array_diff(scandir($this->tempDir) ?: [], ['.', '..']) as $entry) {
            $path = $this->tempDir . '/' . $entry;
            if (is_dir($path)) {
                foreach (array_diff(scandir($path) ?: [], ['.', '..']) as $child) {
                    unlink($path . '/' . $child);
                }
                rmdir($path);
            } else {
                unlink($path);
            }
        }
        rmdir($this->tempDir);
    }

    public function testInvalidTimeoutIsRejectedBeforeAnalysis(): void
    {
        $tester = new CommandTester(new AnalyzeCommand());
        $exit = $tester->execute([
            'path' => $this->tempDir . '/Clean.php',
            '--timeout' => '1.5',
            '--no-cache' => true,
            '--no-open' => true,
        ]);

        $this->assertSame(Command::INVALID, $exit, $tester->getDisplay());
        $this->assertStringContainsString('Timeout must be a whole number between 1 and 3600', $tester->getDisplay());
    }

    public function testExplicitReportSymlinkFailsAndLeavesExternalFileUnchanged(): void
    {
        $external = $this->tempDir . '/external.html';
        file_put_contents($external, 'external report bytes');
        symlink($external, $this->tempDir . '/report.html');

        $tester = new CommandTester(new AnalyzeCommand());
        $exit = $tester->execute([
            'path' => $this->tempDir . '/Clean.php',
            '--html-report' => $this->tempDir . '/report.html',
            '--no-cache' => true,
            '--no-open' => true,
        ]);

        $this->assertSame(Command::FAILURE, $exit, $tester->getDisplay());
        $this->assertStringContainsString('symbolic link', $tester->getDisplay());
        $this->assertSame('external report bytes', file_get_contents($external));
    }
}

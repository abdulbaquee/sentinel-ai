<?php

declare(strict_types=1);

namespace Tests\Runner;

use PHPUnit\Framework\TestCase;
use Sentinel\Runner\PhpStanRunner;
use Sentinel\Utils\AnalysisStatus;
use Sentinel\Utils\ToolResultParser;

class PhpStanRunnerTest extends TestCase
{
    private string $tempDir;
    private string $projectRoot;

    protected function setUp(): void
    {
        $this->projectRoot = dirname(__DIR__, 2);
        $this->tempDir = sys_get_temp_dir() . '/sentinel-phpstan-runner-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        if (is_dir($this->tempDir)) {
            foreach (array_diff(scandir($this->tempDir) ?: [], ['.', '..']) as $entry) {
                unlink($this->tempDir . '/' . $entry);
            }
            rmdir($this->tempDir);
        }
    }

    public function testSourceModeResolvesPhpStanOutsideTheAnalyzedDirectory(): void
    {
        $fixture = $this->tempDir . '/Clean.php';
        copy($this->projectRoot . '/tests/fixtures/clean_psr12.php', $fixture);

        $runner = new PhpStanRunner($this->projectRoot);
        $process = $runner->run($fixture, 60);
        $result = (new ToolResultParser($this->projectRoot))->parsePhpStan($process);

        $this->assertSame(AnalysisStatus::SUCCESS, $result['status']);
        $this->assertSame(0, $result['issues']);
    }
}

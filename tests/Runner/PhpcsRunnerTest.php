<?php

declare(strict_types=1);

namespace Tests\Runner;

use PHPUnit\Framework\TestCase;
use Sentinel\Runner\PhpcsRunner;
use Sentinel\Utils\ToolResultParser;

class PhpcsRunnerTest extends TestCase
{
    private string $tempDir;
    private string $projectRoot;

    protected function setUp(): void
    {
        $this->projectRoot = dirname(__DIR__, 2);
        $this->tempDir = sys_get_temp_dir() . '/sentinel-phpcs-runner-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    /**
     * @dataProvider hiddenExclusionProvider
     */
    public function testPhpcsAnalysisUsesTheSameHiddenExclusionNormalization(
        string $ignore,
        bool $composerProject
    ): void {
        $project = $this->tempDir . '/project-' . md5($ignore . (string) $composerProject);
        $hidden = $ignore === 'src/generated/*' ? 'src/generated' : '.generated';
        mkdir($project . '/src', 0755, true);
        mkdir($project . '/' . $hidden, 0755, true);
        if ($composerProject) {
            file_put_contents($project . '/composer.json', '{}');
        }
        $fixture = $this->projectRoot . '/tests/fixtures/fixable_autofix.php';
        copy($fixture, $project . '/src/Eligible.php');
        copy($fixture, $project . '/' . $hidden . '/Excluded.php');

        $runner = new PhpcsRunner($this->projectRoot);
        $process = $runner->run($project, 'PSR12', $ignore, 60);
        $result = (new ToolResultParser($this->projectRoot))->parsePhpcs($process);

        $this->assertSame('success', $result['status']);
        $this->assertSame(8, $result['errors']);
        $this->assertCount(8, $result['issues']);
        foreach ($result['issues'] as $issue) {
            $this->assertStringContainsString('/src/Eligible.php', (string) $issue['file']);
            $this->assertStringNotContainsString('/Excluded.php', (string) $issue['file']);
        }
    }

    /**
     * @return array<string, array{0: string, 1: bool}>
     */
    public static function hiddenExclusionProvider(): array
    {
        return [
            'hidden composer' => ['.generated/*', true],
            'explicit dot-slash hidden non-composer' => ['./.generated/*', false],
            'non-hidden generated composer' => ['src/generated/*', true],
        ];
    }

    public function testFindingsInPathUnderVarAreNotSuppressedByDefaultIgnores(): void
    {
        $fixture = $this->tempDir . '/Fixable.php';
        copy($this->projectRoot . '/tests/fixtures/fixable_autofix.php', $fixture);

        // On macOS sys_get_temp_dir() resolves under /private/var/...; on
        // Linux /tmp/... . Both previously matched the broad "var/*" or
        // "tmp/*" default ignore patterns against the absolute path.
        $this->assertMatchesRegularExpression('#/(var|tmp)/#', (string) realpath($fixture));

        $runner = new PhpcsRunner($this->projectRoot);
        $process = $runner->run($fixture, 'PSR12', null, 60);
        $result = (new ToolResultParser($this->projectRoot))->parsePhpcs($process);

        $this->assertSame('success', $result['status']);
        $this->assertSame(8, $result['errors']);
        $this->assertSame(0, $result['warnings']);
        $this->assertCount(8, $result['issues']);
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

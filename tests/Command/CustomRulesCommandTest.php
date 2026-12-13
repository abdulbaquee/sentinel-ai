<?php

declare(strict_types=1);

namespace Tests\Command;

use PHPUnit\Framework\TestCase;
use Sentinel\Command\CustomRulesCommand;
use Sentinel\Utils\CustomRuleManager;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class CustomRulesCommandTest extends TestCase
{
    private string $tempDir;
    private string $originalCwd;

    protected function setUp(): void
    {
        $this->originalCwd = (string) getcwd();
        $this->tempDir = sys_get_temp_dir() . '/sentinel-rules-command-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
        chdir($this->tempDir);
    }

    protected function tearDown(): void
    {
        chdir($this->originalCwd);
        $this->removeDirectory($this->tempDir);
    }

    public function testExportAndImportRoundTrip(): void
    {
        $manager = new CustomRuleManager($this->tempDir);
        self::assertTrue($manager->saveRule('temporary-debug', [
            'type' => 'regex',
            'pattern' => '/TODO_DEBUG/',
            'severity' => 'warning',
            'message' => 'Remove the temporary debug marker.',
        ]));

        $export = $this->tempDir . '/exported-rules.json';
        $exportTester = new CommandTester(new CustomRulesCommand());
        self::assertSame(
            Command::SUCCESS,
            $exportTester->execute(['--export' => $export]),
            $exportTester->getDisplay()
        );
        self::assertFileExists($export);

        $exported = json_decode((string) file_get_contents($export), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('temporary-debug', $exported['rules']);

        unlink($this->tempDir . '/.sentinel/custom-rules.json');
        self::assertSame([], (new CustomRuleManager($this->tempDir))->getAllRules());

        $importTester = new CommandTester(new CustomRulesCommand());
        self::assertSame(
            Command::SUCCESS,
            $importTester->execute(['--import' => $export]),
            $importTester->getDisplay()
        );

        $imported = (new CustomRuleManager($this->tempDir))->getAllRules();
        self::assertArrayHasKey('temporary-debug', $imported);
        self::assertSame('warning', $imported['temporary-debug']['severity']);
    }

    public function testMalformedImportFailsExplicitly(): void
    {
        $import = $this->tempDir . '/broken-rules.json';
        file_put_contents($import, '{not valid json');

        $tester = new CommandTester(new CustomRulesCommand());
        $exit = $tester->execute(['--import' => $import]);

        self::assertSame(Command::FAILURE, $exit);
        self::assertStringContainsString('Invalid JSON in import file', $tester->getDisplay());
    }

    private function removeDirectory(string $directory): void
    {
        if (!is_dir($directory)) {
            return;
        }

        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_dir($path) && !is_link($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($directory);
    }
}

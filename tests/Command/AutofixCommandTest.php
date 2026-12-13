<?php

declare(strict_types=1);

namespace Tests\Command;

use PHPUnit\Framework\TestCase;
use Sentinel\Command\AutofixCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;

class AutofixCommandTest extends TestCase
{
    private string $tempDir;

    protected function setUp(): void
    {
        $this->tempDir = sys_get_temp_dir() . '/sentinel-autofix-test-' . uniqid('', true);
        mkdir($this->tempDir, 0755, true);
    }

    protected function tearDown(): void
    {
        $this->removeDirectory($this->tempDir);
    }

    public function testCategorizedDryRunUsesReadOnlyPreviewAndDoesNotChangeFile(): void
    {
        $file = $this->createFixableFixture();
        $before = hash_file('sha256', $file);

        $tester = new CommandTester(new AutofixCommand());
        $exitCode = $tester->execute([
            'path' => $file,
            '--dry-run' => true,
            '--categories' => 'formatting',
            '--force' => true,
        ]);

        $output = $tester->getDisplay();

        $this->assertSame(Command::SUCCESS, $exitCode, $output);
        $this->assertStringContainsString('Read-only PHPCS preview command:', $output);
        $this->assertStringContainsString('/phpcs', $output);
        $this->assertStringContainsString('Found 8 errors', $output);
        $this->assertStringNotContainsString('Running categorized PHP_CodeSniffer Beautifier', $output);
        $this->assertSame($before, hash_file('sha256', $file), 'Dry-run must not modify the target file.');
    }

    public function testDirectRiskLevelSelectionRunsThePreview(): void
    {
        $file = $this->createFixableFixture();
        $before = hash_file('sha256', $file);

        $tester = new CommandTester(new AutofixCommand());
        $exitCode = $tester->execute([
            'path' => $file,
            '--dry-run' => true,
            '--risk-level' => 'low',
            '--force' => true,
        ]);

        $output = $tester->getDisplay();

        $this->assertSame(Command::SUCCESS, $exitCode, $output);
        $this->assertStringNotContainsString('No valid categories', $output);
        $this->assertStringContainsString('Read-only PHPCS preview command:', $output);
        $this->assertStringContainsString('Found 8 errors', $output);
        $this->assertSame($before, hash_file('sha256', $file), 'Dry-run must not modify the target file.');
    }

    public function testInteractiveLowRiskSelectionRunsThePreview(): void
    {
        $file = $this->createFixableFixture();
        $before = hash_file('sha256', $file);

        $tester = new CommandTester(new AutofixCommand());
        $tester->setInputs(['0', 'yes']);
        $exitCode = $tester->execute([
            'path' => $file,
            '--dry-run' => true,
            '--interactive' => true,
            '--force' => true,
        ]);

        $output = $tester->getDisplay();

        $this->assertSame(Command::SUCCESS, $exitCode, $output);
        $this->assertStringContainsString('Read-only PHPCS preview command:', $output);
        $this->assertStringContainsString('Found 8 errors', $output);
        $this->assertSame($before, hash_file('sha256', $file), 'Dry-run must not modify the target file.');
    }

    public function testScopedWriteAndPreviewPreserveExcludedBytesAndInventory(): void
    {
        $project = $this->tempDir . '/project with space';
        mkdir($project);
        file_put_contents($project . '/composer.json', '{}');
        $paths = ['src/Eligible File.php', 'var/Excluded.php', 'tmp/Excluded.php',
            'src/nested/tmp/Excluded.php', 'src/generated/Excluded.php'];
        $fixture = dirname(__DIR__) . '/fixtures/fixable_autofix.php';
        foreach ($paths as $relative) {
            $path = $project . '/' . $relative;
            mkdir(dirname($path), 0700, true);
            copy($fixture, $path);
        }
        $outside = $this->tempDir . '/Outside.php';
        copy($fixture, $outside);
        symlink($outside, $project . '/src/Linked.php');

        $inventory = function (): array {
            $files = [];
            $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator(
                $this->tempDir,
                \FilesystemIterator::SKIP_DOTS
            ));
            foreach ($iterator as $file) {
                $path = $file->getPathname();
                $files[$path] = $file->isLink() ? readlink($path) : hash_file('sha256', $path);
            }
            ksort($files);
            return $files;
        };

        $initial = $inventory();
        $tester = new CommandTester(new AutofixCommand());
        $options = ['--categories' => 'formatting,brackets_braces', '--ignore' => 'src/generated/*', '--force' => true];
        $cwd = getcwd();
        chdir($project);
        try {
            self::assertSame(Command::SUCCESS, $tester->execute($options + ['path' => '.', '--dry-run' => true]));
            self::assertSame($initial, $inventory());
            self::assertSame(Command::INVALID, $tester->execute($options + ['path' => '.', '--standard' => 'Bogus']));
            self::assertSame(Command::FAILURE, $tester->execute($options + ['path' => 'src/Linked.php']));
            self::assertSame($initial, $inventory());
            self::assertSame(Command::SUCCESS, $tester->execute($options + ['path' => $project]), $tester->getDisplay());
        } finally {
            chdir($cwd);
        }

        $after = $inventory();
        self::assertSame(array_keys($initial), array_keys($after));
        self::assertSame([$project . '/src/Eligible File.php'], array_keys(array_diff_assoc($after, $initial)));
        self::assertStringContainsString(
            'Changed eligible files:',
            $tester->getDisplay()
        );
        self::assertStringContainsString($project . '/src/Eligible File.php (modified)', $tester->getDisplay());
    }

    public function testPartialMutationIsReportedAndUncertainStateIsExplicit(): void
    {
        $file = $this->createFixableFixture();
        $file = (string) realpath($file);
        $command = new AutofixCommand();
        $scope = new \Sentinel\Utils\AutofixScope((string) realpath($this->tempDir), $file, null);
        $eligible = $scope->snapshot();

        $scopeProperty = new \ReflectionProperty(AutofixCommand::class, 'scope');
        $scopeProperty->setValue($command, $scope);
        $eligibleProperty = new \ReflectionProperty(AutofixCommand::class, 'eligibleFiles');
        $eligibleProperty->setValue($command, $eligible);
        $method = new \ReflectionMethod(AutofixCommand::class, 'reportChangedFiles');
        $method->setAccessible(true);

        file_put_contents($file, "\n// partial write\n", FILE_APPEND);
        $output = new \Symfony\Component\Console\Output\BufferedOutput();
        $input = new \Symfony\Component\Console\Input\ArrayInput([]);
        $io = new \Symfony\Component\Console\Style\SymfonyStyle($input, $output);

        $changed = $method->invoke($command, $io, 'partial test');
        self::assertSame([$file => 'modified'], $changed);
        self::assertStringContainsString('Changed eligible files:', $output->fetch());

        unlink($file);
        symlink($this->tempDir . '/missing-target.php', $file);
        $changed = $method->invoke($command, $io, 'uncertain test');
        self::assertNull($changed);
        self::assertStringContainsString('Unable to establish the final file state', $output->fetch());
        unlink($file);
    }

    public function testNonComposerProjectUsesProjectRootForRelativeIgnores(): void
    {
        $project = $this->tempDir . '/project without composer';
        mkdir($project . '/src/generated', 0700, true);
        mkdir($project . '/var', 0700, true);
        $fixture = dirname(__DIR__) . '/fixtures/fixable_autofix.php';
        copy($fixture, $project . '/src/Eligible.php');
        copy($fixture, $project . '/src/generated/Excluded.php');
        copy($fixture, $project . '/var/Excluded.php');
        $initial = $this->harvestHashes($this->tempDir);

        $tester = new CommandTester(new AutofixCommand());
        $cwd = getcwd();
        chdir($project);
        try {
            $exit = $tester->execute([
                'path' => 'src',
                '--categories' => 'formatting',
                '--ignore' => 'src/generated/*',
                '--force' => true,
            ]);
        } finally {
            chdir($cwd);
        }

        self::assertSame(Command::SUCCESS, $exit, $tester->getDisplay());
        $after = $this->harvestHashes($this->tempDir);
        self::assertSame(array_keys($initial), array_keys($after));
        self::assertSame(
            [$project . '/src/Eligible.php'],
            array_keys(array_diff_assoc($after, $initial))
        );
        self::assertSame($initial[$project . '/src/generated/Excluded.php'], $after[$project . '/src/generated/Excluded.php']);
        self::assertSame($initial[$project . '/var/Excluded.php'], $after[$project . '/var/Excluded.php']);
    }

    public function testAbsoluteTargetFromAnotherDirectoryKeepsDocumentedRoot(): void
    {
        $project = $this->tempDir . '/absolute target';
        mkdir($project . '/nested/excluded', 0700, true);
        $fixture = dirname(__DIR__) . '/fixtures/fixable_autofix.php';
        copy($fixture, $project . '/nested/Eligible.php');
        copy($fixture, $project . '/nested/excluded/Excluded.php');
        $initial = $this->harvestHashes($this->tempDir);

        $tester = new CommandTester(new AutofixCommand());
        $cwd = getcwd();
        $otherDir = sys_get_temp_dir() . '/sentinel-other-cwd-' . uniqid('', true);
        mkdir($otherDir, 0700, true);
        chdir($otherDir);
        try {
            $exit = $tester->execute([
                'path' => $project,
                '--categories' => 'formatting',
                '--ignore' => 'nested/excluded/*',
                '--force' => true,
            ]);
        } finally {
            chdir($cwd);
            rmdir($otherDir);
        }

        self::assertSame(Command::SUCCESS, $exit, $tester->getDisplay());
        $after = $this->harvestHashes($this->tempDir);
        self::assertSame(array_keys($initial), array_keys($after));
        self::assertSame(
            [$project . '/nested/Eligible.php'],
            array_keys(array_diff_assoc($after, $initial))
        );
    }

    public function testSingleFileTargetCanBeExplicitlyExcluded(): void
    {
        $project = $this->tempDir . '/single file project';
        mkdir($project . '/src', 0700, true);
        $fixture = dirname(__DIR__) . '/fixtures/fixable_autofix.php';
        copy($fixture, $project . '/src/Excluded.php');
        $before = hash_file('sha256', $project . '/src/Excluded.php');

        $tester = new CommandTester(new AutofixCommand());
        $cwd = getcwd();
        chdir($project);
        try {
            $exit = $tester->execute([
                'path' => 'src/Excluded.php',
                '--categories' => 'formatting',
                '--ignore' => 'src/Excluded.php',
                '--force' => true,
            ]);
        } finally {
            chdir($cwd);
        }

        self::assertSame(Command::SUCCESS, $exit, $tester->getDisplay());
        self::assertStringContainsString('No eligible files', $tester->getDisplay());
        self::assertSame($before, hash_file('sha256', $project . '/src/Excluded.php'));
    }

    /**
     * @return array<string, string>
     */
    private function harvestHashes(string $directory): array
    {
        $hashes = [];
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($directory, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($iterator as $file) {
            if ($file->isFile() && !$file->isLink()) {
                $path = $file->getPathname();
                $hashes[$path] = (string) hash_file('sha256', $path);
            }
        }
        ksort($hashes);
        return $hashes;
    }

    public function testHardLinkedTargetIsRejectedWithoutChangingEitherPath(): void
    {
        $file = $this->createFixableFixture();
        $alias = $this->tempDir . '/Alias.php';
        self::assertTrue(link($file, $alias));
        $before = hash_file('sha256', $file);
        $tester = new CommandTester(new AutofixCommand());
        self::assertSame(Command::FAILURE, $tester->execute([
            'path' => $alias, '--risk-level' => 'low', '--force' => true,
        ]));
        self::assertSame($before, hash_file('sha256', $file));
        self::assertSame($before, hash_file('sha256', $alias));
    }

    /**
     * @dataProvider invalidTimeoutProvider
     */
    public function testInvalidTimeoutIsRejectedBeforeAnyWrite(string $timeout): void
    {
        $file = $this->createFixableFixture();
        $before = hash_file('sha256', $file);
        $tester = new CommandTester(new AutofixCommand());
        $exit = $tester->execute([
            'path' => $file,
            '--timeout' => $timeout,
            '--risk-level' => 'low',
            '--force' => true,
        ]);

        self::assertSame(Command::INVALID, $exit, $tester->getDisplay());
        self::assertStringContainsString('Timeout must be a whole number between 1 and 3600', $tester->getDisplay());
        self::assertSame($before, hash_file('sha256', $file));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function invalidTimeoutProvider(): array
    {
        return [
            'nonnumeric' => ['abc'],
            'negative' => ['-1'],
            'zero' => ['0'],
            'fractional' => ['1.5'],
            'overflow' => ['999999999999999999999999999999999999'],
            'unreasonably large' => ['3601'],
        ];
    }

    /**
     * @dataProvider hiddenExclusionProvider
     */
    public function testHiddenDirectoryExclusionAppliesToPreviewAndWrite(
        string $ignore,
        bool $composerProject,
        bool $absoluteTarget
    ): void {
        $project = $this->tempDir . '/hidden exclusion ' . md5($ignore . (string) $composerProject);
        $hidden = $ignore === 'src/generated/*' ? 'src/generated' : '.generated';
        mkdir($project . '/src', 0700, true);
        mkdir($project . '/' . $hidden, 0700, true);
        if ($composerProject) {
            file_put_contents($project . '/composer.json', '{}');
        }
        $fixture = dirname(__DIR__) . '/fixtures/fixable_autofix.php';
        copy($fixture, $project . '/src/Eligible.php');
        copy($fixture, $project . '/' . $hidden . '/Excluded.php');
        $excluded = $project . '/' . $hidden . '/Excluded.php';
        $excludedHash = hash_file('sha256', $excluded);
        $eligible = $project . '/src/Eligible.php';
        $eligibleHash = hash_file('sha256', $eligible);
        $target = $absoluteTarget ? $project : '.';

        $tester = new CommandTester(new AutofixCommand());
        $cwd = getcwd();
        chdir($project);
        try {
            $preview = $tester->execute([
                'path' => $target,
                '--categories' => 'formatting',
                '--ignore' => $ignore,
                '--dry-run' => true,
                '--force' => true,
            ]);
            self::assertSame(Command::SUCCESS, $preview, $tester->getDisplay());
            self::assertSame($excludedHash, hash_file('sha256', $excluded));
            self::assertSame($eligibleHash, hash_file('sha256', $eligible));

            $write = $tester->execute([
                'path' => $target,
                '--categories' => 'formatting',
                '--ignore' => $ignore,
                '--force' => true,
            ]);
        } finally {
            chdir($cwd);
        }

        self::assertSame(Command::SUCCESS, $write, $tester->getDisplay());
        self::assertSame($excludedHash, hash_file('sha256', $excluded), 'Excluded hidden file changed.');
        self::assertNotSame($eligibleHash, hash_file('sha256', $eligible), 'Eligible file was not fixed.');
    }

    /**
     * @return array<string, array{0: string, 1: bool, 2: bool}>
     */
    public static function hiddenExclusionProvider(): array
    {
        return [
            'hidden relative, composer' => ['.generated/*', true, false],
            'explicit dot-slash hidden, non-composer' => ['./.generated/*', false, false],
            'existing generated pattern, absolute composer' => ['src/generated/*', true, true],
            'hidden absolute non-composer' => ['.generated/*', false, true],
        ];
    }

    public function testIgnorePatternWithParentTraversalIsRejectedBeforeWrite(): void
    {
        $file = $this->createFixableFixture();
        $before = hash_file('sha256', $file);
        $tester = new CommandTester(new AutofixCommand());
        $exit = $tester->execute([
            'path' => $file,
            '--ignore' => '../outside/*',
            '--risk-level' => 'low',
            '--force' => true,
        ]);

        self::assertSame(Command::FAILURE, $exit, $tester->getDisplay());
        self::assertStringContainsString('parent-directory traversal', $tester->getDisplay());
        self::assertSame($before, hash_file('sha256', $file));
    }

    public function testOutputLimitAfterPartialChangeReturnsControlledFailure(): void
    {
        $file = (string) realpath($this->createFixableFixture());
        $command = new class ($file) extends AutofixCommand {
            private int $calls = 0;

            public function __construct(private readonly string $fixture)
            {
                parent::__construct();
            }

            protected function createScopedProcess(string $tool, array $options, array $args = []): \Symfony\Component\Process\Process
            {
                $this->calls++;
                if ($this->calls === 1) {
                    return parent::createScopedProcess($tool, $options, $args);
                }

                $code = 'file_put_contents(' . var_export($this->fixture, true)
                    . ', "\n// partial write\n", FILE_APPEND);'
                    . ' echo str_repeat("x", 17 * 1024 * 1024);';
                return new \Symfony\Component\Process\Process(
                    [PHP_BINARY, '-r', $code],
                    dirname($this->fixture),
                    null,
                    null,
                    $options['timeout']
                );
            }
        };

        $tester = new CommandTester($command);
        $exit = $tester->execute([
            'path' => $file,
            '--categories' => 'formatting',
            '--force' => true,
        ]);
        $output = $tester->getDisplay();
        $normalized = preg_replace('/\s+/', ' ', $output) ?? $output;

        self::assertSame(Command::FAILURE, $exit, $output);
        self::assertStringContainsString('Analyzer output exceeded 16 MiB', $output);
        self::assertStringContainsString('Changed eligible files:', $output);
        self::assertStringContainsString($file . ' (modified)', $output);
        self::assertStringContainsString(
            'Review the Git diff and run project tests before retrying',
            $normalized
        );
        self::assertStringNotContainsString('PHPCBF completed its selected fixes', $output);
        self::assertStringNotContainsString('Fatal error', $output);
        self::assertStringContainsString('// partial write', (string) file_get_contents($file));
    }

    private function createFixableFixture(): string
    {
        $file = $this->tempDir . '/Fixable.php';
        copy(dirname(__DIR__) . '/fixtures/fixable_autofix.php', $file);

        return $file;
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }

        foreach (array_diff(scandir($dir) ?: [], ['.', '..']) as $entry) {
            $path = $dir . '/' . $entry;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }

        rmdir($dir);
    }
}

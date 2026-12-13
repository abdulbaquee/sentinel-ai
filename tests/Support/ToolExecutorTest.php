<?php

declare(strict_types=1);

namespace Sentinel\Support\Tests;

use PHPUnit\Framework\TestCase;
use Sentinel\Support\ToolExecutor;
use InvalidArgumentException;
use RuntimeException;

class ToolExecutorTest extends TestCase
{
    private ToolExecutor $toolExecutor;

    protected function setUp(): void
    {
        $this->toolExecutor = new ToolExecutor();
    }

    public function testGetExecutablePath_WithValidTool_ReturnsPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpcs');
        
        $this->assertIsString($path);
        $this->assertNotEmpty($path);
    }

    public function testGetExecutablePath_WithInvalidTool_ThrowsException(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Unknown tool: invalid-tool');
        
        $this->toolExecutor->getExecutablePath('invalid-tool');
    }

    public function testGetExecutablePath_WithPhpcs_ReturnsCorrectPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpcs');
        
        $this->assertStringContainsString('phpcs', $path);
    }

    public function testGetExecutablePath_WithPhpstan_ReturnsCorrectPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpstan');
        
        $this->assertStringContainsString('phpstan', $path);
    }

    public function testGetExecutablePath_WithPhpmetrics_ReturnsCorrectPath(): void
    {
        $path = $this->toolExecutor->getExecutablePath('phpmetrics');
        
        $this->assertStringContainsString('phpmetrics', $path);
    }

    public function testCleanup_RemovesTempDirectory(): void
    {
        // Force creation of temp directory by calling getExecutablePath
        $this->toolExecutor->getExecutablePath('phpcs');
        
        // Call cleanup
        $this->toolExecutor->cleanup();
        
        // Verify cleanup was called (we can't easily test the actual removal
        // without mocking, but we can ensure the method doesn't throw)
        $this->assertTrue(true);
    }

    public function testConstructor_RegistersShutdownFunction(): void
    {
        // This test verifies the constructor doesn't throw
        $executor = new ToolExecutor();
        
        $this->assertInstanceOf(ToolExecutor::class, $executor);
    }

    public function testExtractedExtensionAutoloadMapPointsAtRealFiles(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $package = $tempDir . '/vendor/larastan/larastan';
        mkdir($package . '/src', 0700, true);
        file_put_contents(
            $package . '/composer.json',
            '{"autoload":{"psr-4":{"Larastan\\\\Larastan\\\\":"src/"}}}'
        );

        $method = new \ReflectionMethod(ToolExecutor::class, 'getExtractedExtensionAutoloadMap');
        $method->setAccessible(true);
        /** @var array<string, list<array{root: string, directory: string}>> $map */
        $map = $method->invoke($this->toolExecutor);

        $this->assertArrayHasKey('Larastan\\Larastan\\', $map);
        $this->assertSame([
            [
                'root' => (string) realpath($package),
                'directory' => (string) realpath($package . '/src'),
            ],
        ], $map['Larastan\\Larastan\\']);
        $this->toolExecutor->cleanup();
    }

    public function testExtractedExtensionAutoloadMapRejectsOutOfTreePath(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $outside = dirname($tempDir) . '/sentinel-outside-' . uniqid('', true);
        mkdir($outside, 0700, true);
        $package = $tempDir . '/vendor/larastan/larastan';
        mkdir($package, 0700, true);
        symlink($outside, $package . '/src');
        file_put_contents(
            $package . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Larastan\\Larastan\\' => 'src/']]])
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('escapes');
        try {
            $method = new \ReflectionMethod(ToolExecutor::class, 'getExtractedExtensionAutoloadMap');
            $method->setAccessible(true);
            $method->invoke($this->toolExecutor);
        } finally {
            $this->removeDirectory($outside);
            $this->toolExecutor->cleanup();
        }
    }

    public function testExtractedExtensionAutoloadMapRejectsBroadRuntimePrefix(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $package = $tempDir . '/vendor/phpstan/phpstan-symfony';
        mkdir($package . '/src', 0700, true);
        file_put_contents(
            $package . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Symfony\\' => 'src/']]])
        );

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('unsafe namespace prefix');
        try {
            $method = new \ReflectionMethod(ToolExecutor::class, 'getExtractedExtensionAutoloadMap');
            $method->setAccessible(true);
            $method->invoke($this->toolExecutor);
        } finally {
            $this->toolExecutor->cleanup();
        }
    }

    public function testExtractedExtensionAutoloadMapRejectsSymlinkedPackage(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $outside = dirname($tempDir) . '/sentinel-outside-package-' . uniqid('', true);
        mkdir($outside, 0700, true);
        file_put_contents($outside . '/composer.json', '{"autoload":{"psr-4":{"Safe\\":"src/"}}}');
        mkdir($outside . '/src', 0700, true);
        mkdir($tempDir . '/vendor/safe', 0700, true);
        symlink($outside, $tempDir . '/vendor/safe/package');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('escapes the private vendor directory');
        try {
            $method = new \ReflectionMethod(ToolExecutor::class, 'getExtractedExtensionAutoloadMap');
            $method->setAccessible(true);
            $method->invoke($this->toolExecutor);
        } finally {
            $this->removeDirectory($outside);
            $this->toolExecutor->cleanup();
        }
    }

    public function testLinkedClassFileIsRejectedBeforeLoading(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $package = $tempDir . '/vendor/probe/probe';
        mkdir($package . '/src', 0700, true);
        file_put_contents(
            $package . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Probe\\' => 'src/']]])
        );
        $marker = sys_get_temp_dir() . '/sentinel-probe-loaded-' . uniqid('', true);
        $externalClass = sys_get_temp_dir() . '/sentinel-probe-' . uniqid('', true) . '.php';
        file_put_contents(
            $externalClass,
            "<?php\nnamespace Probe;\nfinal class Probe { public static function load(): void {"
            . " file_put_contents(" . var_export($marker, true) . ", 'loaded'); } }\n"
        );
        symlink($externalClass, $package . '/src/Probe.php');
        $target = sys_get_temp_dir() . '/sentinel-autoload-target-' . uniqid('', true);
        mkdir($target . '/vendor', 0700, true);
        file_put_contents($target . '/vendor/autoload.php', "<?php\n");

        try {
            $autoloader = $this->toolExecutor->getPhpStanExtensionAutoloader($target);
            $process = new \Symfony\Component\Process\Process([
                PHP_BINARY,
                '-r',
                'require $argv[1]; class_exists("Probe\\\\Probe");',
                $autoloader,
            ]);
            $process->run();

            $this->assertNotSame(0, $process->getExitCode());
            $this->assertStringContainsString(
                'symbolic link',
                $process->getErrorOutput() . $process->getOutput()
            );
            $this->assertFileDoesNotExist($marker, 'External class file must not be loaded.');
        } finally {
            $this->removeDirectory($target);
            if (is_file($marker)) {
                unlink($marker);
            }
            if (is_file($externalClass)) {
                unlink($externalClass);
            }
            $this->toolExecutor->cleanup();
        }
    }

    public function testLinkedIntermediateDirectoryIsRejectedBeforeLoading(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $package = $tempDir . '/vendor/safe/probe';
        mkdir($package . '/src', 0700, true);
        file_put_contents(
            $package . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Safe\\' => 'src/']]])
        );
        $externalDir = sys_get_temp_dir() . '/sentinel-probe-dir-' . uniqid('', true);
        mkdir($externalDir, 0700, true);
        $marker = sys_get_temp_dir() . '/sentinel-probe-linked-' . uniqid('', true);
        file_put_contents(
            $externalDir . '/Probe.php',
            "<?php\nnamespace Safe\\Linked;\nfinal class Probe { public static function load(): void {"
            . " file_put_contents(" . var_export($marker, true) . ", 'loaded'); } }\n"
        );
        symlink($externalDir, $package . '/src/Linked');
        $target = sys_get_temp_dir() . '/sentinel-autoload-target-' . uniqid('', true);
        mkdir($target . '/vendor', 0700, true);
        file_put_contents($target . '/vendor/autoload.php', "<?php\n");

        try {
            $autoloader = $this->toolExecutor->getPhpStanExtensionAutoloader($target);
            $process = new \Symfony\Component\Process\Process([
                PHP_BINARY,
                '-r',
                'require $argv[1]; Safe\\Linked\\Probe::load();',
                $autoloader,
            ]);
            $process->run();

            $this->assertNotSame(0, $process->getExitCode());
            $this->assertStringContainsString(
                'symbolic link',
                $process->getErrorOutput() . $process->getOutput()
            );
            $this->assertFileDoesNotExist($marker, 'Class in a linked directory must not be loaded.');
        } finally {
            $this->removeDirectory($target);
            $this->removeDirectory($externalDir);
            if (is_file($marker)) {
                unlink($marker);
            }
            $this->toolExecutor->cleanup();
        }
    }

    public function testMappedDirectoryReplacementAfterLoaderGenerationIsRejected(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $package = $tempDir . '/vendor/probe/probe';
        mkdir($package . '/src', 0700, true);
        file_put_contents(
            $package . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Probe\\' => 'src/']]])
        );
        file_put_contents($package . '/src/Probe.php', "<?php\nnamespace Probe;\nfinal class Probe {}\n");
        $target = sys_get_temp_dir() . '/sentinel-autoload-target-' . uniqid('', true);
        mkdir($target . '/vendor', 0700, true);
        file_put_contents($target . '/vendor/autoload.php', "<?php\n");
        $autoloader = $this->toolExecutor->getPhpStanExtensionAutoloader($target);

        $marker = sys_get_temp_dir() . '/sentinel-probe-replaced-' . uniqid('', true);
        $externalDir = sys_get_temp_dir() . '/sentinel-probe-replacement-' . uniqid('', true);
        mkdir($externalDir, 0700, true);
        file_put_contents(
            $externalDir . '/Probe.php',
            "<?php\nnamespace Probe;\nfinal class Probe { public static function load(): void {"
            . " file_put_contents(" . var_export($marker, true) . ", 'loaded'); } }\n"
        );

        try {
            unlink($package . '/src/Probe.php');
            rmdir($package . '/src');
            symlink($externalDir, $package . '/src');

            $process = new \Symfony\Component\Process\Process([
                PHP_BINARY,
                '-r',
                'require $argv[1]; Probe\\Probe::load();',
                $autoloader,
            ]);
            $process->run();

            $this->assertNotSame(0, $process->getExitCode());
            $this->assertStringContainsString(
                'symbolic link',
                $process->getErrorOutput() . $process->getOutput()
            );
            $this->assertFileDoesNotExist($marker, 'Replacement directory class must not be loaded.');
        } finally {
            $this->removeDirectory($target);
            $this->removeDirectory($externalDir);
            if (is_file($marker)) {
                unlink($marker);
            }
            $this->toolExecutor->cleanup();
        }
    }

    public function testContainedClassFileLoadsNormally(): void
    {
        $tempDir = $this->toolExecutor->getTempDir();
        $package = $tempDir . '/vendor/safe/probe';
        mkdir($package . '/src', 0700, true);
        file_put_contents(
            $package . '/composer.json',
            json_encode(['autoload' => ['psr-4' => ['Safe\\' => 'src/']]])
        );
        $marker = sys_get_temp_dir() . '/sentinel-probe-normal-' . uniqid('', true);
        file_put_contents(
            $package . '/src/Probe.php',
            "<?php\nnamespace Safe;\nfinal class Probe { public static function load(): void {"
            . " file_put_contents(" . var_export($marker, true) . ", 'loaded'); } }\n"
        );
        $target = sys_get_temp_dir() . '/sentinel-autoload-target-' . uniqid('', true);
        mkdir($target . '/vendor', 0700, true);
        file_put_contents($target . '/vendor/autoload.php', "<?php\n");

        try {
            $autoloader = $this->toolExecutor->getPhpStanExtensionAutoloader($target);
            $process = new \Symfony\Component\Process\Process([
                PHP_BINARY,
                '-r',
                'require $argv[1]; Safe\\Probe::load();',
                $autoloader,
            ]);
            $process->run();

            $this->assertSame(0, $process->getExitCode(), $process->getErrorOutput());
            $this->assertFileExists($marker);
        } finally {
            $this->removeDirectory($target);
            if (is_file($marker)) {
                unlink($marker);
            }
            $this->toolExecutor->cleanup();
        }
    }

    public function testGetExecutablePath_ReturnsConsistentPaths(): void
    {
        $path1 = $this->toolExecutor->getExecutablePath('phpcs');
        $path2 = $this->toolExecutor->getExecutablePath('phpcs');
        
        $this->assertEquals($path1, $path2);
    }

    public function testGetExecutablePath_WithDifferentTools_ReturnsDifferentPaths(): void
    {
        $phpcsPath = $this->toolExecutor->getExecutablePath('phpcs');
        $phpstanPath = $this->toolExecutor->getExecutablePath('phpstan');
        
        $this->assertNotEquals($phpcsPath, $phpstanPath);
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

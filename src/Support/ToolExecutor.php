<?php

declare(strict_types=1);

namespace Sentinel\Support;

use InvalidArgumentException;
use Phar;
use RuntimeException;
use Sentinel\Utils\TempFileCleanupTrait;

class ToolExecutor
{
    use TempFileCleanupTrait;

    private const ENTRY_POINTS = [
        'phpcs' => 'vendor/squizlabs/php_codesniffer/bin/phpcs',
        'phpcbf' => 'vendor/squizlabs/php_codesniffer/bin/phpcbf',
        'phpstan' => 'vendor/phpstan/phpstan/phpstan.phar',
        'phpmetrics' => 'vendor/phpmetrics/phpmetrics/bin/phpmetrics',
    ];

    private ?string $tempDir = null;

    public function getExecutablePath(string $toolName): string
    {
        $entry = self::ENTRY_POINTS[$toolName] ?? throw new InvalidArgumentException("Unknown tool: {$toolName}");
        $archive = Phar::running(false);
        if ($archive === '') {
            $path = dirname(__DIR__, 2) . '/' . $entry;
            if (!is_file($path)) {
                throw new RuntimeException("Sentinel's installed {$toolName} executable is missing.");
            }
            return $path;
        }

        $root = 'phar://' . $archive;
        $archivedEntry = $root . '/' . $entry;
        if (!is_file($archivedEntry)) {
            throw new RuntimeException("Sentinel's package is missing {$toolName}.");
        }

        if ($toolName === 'phpstan') {
            return $this->extract($archivedEntry, 'phpstan.phar');
        }

        $wrapper = $this->getTempDir() . '/' . $toolName . '.php';
        if (!is_file($wrapper)) {
            $contents = "<?php\nrequire " . var_export($root . '/vendor/autoload.php', true)
                . ";\nrequire " . var_export($archivedEntry, true) . ";\n";
            if (file_put_contents($wrapper, $contents) !== strlen($contents)) {
                throw new RuntimeException("Could not write {$toolName} launcher.");
            }
        }
        return $wrapper;
    }

    public function getPhpStanConfig(): string
    {
        $archive = Phar::running(false);
        return $archive === ''
            ? dirname(__DIR__, 2) . '/config/phpstan.neon'
            : $this->extract('phar://' . $archive . '/config/phpstan.neon', 'phpstan.neon');
    }

    public function getPhpStanExtension(string $entry): string
    {
        if (preg_match('~^[a-z0-9_-]+/[a-z0-9_-]+/extension\.neon$~D', $entry) !== 1) {
            throw new InvalidArgumentException('Invalid bundled PHPStan extension path.');
        }
        if (Phar::running(false) === '') {
            $path = dirname(__DIR__, 2) . '/vendor/' . $entry;
            if (!is_file($path)) {
                throw new RuntimeException('Bundled PHPStan extension is missing.');
            }
            return $path;
        }

        $package = dirname($entry);
        $source = 'phar://' . Phar::running(false) . '/vendor/' . $package;
        $target = $this->getTempDir() . '/vendor/' . $package;
        if (!is_dir($target) && !mkdir($target, 0700, true)) {
            throw new RuntimeException('Could not create a private framework directory.');
        }
        $targetReal = realpath($target);
        if ($targetReal === false) {
            throw new RuntimeException('Could not resolve the private framework directory.');
        }

        $files = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($source, \FilesystemIterator::SKIP_DOTS)
        );
        foreach ($files as $file) {
            $relative = substr($file->getPathname(), strlen($source) + 1);
            if (
                $relative === ''
                || preg_match('#(^|/)\.\.(/|$)#', $relative) === 1
                || str_starts_with($relative, '/')
            ) {
                throw new RuntimeException('Bundled framework entry has an unsafe path.');
            }
            $destination = $targetReal . '/' . $relative;
            $directory = dirname($destination);
            if (!is_dir($directory) && !mkdir($directory, 0700, true)) {
                throw new RuntimeException('Could not create a private framework directory.');
            }
            $directoryReal = realpath($directory);
            if ($directoryReal === false || !self::pathWithin($directoryReal, $targetReal)) {
                throw new RuntimeException('Bundled framework entry escapes its package directory.');
            }
            if ($file->isLink() || !copy($file->getPathname(), $destination)) {
                throw new RuntimeException('Could not extract a bundled framework file.');
            }
            $destinationReal = realpath($destination);
            if ($destinationReal === false || !self::pathWithin($destinationReal, $targetReal)) {
                throw new RuntimeException('Bundled framework file resolves outside its package directory.');
            }
        }
        return $targetReal . '/extension.neon';
    }

    public function getPhpStanExtensionAutoloader(?string $targetProjectRoot = null): string
    {
        $archive = Phar::running(false);
        $targetAutoload = $targetProjectRoot !== null
            && is_file($targetProjectRoot . '/vendor/autoload.php')
            && !is_link($targetProjectRoot . '/vendor/autoload.php')
                ? $targetProjectRoot . '/vendor/autoload.php'
                : null;

        if ($archive === '' && $targetAutoload === null) {
            return dirname(__DIR__, 2) . '/vendor/autoload.php';
        }

        $path = $this->getTempDir() . '/framework-autoload.php';
        $content = "<?php\n";
        if ($archive !== '') {
            $content .= "require_once " . var_export('phar://' . $archive . '/vendor/autoload.php', true) . ";\n";
        } else {
            $content .= "require_once " . var_export(dirname(__DIR__, 2) . '/vendor/autoload.php', true) . ";\n";
        }
        if ($targetAutoload !== null) {
            $content .= "require_once " . var_export($targetAutoload, true) . ";\n";
        }
        $map = $this->getExtractedExtensionAutoloadMap();
        if ($map !== []) {
            $content .= '$map = ' . var_export($map, true) . ";\n"
                . <<<'PHP'
spl_autoload_register(static function (string $class) use ($map): void {
    foreach ($map as $prefix => $entries) {
        if (!str_starts_with($class, $prefix)) {
            continue;
        }
        $classPath = str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if ($classPath === '.php' || preg_match('#(^|/)\.\.(/|$)#', $classPath) === 1) {
            throw new RuntimeException('Unsafe framework class path: ' . $classPath);
        }
        foreach ($entries as $entry) {
            if (
                !is_array($entry)
                || !is_string($entry['root'] ?? null)
                || !is_string($entry['directory'] ?? null)
            ) {
                throw new RuntimeException('Framework autoload map has an invalid entry.');
            }
            $packageRoot = $entry['root'];
            $directory = $entry['directory'];

            // The canonical package root and mapped directory captured during
            // extraction are the immutable trust boundary. Resolving them again
            // must not redefine that boundary.
            if (is_link($packageRoot) || is_link($directory)) {
                throw new RuntimeException('Framework autoload path must not be a symbolic link.');
            }
            $rootReal = realpath($packageRoot);
            $directoryReal = realpath($directory);
            if (
                $rootReal === false
                || $directoryReal === false
                || $rootReal !== $packageRoot
                || $directoryReal !== $directory
            ) {
                throw new RuntimeException('Framework autoload path changed after validation.');
            }
            if (
                $directory !== $packageRoot
                && !str_starts_with($directory, $packageRoot . DIRECTORY_SEPARATOR)
            ) {
                throw new RuntimeException('Framework mapped directory escapes its approved package root.');
            }

            $current = $directory;
            foreach (explode('/', dirname($classPath)) as $part) {
                if ($part === '' || $part === '.') {
                    continue;
                }
                $current .= '/' . $part;
                if (is_link($current)) {
                    throw new RuntimeException('Framework class path traverses a symbolic link.');
                }
            }
            $file = $directory . '/' . $classPath;
            if (is_link($file)) {
                throw new RuntimeException('Framework class file must not be a symbolic link.');
            }
            if (!is_file($file)) {
                continue;
            }
            $fileReal = realpath($file);
            if ($fileReal === false || !str_starts_with($fileReal, $directory . DIRECTORY_SEPARATOR)) {
                throw new RuntimeException('Framework class file escapes its approved package directory.');
            }
            require $fileReal;
            return;
        }
    }
}, true, true);
PHP;
        }
        if (file_put_contents($path, $content) !== strlen($content)) {
            throw new RuntimeException('Could not write the framework autoload entry point.');
        }
        return $path;
    }

    /**
     * Map extracted framework extension namespaces onto real files outside the PHAR.
     *
     * Framework extensions resolve stubs and resources from __DIR__. Classes
     * loaded from phar:// would make realpath() fail, so the extracted copies
     * must take precedence over the archive autoloader.
     *
     * @return array<string, list<array{root: string, directory: string}>>
     */
    private function getExtractedExtensionAutoloadMap(): array
    {
        $map = [];
        $vendorRoot = realpath($this->getTempDir() . '/vendor');
        if ($vendorRoot === false) {
            return [];
        }

        $files = glob($vendorRoot . '/*/*/composer.json') ?: [];
        foreach ($files as $composerFile) {
            $packageDir = realpath(dirname($composerFile));
            $composerReal = realpath($composerFile);
            if (
                $packageDir === false
                || $composerReal === false
                || !self::pathWithin($packageDir, $vendorRoot)
                || !self::pathWithin($composerReal, $packageDir)
            ) {
                throw new RuntimeException('Extracted framework metadata escapes the private vendor directory.');
            }

            $contents = @file_get_contents($composerReal);
            if ($contents === false) {
                continue;
            }
            $config = json_decode($contents, true);
            $psr4 = is_array($config) ? ($config['autoload']['psr-4'] ?? []) : [];
            if (!is_array($psr4)) {
                continue;
            }
            foreach ($psr4 as $prefix => $paths) {
                if (!is_string($prefix) || !self::isSafeNamespacePrefix($prefix)) {
                    throw new RuntimeException('Extracted framework has an unsafe namespace prefix.');
                }
                foreach ((array) $paths as $relative) {
                    if (!is_string($relative) || !self::isSafeRelativePath($relative)) {
                        throw new RuntimeException('Extracted framework has an unsafe autoload path.');
                    }
                    $directory = realpath($packageDir . '/' . ltrim($relative, '/'));
                    if (
                        $directory === false
                        || !is_dir($directory)
                        || !self::pathWithin($directory, $packageDir)
                    ) {
                        throw new RuntimeException('Extracted framework autoload path escapes its package.');
                    }
                    $map[$prefix][] = [
                        'root' => $packageDir,
                        'directory' => $directory,
                    ];
                }
            }
        }
        uksort($map, static fn (string $a, string $b): int => strlen($b) <=> strlen($a));

        return $map;
    }

    private static function isSafeNamespacePrefix(string $prefix): bool
    {
        if (
            preg_match('/^[A-Za-z_][A-Za-z0-9_]*(?:\\\\[A-Za-z_][A-Za-z0-9_]*)*\\\\$/D', $prefix) !== 1
            || strlen($prefix) < 4
        ) {
            return false;
        }

        return !in_array($prefix, [
            'Illuminate\\',
            'Symfony\\',
            'Psr\\',
            'React\\',
            'Composer\\',
            'Doctrine\\',
            'Monolog\\',
            'Sentinel\\',
        ], true);
    }

    private static function isSafeRelativePath(string $path): bool
    {
        return $path !== ''
            && str_starts_with($path, '/') === false
            && preg_match('#(^|/)\.\.(/|$)#', $path) !== 1;
    }

    private static function pathWithin(string $path, string $root): bool
    {
        $root = rtrim($root, DIRECTORY_SEPARATOR);
        return $path === $root || str_starts_with($path, $root . DIRECTORY_SEPARATOR);
    }

    public function getTempDir(): string
    {
        if ($this->tempDir === null) {
            $this->tempDir = $this->createSecureTempDirectory('sentinel-tool');
            register_shutdown_function([$this, 'cleanup']);
        }
        return $this->tempDir;
    }

    public function cleanup(): void
    {
        if ($this->tempDir !== null) {
            $this->cleanupTempDirectory($this->tempDir);
            $this->tempDir = null;
        }
    }

    private function extract(string $source, string $name): string
    {
        $path = $this->getTempDir() . '/' . $name;
        if (!is_file($path) && !copy($source, $path)) {
            throw new RuntimeException("Could not extract {$name} from Sentinel's package.");
        }
        return $path;
    }
}

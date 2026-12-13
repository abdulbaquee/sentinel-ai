<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use FilesystemIterator;
use RecursiveCallbackFilterIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use SplFileInfo;

final class AutofixScope
{
    private const EXCLUDED_DIRECTORIES = [
        'vendor', 'var', 'node_modules', '.git', 'storage', 'cache', 'tmp', 'temp',
        'build', 'dist', 'coverage', '.phpunit.cache',
    ];

    /** @var list<string> */
    private array $ignorePatterns;

    public function __construct(
        private readonly string $root,
        private readonly string $target,
        ?string $ignore
    ) {
        $patterns = [];
        foreach (array_map('trim', explode(',', $ignore ?? '')) as $pattern) {
            if ($pattern === '') {
                continue;
            }
            $patterns[] = IgnorePatternNormalizer::normalize($pattern);
        }
        $this->ignorePatterns = $patterns;
    }

    public static function rejectLinkedTarget(string $path): void
    {
        for ($component = rtrim($path, '/\\'); $component !== dirname($component); $component = dirname($component)) {
            clearstatcache(true, $component);
            if (!is_link($component)) {
                continue;
            }

            // macOS exposes its system temporary directories through these aliases.
            if (
                PHP_OS_FAMILY === 'Darwin'
                && in_array($component, ['/tmp', '/var'], true)
                && realpath($component) === '/private' . $component
            ) {
                continue;
            }
            throw new RuntimeException('Auto-fix target traverses a symbolic link: ' . $component);
        }
    }

    /** @return array<string, string> Canonical paths and their SHA-256 hashes. */
    public function snapshot(): array
    {
        clearstatcache(true);
        if (realpath($this->target) !== $this->target || realpath($this->root) !== $this->root) {
            throw new RuntimeException('Auto-fix project or target moved or became a symbolic link.');
        }

        $iterator = is_file($this->target)
            ? [new SplFileInfo($this->target)]
            : new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
                new RecursiveDirectoryIterator($this->target, FilesystemIterator::SKIP_DOTS),
                fn (SplFileInfo $entry): bool => !$entry->isLink() && !$this->isExcluded($entry->getPathname())
            ));

        $files = [];
        foreach ($iterator as $entry) {
            $path = $entry->getPathname();
            if ($entry->isLink() || !$entry->isFile() || $this->isExcluded($path)) {
                continue;
            }
            if (!in_array(strtolower($entry->getExtension()), ['php', 'inc', 'js', 'css'], true)) {
                continue;
            }
            $stat = lstat($path);
            if (realpath($path) !== $path || $stat === false || $stat['nlink'] !== 1) {
                throw new RuntimeException('Auto-fix encountered a linked or moved file: ' . $path);
            }
            $hash = hash_file('sha256', $path);
            if ($hash === false) {
                throw new RuntimeException('Unable to read eligible file: ' . $path);
            }
            $files[$path] = $hash;
        }
        ksort($files);
        return $files;
    }

    private function isExcluded(string $path): bool
    {
        $prefix = rtrim($this->root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($path, $prefix)) {
            throw new RuntimeException('Auto-fix path is outside its project root: ' . $path);
        }
        $relative = str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($prefix)));
        if (array_intersect(explode('/', $relative), self::EXCLUDED_DIRECTORIES) !== []) {
            return true;
        }

        $normalizedPath = str_replace(DIRECTORY_SEPARATOR, '/', $path);
        foreach ($this->ignorePatterns as $pattern) {
            if (IgnorePatternNormalizer::isAbsolute($pattern)) {
                if (fnmatch($pattern, $normalizedPath)) {
                    return true;
                }
                continue;
            }

            if (fnmatch($pattern, $relative)) {
                return true;
            }
        }
        return false;
    }
}

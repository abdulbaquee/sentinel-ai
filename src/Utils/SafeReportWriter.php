<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use RuntimeException;

/**
 * Best-effort report writer that rejects linked path components and performs
 * atomic replacement. This is not claimed to be race-free against a hostile
 * process that actively swaps filesystem entries during the write.
 */
final class SafeReportWriter
{
    public static function write(string $path, string $contents, ?string $boundary = null): void
    {
        $absolute = self::absolutePath($path);
        $directory = self::ensureDirectory(dirname($absolute), $boundary);
        $target = $directory . DIRECTORY_SEPARATOR . basename($absolute);

        self::assertRegularDestination($target);

        $temp = $directory . DIRECTORY_SEPARATOR . '.sentinel-report-' . bin2hex(random_bytes(12)) . '.tmp';
        $handle = @fopen($temp, 'x');
        if ($handle === false) {
            throw new RuntimeException('Unable to create a temporary report file in ' . $directory);
        }

        try {
            $written = 0;
            $length = strlen($contents);
            while ($written < $length) {
                $result = fwrite($handle, substr($contents, $written));
                if ($result === false || $result === 0) {
                    throw new RuntimeException('Unable to write the report file.');
                }
                $written += $result;
            }
            fflush($handle);
        } finally {
            fclose($handle);
        }

        @chmod($temp, 0644);

        try {
            self::assertRegularDestination($target);
            if (!@rename($temp, $target)) {
                throw new RuntimeException('Unable to atomically replace the report file: ' . $target);
            }
        } catch (\Throwable $error) {
            if (is_file($temp) && !is_link($temp)) {
                @unlink($temp);
            }
            throw $error;
        }
    }

    public static function writeFromFile(string $source, string $path, ?string $boundary = null): void
    {
        if (is_link($source) || !is_file($source)) {
            throw new RuntimeException('Report source file is unavailable: ' . $source);
        }
        $contents = file_get_contents($source);
        if ($contents === false) {
            throw new RuntimeException('Unable to read report source file: ' . $source);
        }
        self::write($path, $contents, $boundary);
    }

    private static function ensureDirectory(string $directory, ?string $boundary): string
    {
        $boundaryReal = null;
        if ($boundary !== null) {
            $boundaryReal = realpath($boundary);
            if ($boundaryReal === false || !is_dir($boundaryReal)) {
                throw new RuntimeException('Report boundary is unavailable: ' . $boundary);
            }
        }

        $directory = rtrim($directory, DIRECTORY_SEPARATOR);
        $root = self::rootPrefix($directory);
        $relative = substr($directory, strlen($root));
        $current = $root;

        $parts = array_filter(
            explode(DIRECTORY_SEPARATOR, $relative),
            static fn (string $part): bool => $part !== ''
        );
        foreach ($parts as $part) {
            if ($part === '.' || $part === '..') {
                throw new RuntimeException('Report path contains an unsafe component.');
            }

            $next = $current . $part;
            clearstatcache(true, $next);

            if (is_link($next)) {
                if (!self::isAllowedPlatformAlias($next)) {
                    throw new RuntimeException('Report path traverses a symbolic link: ' . $next);
                }
                $canonical = realpath($next);
                if ($canonical === false) {
                    throw new RuntimeException('Report path contains an unresolved symbolic link.');
                }
                $current = rtrim($canonical, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            } elseif (file_exists($next)) {
                if (!is_dir($next)) {
                    throw new RuntimeException('Report path component is not a directory: ' . $next);
                }
                $canonical = realpath($next);
                if ($canonical === false) {
                    throw new RuntimeException('Unable to resolve report directory: ' . $next);
                }
                $current = rtrim($canonical, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            } else {
                if (!@mkdir($next, 0755) && !is_dir($next)) {
                    throw new RuntimeException('Unable to create report directory: ' . $next);
                }
                $canonical = realpath($next);
                if ($canonical === false) {
                    throw new RuntimeException('Unable to resolve created report directory: ' . $next);
                }
                $current = rtrim($canonical, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
            }

            if (
                $boundaryReal !== null
                && !ProjectRootResolver::isWithin(rtrim($current, DIRECTORY_SEPARATOR), $boundaryReal)
                && !ProjectRootResolver::isWithin($boundaryReal, rtrim($current, DIRECTORY_SEPARATOR))
            ) {
                throw new RuntimeException('Report destination escapes its output boundary.');
            }
        }

        $resolved = rtrim($current, DIRECTORY_SEPARATOR);
        if (!is_dir($resolved)) {
            throw new RuntimeException('Report destination directory is unavailable.');
        }
        if ($boundaryReal !== null && !ProjectRootResolver::isWithin($resolved, $boundaryReal)) {
            throw new RuntimeException('Report destination escapes its output boundary.');
        }

        return $resolved;
    }

    private static function assertRegularDestination(string $target): void
    {
        clearstatcache(true, $target);
        if (is_link($target)) {
            throw new RuntimeException('Report destination must not be a symbolic link: ' . $target);
        }
        if (!file_exists($target)) {
            return;
        }
        if (!is_file($target)) {
            throw new RuntimeException('Report destination is not a regular file: ' . $target);
        }
        $stat = lstat($target);
        if ($stat === false || $stat['nlink'] !== 1) {
            throw new RuntimeException('Report destination must not be hard-linked: ' . $target);
        }
        if (realpath($target) !== $target) {
            throw new RuntimeException('Report destination resolves outside its directory.');
        }
    }

    private static function absolutePath(string $path): string
    {
        if ($path === '' || str_contains($path, "\0")) {
            throw new RuntimeException('Report destination is empty or contains a null byte.');
        }
        $path = str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
        if (!self::isAbsolute($path)) {
            $cwd = getcwd();
            if ($cwd === false) {
                throw new RuntimeException('Unable to resolve the report destination.');
            }
            $path = $cwd . DIRECTORY_SEPARATOR . $path;
        }

        $root = self::rootPrefix($path);
        $parts = [];
        foreach (explode(DIRECTORY_SEPARATOR, substr($path, strlen($root))) as $part) {
            if ($part === '' || $part === '.') {
                continue;
            }
            if ($part === '..') {
                array_pop($parts);
                continue;
            }
            $parts[] = $part;
        }

        return $root . implode(DIRECTORY_SEPARATOR, $parts);
    }

    private static function isAbsolute(string $path): bool
    {
        return str_starts_with($path, DIRECTORY_SEPARATOR)
            || preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1;
    }

    private static function rootPrefix(string $path): string
    {
        if (preg_match('/^[A-Za-z]:[\\\\\/]/', $path) === 1) {
            return strtoupper($path[0]) . ':' . DIRECTORY_SEPARATOR;
        }
        return DIRECTORY_SEPARATOR;
    }

    private static function isAllowedPlatformAlias(string $component): bool
    {
        if (PHP_OS_FAMILY !== 'Darwin' || !in_array($component, ['/tmp', '/var'], true)) {
            return false;
        }
        return realpath($component) === '/private' . $component;
    }
}

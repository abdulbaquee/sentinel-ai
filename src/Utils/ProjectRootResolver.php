<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use RuntimeException;

/**
 * Resolves one stable root for project-relative exclusions.
 *
 * Basis:
 * 1. nearest ancestor containing composer.json;
 * 2. otherwise the current working directory when the target is inside it;
 * 3. otherwise the analyzed directory, or the file's directory.
 */
final class ProjectRootResolver
{
    public static function resolve(string $target, ?string $cwd = null): string
    {
        $targetReal = realpath($target);
        if ($targetReal === false) {
            throw new RuntimeException('Analysis target does not exist: ' . $target);
        }

        $targetDir = is_dir($targetReal) ? $targetReal : dirname($targetReal);
        for ($candidate = $targetDir; $candidate !== dirname($candidate); $candidate = dirname($candidate)) {
            if (is_file($candidate . DIRECTORY_SEPARATOR . 'composer.json')) {
                return $candidate;
            }
        }

        $cwdReal = realpath($cwd ?? (getcwd() ?: '.'));
        if ($cwdReal !== false && self::isWithin($targetReal, $cwdReal)) {
            return $cwdReal;
        }

        return $targetDir;
    }

    public static function isWithin(string $path, string $root): bool
    {
        return $path === $root || str_starts_with($path, rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR);
    }

    public static function relativeTo(string $path, string $root): ?string
    {
        if (!self::isWithin($path, $root)) {
            return null;
        }

        $prefix = rtrim($root, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (str_starts_with($path, $prefix)) {
            return str_replace(DIRECTORY_SEPARATOR, '/', substr($path, strlen($prefix)));
        }

        return '.';
    }
}

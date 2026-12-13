<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use RuntimeException;

/**
 * Shared normalization for relative ignore patterns.
 *
 * Only an explicit "./" prefix is removed. Leading dots in hidden directory
 * names such as ".generated" are literal and must be preserved.
 */
final class IgnorePatternNormalizer
{
    public static function normalize(string $pattern): string
    {
        $pattern = trim(str_replace('\\', '/', $pattern));

        while (str_starts_with($pattern, './')) {
            $pattern = substr($pattern, 2);
        }

        if (preg_match('#(^|/)\.\.(/|$)#', $pattern) === 1) {
            throw new RuntimeException('Ignore patterns must not contain parent-directory traversal.');
        }

        return $pattern;
    }

    public static function isAbsolute(string $pattern): bool
    {
        return str_starts_with($pattern, '/')
            || preg_match('/^[A-Za-z]:[\/]/', $pattern) === 1;
    }

    public static function absoluteForRoot(string $pattern, string $root): string
    {
        $normalized = self::normalize($pattern);
        if (self::isAbsolute($normalized)) {
            return $normalized;
        }

        return rtrim(str_replace('\\', '/', $root), '/') . '/' . $normalized;
    }
}

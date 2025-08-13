<?php

namespace Sentinel;

class Version
{
    public const string VERSION = '1.0.1';
    
    /**
     * Get the current version
     */
    public static function getVersion(): string
    {
        return self::VERSION;
    }
    
    /**
     * Get version information for export
     */
    public static function getVersionInfo(): array
    {
        return [
            'version' => self::VERSION,
            'build_date' => date('Y-m-d H:i:s'),
            'php_version' => PHP_VERSION,
        ];
    }
}

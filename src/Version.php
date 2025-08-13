<?php

namespace Sentinel;

class Version
{
    public const string VERSION = '1.0.2';

    /**
     * Get the current version
     */
    public static function getVersion(): string
    {
        return self::VERSION;
    }
}

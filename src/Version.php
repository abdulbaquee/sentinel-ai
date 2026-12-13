<?php

namespace Sentinel;

class Version
{
    /** @var string */
    public const VERSION = '1.0.7';

    /**
     * Get the current version
     */
    public static function getVersion(): string
    {
        return self::VERSION;
    }
}

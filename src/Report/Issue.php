<?php

namespace Sentinel\Report;

class Issue
{
    public function __construct(
        public readonly string $file,
        public readonly int $line,
        public readonly string $type,
        public readonly string $message,
        public readonly string $sourceTool
    ) {
    }
}

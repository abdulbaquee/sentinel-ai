<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use Sentinel\Support\ToolExecutor;

trait PharAwareTrait
{
    public function getBinaryCommandArray(string $tool, string $targetProjectRoot): array
    {
        return [PHP_BINARY, (new ToolExecutor())->getExecutablePath($tool)];
    }
}

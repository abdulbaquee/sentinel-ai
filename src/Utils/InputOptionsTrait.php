<?php

namespace Sentinel\Utils;

use Symfony\Component\Console\Input\InputInterface;

/**
 * Trait containing common input option extraction methods
 * This helps reduce code duplication in option handling
 */
trait InputOptionsTrait
{
    /**
     * Extract common options from input interface
     * This reduces duplication between BaseCommand and AnalysisService
     */
    protected function extractCommonOptions(InputInterface $input): array
    {
        /** @var string $standard */
        $standard = $input->getOption('standard');
        /** @var string|null $ignore */
        $ignore = $input->getOption('ignore');
        $timeout = (int) $input->getOption('timeout');

        return [
            'standard' => $standard,
            'ignore' => $ignore,
            'timeout' => $timeout,
        ];
    }
}

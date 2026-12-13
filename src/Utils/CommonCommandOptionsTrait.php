<?php

namespace Sentinel\Utils;

use Symfony\Component\Console\Input\InputOption;

/**
 * Trait containing common command options used across multiple command classes
 * This helps reduce code duplication in command configuration
 */
trait CommonCommandOptionsTrait
{
    /**
     * Add common options shared between analysis commands
     */
    protected function addCommonAnalysisOptions(): void
    {
        $this
            ->addOption(
                'timeout',
                't',
                InputOption::VALUE_REQUIRED,
                'The timeout for each process in whole seconds (1-3600).',
                300
            )
            ->addOption('standard', 's', InputOption::VALUE_REQUIRED, 'The PHPCS coding standard to use.', 'PSR12')
            ->addOption(
                'ignore',
                'i',
                InputOption::VALUE_REQUIRED,
                'Comma-separated ignore patterns, relative to the Composer root or documented fallback root.',
                null
            );
    }

    /**
     * Add common options for cache management
     */
    protected function addCommonCacheOptions(): void
    {
        $this
            ->addOption('no-cache', null, InputOption::VALUE_NONE, 'Disable incremental analysis cache.')
            ->addOption(
                'cache-only',
                null,
                InputOption::VALUE_NONE,
                'Only use cached results, skip analysis if cache is invalid.'
            );
    }

    /**
     * Add common options for report generation
     */
    protected function addCommonReportOptions(): void
    {
        $this
            ->addOption(
                'html-report',
                null,
                InputOption::VALUE_REQUIRED,
                'Generate additional HTML report at custom location ' .
                '(reports are automatically generated in sentinel-ai-reports/YYYY-MM-DD/).'
            )
            ->addOption(
                'no-open',
                null,
                InputOption::VALUE_NONE,
                'Compatibility option. Open generated reports manually.'
            );
    }
}

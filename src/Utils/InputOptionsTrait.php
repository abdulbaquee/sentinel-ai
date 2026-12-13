<?php

namespace Sentinel\Utils;

use RuntimeException;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Trait containing common input option extraction methods
 * This helps reduce code duplication between BaseCommand and AnalysisService
 */
trait InputOptionsTrait
{
    private const TIMEOUT_MIN_SECONDS = 1;
    private const TIMEOUT_MAX_SECONDS = 3600;

    /**
     * Extract common options from input interface.
     *
     * @return array{standard: string, ignore: string|null, timeout: int}
     */
    protected function extractCommonOptions(InputInterface $input): array
    {
        /** @var string $standard */
        $standard = $input->getOption('standard');
        /** @var string|null $ignore */
        $ignore = $input->getOption('ignore');

        return [
            'standard' => $standard,
            'ignore' => $ignore,
            'timeout' => $this->parseTimeout($input->getOption('timeout')),
        ];
    }

    /**
     * Validate the shared timeout option without coercing invalid input.
     */
    protected function parseTimeout(mixed $value): int
    {
        if (is_int($value)) {
            $string = (string) $value;
        } elseif (is_string($value)) {
            $string = $value;
        } else {
            throw new RuntimeException('Timeout must be a whole number between 1 and 3600 seconds.');
        }

        if (preg_match('/^[0-9]+$/D', $string) !== 1) {
            throw new RuntimeException('Timeout must be a whole number between 1 and 3600 seconds.');
        }

        $timeout = filter_var($string, FILTER_VALIDATE_INT, [
            'options' => [
                'min_range' => self::TIMEOUT_MIN_SECONDS,
                'max_range' => self::TIMEOUT_MAX_SECONDS,
            ],
        ]);

        if ($timeout === false) {
            throw new RuntimeException('Timeout must be a whole number between 1 and 3600 seconds.');
        }

        return $timeout;
    }

    protected function timeoutRangeDescription(): string
    {
        return self::TIMEOUT_MIN_SECONDS . '-' . self::TIMEOUT_MAX_SECONDS . ' seconds';
    }
}

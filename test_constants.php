<?php

// Test script to verify constant syntax compatibility across PHP versions

class TestConstants
{
    /** @var array<int> */
    public const PHPCS_VIOLATIONS_FOUND_EXIT_CODES = [1, 2];
    /** @var int */
    public const PSALM_ISSUES_FOUND_EXIT_CODE = 2;
    /** @var string */
    public const CONTROL_CHARS_EXCEPT_NEWLINE_TAB_REGEX = '/[^\P{C}\n\t]+/u';
    /** @var int */
    public const MAX_ERROR_OUTPUT_LENGTH = 1000;
    /** @var string */
    public const PHPMETRICS_CLASS_TYPE = 'Hal\\Metric\\ClassMetric';
}

echo "PHP Version: " . PHP_VERSION . "\n";
echo "Constants defined successfully:\n";
echo "- PHPCS_VIOLATIONS_FOUND_EXIT_CODES: " . implode(', ', TestConstants::PHPCS_VIOLATIONS_FOUND_EXIT_CODES) . "\n";
echo "- PSALM_ISSUES_FOUND_EXIT_CODE: " . TestConstants::PSALM_ISSUES_FOUND_EXIT_CODE . "\n";
echo "- MAX_ERROR_OUTPUT_LENGTH: " . TestConstants::MAX_ERROR_OUTPUT_LENGTH . "\n";
echo "✅ All constants work correctly on PHP " . PHP_VERSION . "\n";

<?php

namespace Sentinel\Utils;

/**
 * Trait containing common JSON utility methods
 * This helps reduce code duplication in JSON parsing operations
 */
trait JsonUtilsTrait
{
    /**
     * Extract the first JSON object from a string output
     * This method is used by both BaseCommand and AnalysisService
     */
    protected function extractFirstJsonObject(string $output): string
    {
        $start = strpos($output, '{');
        if ($start === false) {
            return '';
        }

        $braceCount = 0;
        $end = $start;
        for ($i = $start; $i < strlen($output); $i++) {
            $char = $output[$i];
            if ($char === '{') {
                $braceCount++;
            } elseif ($char === '}') {
                $braceCount--;
                if ($braceCount === 0) {
                    $end = $i;
                    break;
                }
            }
        }

        return substr($output, $start, $end - $start + 1);
    }
}

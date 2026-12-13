<?php

namespace Sentinel\Utils;

/**
 * Trait containing common JSON utility methods
 * This helps reduce code duplication in JSON parsing operations
 */
trait JsonUtilsTrait
{
    /**
     * Extract the first valid JSON object from a string output.
     *
     * Analyzer output may include warnings or deprecation notices before the
     * JSON report. The scan is string-aware so braces inside JSON string values
     * do not truncate the object.
     */
    protected function extractFirstJsonObject(string $output): string
    {
        $length = strlen($output);

        for ($start = 0; $start < $length; $start++) {
            if ($output[$start] !== '{') {
                continue;
            }

            $depth = 0;
            $inString = false;
            $escaped = false;

            for ($i = $start; $i < $length; $i++) {
                $char = $output[$i];

                if ($inString) {
                    if ($escaped) {
                        $escaped = false;
                        continue;
                    }

                    if ($char === '\\') {
                        $escaped = true;
                    } elseif ($char === '"') {
                        $inString = false;
                    }

                    continue;
                }

                if ($char === '"') {
                    $inString = true;
                    continue;
                }

                if ($char === '{') {
                    $depth++;
                    continue;
                }

                if ($char === '}') {
                    $depth--;
                    if ($depth === 0) {
                        $candidate = substr($output, $start, $i - $start + 1);
                        json_decode($candidate);

                        if (json_last_error() === JSON_ERROR_NONE) {
                            return $candidate;
                        }

                        break;
                    }
                }
            }
        }

        return '';
    }
}

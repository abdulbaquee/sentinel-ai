<?php

declare(strict_types=1);

namespace Sentinel\Utils;

/**
 * Status values shared by analyzer results.
 *
 * A zero count is only a clean result when the status is SUCCESS.
 */
final class AnalysisStatus
{
    public const SUCCESS = 'success';
    public const FAILURE = 'failure';
    public const UNAVAILABLE = 'unavailable';
    public const INCOMPLETE = 'incomplete';
    public const EXPERIMENTAL = 'experimental';

    private function __construct()
    {
    }
}

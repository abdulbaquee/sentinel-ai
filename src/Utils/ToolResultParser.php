<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use Symfony\Component\Process\Process;

/**
 * Parses analyzer subprocess output into an explicit result contract.
 *
 * Every result contains a status so callers never have to treat a failed or
 * incomplete tool run as a clean analysis with zero findings.
 */
final class ToolResultParser
{
    use JsonUtilsTrait;

    private string $projectRoot;

    public function __construct(?string $projectRoot = null)
    {
        $this->projectRoot = $projectRoot ?? dirname(__DIR__, 2);
    }

    /**
     * @return array{
     *     status: string,
     *     errors: int,
     *     warnings: int,
     *     issues: array<int, array<string, mixed>>,
     *     error?: string
     * }
     */
    public function parsePhpcs(Process $process): array
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = trim($process->getErrorOutput());

        // PHPCS exit codes: 0 = clean, 1 = findings, 2 = fixable findings.
        if (!$process->isSuccessful() && !in_array($exitCode, [0, 1, 2], true)) {
            return $this->failure(
                ['errors' => 0, 'warnings' => 0, 'issues' => []],
                sprintf('PHPCS process failed with exit code %s.', (string) $exitCode),
                $errorOutput
            );
        }

        $json = $this->extractFirstJsonObject($output);
        if ($json === '') {
            return $this->failure(
                ['errors' => 0, 'warnings' => 0, 'issues' => []],
                'PHPCS produced no JSON report.',
                $errorOutput
            );
        }

        $data = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return $this->failure(
                ['errors' => 0, 'warnings' => 0, 'issues' => []],
                'Failed to parse PHPCS JSON output: ' . json_last_error_msg(),
                $errorOutput
            );
        }

        if (
            !isset($data['totals'], $data['files'])
            || !is_array($data['totals'])
            || !is_array($data['files'])
            || !$this->nonnegativeInteger($data['totals']['errors'] ?? null)
            || !$this->nonnegativeInteger($data['totals']['warnings'] ?? null)
            || !$this->nonnegativeInteger($data['totals']['fixable'] ?? null)
        ) {
            return $this->failure(
                ['errors' => 0, 'warnings' => 0, 'issues' => []],
                'PHPCS output was incomplete or not in the expected format.',
                $errorOutput
            );
        }

        $errorCount = $data['totals']['errors'];
        $warningCount = $data['totals']['warnings'];
        $issues = [];
        $parsedErrors = $parsedWarnings = $parsedFixable = 0;

        foreach ($data['files'] as $filename => $fileData) {
            if (!is_string($filename) || !is_array($fileData) || !isset($fileData['messages'])) {
                return $this->failure(
                    ['errors' => 0, 'warnings' => 0, 'issues' => []],
                    'PHPCS output contained an incomplete file entry.',
                    $errorOutput
                );
            }

            if (
                !is_array($fileData['messages'])
                || !array_is_list($fileData['messages'])
                || !$this->nonnegativeInteger($fileData['errors'] ?? null)
                || !$this->nonnegativeInteger($fileData['warnings'] ?? null)
            ) {
                return $this->failure(
                    ['errors' => 0, 'warnings' => 0, 'issues' => []],
                    'PHPCS output contained an incomplete message list.',
                    $errorOutput
                );
            }

            $fileErrors = $fileWarnings = 0;
            foreach ($fileData['messages'] as $message) {
                if (
                    !is_array($message)
                    || !isset($message['type'], $message['line'], $message['message'])
                    || !in_array($message['type'], ['ERROR', 'WARNING'], true)
                    || !$this->nonnegativeInteger($message['line'])
                    || !$this->nonnegativeInteger($message['column'] ?? null)
                    || !$this->nonnegativeInteger($message['severity'] ?? null)
                    || !is_bool($message['fixable'] ?? null)
                    || !is_string($message['source'] ?? null)
                    || !is_string($message['message'])
                ) {
                    return $this->failure(
                        ['errors' => 0, 'warnings' => 0, 'issues' => []],
                        'PHPCS output contained an incomplete finding.',
                        $errorOutput
                    );
                }

                $fileErrors += (int) ($message['type'] === 'ERROR');
                $fileWarnings += (int) ($message['type'] === 'WARNING');
                $parsedFixable += (int) $message['fixable'];
                $relativePath = $this->removeProjectRoot($filename);
                $issues[] = [
                    'type' => $message['type'],
                    'file' => $relativePath,
                    'line' => $message['line'],
                    'message' => $message['message'],
                    'source' => $message['source'],
                    'fixable' => $message['fixable'],
                    'severity' => $message['severity'],
                ];
            }
            if ($fileErrors !== $fileData['errors'] || $fileWarnings !== $fileData['warnings']) {
                return $this->failure(
                    ['errors' => 0, 'warnings' => 0, 'issues' => []],
                    'PHPCS file diagnostics do not reconcile with their summary.',
                    $errorOutput
                );
            }
            $parsedErrors += $fileErrors;
            $parsedWarnings += $fileWarnings;
        }

        if (
            $parsedErrors !== $errorCount
            || $parsedWarnings !== $warningCount
            || $parsedFixable !== $data['totals']['fixable']
        ) {
            return $this->failure(
                ['errors' => 0, 'warnings' => 0, 'issues' => []],
                sprintf(
                    'PHPCS report is inconsistent: totals report %d findings but %d were parsed.',
                    $errorCount + $warningCount,
                    count($issues)
                ),
                $errorOutput
            );
        }

        return [
            'status' => AnalysisStatus::SUCCESS,
            'errors' => $errorCount,
            'warnings' => $warningCount,
            'issues' => $issues,
        ];
    }

    /**
     * @return array{
     *     status: string,
     *     issues: int,
     *     issueDetails: array<int, array<string, mixed>>,
     *     error?: string
     * }
     */
    public function parsePhpStan(Process $process): array
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = trim($process->getErrorOutput());

        // PHPStan exits 1 when it successfully analysed code with findings.
        if (!$process->isSuccessful() && $exitCode !== 1) {
            return $this->failure(
                ['issues' => 0, 'issueDetails' => []],
                sprintf('PHPStan process failed with exit code %s.', (string) $exitCode),
                $errorOutput
            );
        }

        $json = $this->extractFirstJsonObject($output);
        if ($json === '') {
            return $this->failure(
                ['issues' => 0, 'issueDetails' => []],
                'PHPStan produced no JSON report.',
                $errorOutput
            );
        }

        $data = json_decode($json, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($data)) {
            return $this->failure(
                ['issues' => 0, 'issueDetails' => []],
                'Failed to parse PHPStan JSON output: ' . json_last_error_msg(),
                $errorOutput
            );
        }

        $totals = $data['totals'] ?? null;
        if (
            !is_array($totals)
            || !is_int($totals['errors'] ?? null)
            || !is_int($totals['file_errors'] ?? null)
            || !is_array($data['files'] ?? null)
            || !is_array($data['errors'] ?? null)
            || !array_is_list($data['errors'])
            || $totals['errors'] !== count($data['errors'])
            || $totals['file_errors'] < 0
        ) {
            return $this->failure(
                ['issues' => 0, 'issueDetails' => []],
                'PHPStan output was incomplete or not in the expected format.',
                $errorOutput
            );
        }

        foreach ($data['errors'] as $error) {
            if (!is_string($error) || $error === '') {
                return $this->failure(
                    ['issues' => 0, 'issueDetails' => []],
                    'PHPStan output contained an invalid global error.',
                    $errorOutput
                );
            }
        }

        $issueDetails = [];

        foreach ($data['files'] as $filename => $fileData) {
            if (!is_string($filename) || !is_array($fileData) || !isset($fileData['messages'])) {
                return $this->failure(
                    ['issues' => 0, 'issueDetails' => []],
                    'PHPStan output contained an incomplete file entry.',
                    $errorOutput
                );
            }

            if (
                !is_array($fileData['messages'])
                || !array_is_list($fileData['messages'])
                || ($fileData['errors'] ?? null) !== count($fileData['messages'])
                || $fileData['errors'] === 0
            ) {
                return $this->failure(
                    ['issues' => 0, 'issueDetails' => []],
                    'PHPStan output contained an incomplete message list.',
                    $errorOutput
                );
            }

            foreach ($fileData['messages'] as $message) {
                if (
                    !is_array($message)
                    || !isset($message['message'])
                    || !is_string($message['message'])
                    || !array_key_exists('line', $message)
                    || ($message['line'] !== null && (!is_int($message['line']) || $message['line'] < 1))
                    || !is_bool($message['ignorable'] ?? null)
                ) {
                    return $this->failure(
                        ['issues' => 0, 'issueDetails' => []],
                        'PHPStan output contained an incomplete finding.',
                        $errorOutput
                    );
                }

                $issueDetails[] = [
                    'file' => $this->removeProjectRoot($filename),
                    'line' => is_int($message['line'] ?? null) ? $message['line'] : 0,
                    'column' => 0,
                    'message' => $message['message'],
                    'severity' => 'error',
                    'type' => 'Static Analysis',
                ];
            }
        }

        if (
            count($issueDetails) !== $totals['file_errors']
            || ($exitCode === 0) !== ($totals['errors'] + $totals['file_errors'] === 0)
        ) {
            return $this->failure(
                ['issues' => 0, 'issueDetails' => []],
                'PHPStan totals, findings and exit status are inconsistent.',
                $errorOutput
            );
        }

        if ($data['errors'] !== []) {
            return $this->failure(
                ['issues' => count($issueDetails), 'issueDetails' => $issueDetails],
                implode(' ', $data['errors']),
                $errorOutput
            );
        }

        return [
            'status' => AnalysisStatus::SUCCESS,
            'issues' => count($issueDetails),
            'issueDetails' => $issueDetails,
        ];
    }

    /**
     * @return array{status: string, complexity: float, functions: int, error?: string}
     */
    public function parsePhpMetrics(Process $process): array
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = trim($process->getErrorOutput());

        if (!$process->isSuccessful()) {
            return $this->failure(
                ['complexity' => 0.0, 'functions' => 0],
                sprintf('PhpMetrics process failed with exit code %s.', (string) $exitCode),
                $errorOutput
            );
        }

        $complexityMatches = preg_match_all(
            '/^\h*Average Cyclomatic complexity by class\h+(\d+(?:\.\d+)?)\h*$/m',
            $output,
            $complexity
        );
        $methodsMatches = preg_match_all('/^\h*Methods\h+(\d+)\h*$/m', $output, $methods);

        if ($complexityMatches !== 1 || $methodsMatches !== 1 || !is_finite((float) $complexity[1][0])) {
            return $this->failure(
                ['complexity' => 0.0, 'functions' => 0],
                'PhpMetrics output did not contain the expected metrics.',
                $errorOutput
            );
        }

        return [
            'status' => AnalysisStatus::SUCCESS,
            'complexity' => (float) $complexity[1][0],
            'functions' => (int) $methods[1][0],
        ];
    }

    private function nonnegativeInteger(mixed $value): bool
    {
        return is_int($value) && $value >= 0;
    }

    /**
     * @param array<string, mixed> $base
     * @return array<string, mixed>
     */
    private function failure(array $base, string $message, string $errorOutput = ''): array
    {
        $details = $message;
        if ($errorOutput !== '') {
            $details .= ' ' . $errorOutput;
        }

        return array_merge($base, [
            'status' => AnalysisStatus::FAILURE,
            'error' => trim($details),
        ]);
    }

    /**
     * Convert a path reported by a tool into a path relative to Sentinel's
     * project root when it is inside that root.
     */
    private function removeProjectRoot(string $filePath): string
    {
        $projectRoot = $this->projectRoot;
        $normalizedRoot = rtrim(str_replace('\\', '/', $projectRoot), '/');
        $normalizedFile = str_replace('\\', '/', $filePath);

        if (str_starts_with($normalizedFile, $normalizedRoot . '/')) {
            return substr($normalizedFile, strlen($normalizedRoot) + 1);
        }

        return $filePath;
    }
}

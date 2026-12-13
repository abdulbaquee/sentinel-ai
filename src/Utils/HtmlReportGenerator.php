<?php

namespace Sentinel\Utils;

class HtmlReportGenerator
{
    private string $projectName;
    private string $analysisPath;
    private string $timestamp;
    /** @var array<string, mixed> */
    private array $phpcsResults;
    /** @var array<string, mixed> */
    private array $phpStanResults;
    /** @var array<string, mixed> */
    private array $phpMetricsResults;
    /** @var array<string, mixed> */
    private array $phpcpdResults;

    private array $optionalResults = [];

    public function setOptionalResults(array $results): void
    {
        $this->optionalResults = $results;
    }

    public function __construct(string $projectName, string $analysisPath)
    {
        $this->projectName = $projectName;
        $this->analysisPath = $analysisPath;
        $this->timestamp = date('Y-m-d H:i:s');
        $this->phpcsResults = [];
        $this->phpStanResults = [];
        $this->phpMetricsResults = [];
        $this->phpcpdResults = [];
    }

    /**
     * Set PHPCS analysis results
     *
     * @param array<mixed> $results PHPCS results array
     *
     * @return void
     */
    public function setPhpcsResults(array $results): void
    {
        $this->phpcsResults = $results;
    }

    /**
     * Set PHPStan analysis results
     *
     * @param array<mixed> $results PHPStan results array
     *
     * @return void
     */
    public function setPhpStanResults(array $results): void
    {
        $this->phpStanResults = $results;
    }

    /**
     * Set PHPMetrics analysis results
     *
     * @param array<mixed> $results PHPMetrics results array
     *
     * @return void
     */
    public function setPhpMetricsResults(array $results): void
    {
        $this->phpMetricsResults = $results;
    }

    /**
     * Set PHPCpd analysis results
     *
     * @param array<mixed> $results PHPCpd results array
     *
     * @return void
     */
    public function setPhpcpdResults(array $results): void
    {
        $this->phpcpdResults = $results;
    }

    public function generateHtml(): string
    {
        $html = $this->getHtmlHeader();
        $html .= $this->getSummarySection();
        $html .= $this->getPhpcsSection();
        $html .= $this->getPhpStanSection();
        $html .= $this->getPhpMetricsSection();
        $html .= $this->getPhpcpdSection();
        foreach (
            [
            'security' => 'Security analysis',
            'architecture' => 'Architecture analysis',
            'custom-rules' => 'Custom rules',
            ] as $key => $title
        ) {
            $result = $this->optionalResults[$key] ?? null;
            if ($result === null) {
                continue;
            }
            if (($result['status'] ?? null) !== AnalysisStatus::SUCCESS) {
                $html .= $this->unavailableSection($title, $result);
            } else {
                $count = $this->escape($result['total_issues'] ?? '');
                $html .= "<section class='section'><h2>$title</h2><p>Findings: $count</p></section>";
            }
        }
        $html .= $this->getHtmlFooter();

        return $html;
    }

    /**
     * Copy CSS file to the same directory as the HTML report
     */
    public function copyCssFile(string $htmlReportPath, ?string $boundary = null): void
    {
        $cssSourcePath = __DIR__ . '/assets/report.css';
        $cssTargetPath = dirname($htmlReportPath) . '/report.css';

        SafeReportWriter::writeFromFile($cssSourcePath, $cssTargetPath, $boundary);
    }

    private function escape(mixed $value): string
    {
        return htmlspecialchars(is_scalar($value) ? (string) $value : '', ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function unavailableSection(string $title, array $result): string
    {
        $label = match ($result['status'] ?? null) {
            AnalysisStatus::FAILURE => 'Failed',
            AnalysisStatus::UNAVAILABLE => 'Unavailable',
            AnalysisStatus::EXPERIMENTAL => 'Experimental',
            default => 'Incomplete',
        };
        $diagnostic = $this->escape($result['error'] ?? '');
        return "<section class='section'><h2>$title</h2>"
            . "<span class='status-badge warning'>$label</span><p>$diagnostic</p></section>";
    }

    private function getHtmlHeader(): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>WebGrapple Sentinel - Code Quality Report</title>
    <meta http-equiv="Content-Security-Policy"
          content="default-src 'none'; style-src 'self'; base-uri 'none'; form-action 'none'">
    <link rel="stylesheet" href="report.css">
</head>
<body>
    <div class="container">
        <header class="header">
            <h1>
                <svg xmlns="http://www.w3.org/2000/svg" width="36" height="36" viewBox="0 0 24 24"
                     fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                     stroke-linejoin="round">
                    <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10z"></path>
                </svg>
                WebGrapple Sentinel
            </h1>
            <p class="subtitle">PHP Static Analysis and Code Quality Report</p>
        </header>
HTML;
    }

    private function getSummarySection(): string
    {
        // Safely extract values with proper type checking
        $phpcsErrors = 0;
        $phpStanIssues = 0;
        $totalWarnings = 0;
        $complexity = 0.0;
        $duplicates = 0;

        if (isset($this->phpcsResults['errors']) && is_int($this->phpcsResults['errors'])) {
            $phpcsErrors = $this->phpcsResults['errors'];
        }

        if (isset($this->phpStanResults['issues']) && is_int($this->phpStanResults['issues'])) {
            $phpStanIssues = $this->phpStanResults['issues'];
        }

        if (isset($this->phpcsResults['warnings']) && is_int($this->phpcsResults['warnings'])) {
            $totalWarnings = $this->phpcsResults['warnings'];
        }

        if (isset($this->phpMetricsResults['complexity']) && is_float($this->phpMetricsResults['complexity'])) {
            $complexity = $this->phpMetricsResults['complexity'];
        }

        if (isset($this->phpcpdResults['duplicates']) && is_array($this->phpcpdResults['duplicates'])) {
            $duplicates = count($this->phpcpdResults['duplicates']);
        }

        $projectName = $this->escape($this->projectName);
        $analysisPath = $this->escape($this->analysisPath);
        $styleComplete = ($this->phpcsResults['status'] ?? null) === AnalysisStatus::SUCCESS;
        $staticComplete = ($this->phpStanResults['status'] ?? null) === AnalysisStatus::SUCCESS;
        $metricsComplete = ($this->phpMetricsResults['status'] ?? null) === AnalysisStatus::SUCCESS;
        $duplicatesComplete = ($this->phpcpdResults['status'] ?? null) === AnalysisStatus::SUCCESS;
        $complete = $styleComplete && $staticComplete && $metricsComplete && $duplicatesComplete;
        foreach ($this->optionalResults as $result) {
            if (
                in_array($result['status'] ?? null, [
                AnalysisStatus::FAILURE,
                AnalysisStatus::UNAVAILABLE,
                AnalysisStatus::INCOMPLETE,
                ], true)
            ) {
                $complete = false;
            }
        }
        $totalErrors = $phpcsErrors + $phpStanIssues;
        $formattedComplexity = number_format($complexity, 2);
        $overallStatus = $this->getOverallStatus($totalErrors, $totalWarnings, $complexity, $duplicates);

        $displayErrors = $styleComplete && $staticComplete ? (string) $totalErrors : 'Unavailable';
        $displayWarnings = $styleComplete ? (string) $totalWarnings : 'Unavailable';
        $displayComplexity = $metricsComplete ? $formattedComplexity : 'Unavailable';
        $displayDuplicates = $duplicatesComplete ? (string) $duplicates : 'Unavailable';
        if (!$complete) {
            $overallStatus = array_fill_keys(array_keys($overallStatus), 'warning');
        }
        $summary = !$complete ? 'Incomplete' : ($totalErrors || $totalWarnings || $duplicates
            ? 'Findings reported' : 'Analysis complete');

        return <<<HTML
        <section class="summary">
            <h2>📊 Analysis Summary</h2>
            <div class="summary-grid">
                <div class="summary-card">
                    <div class="value {$overallStatus['phpcs']}">{$displayErrors}</div>
                    <div class="label">Total Errors</div>
                </div>
                <div class="summary-card">
                    <div class="value {$overallStatus['warnings']}">{$displayWarnings}</div>
                    <div class="label">Total Warnings</div>
                </div>
                <div class="summary-card">
                    <div class="value {$overallStatus['complexity']}">{$displayComplexity}</div>
                    <div class="label">Avg. Complexity</div>
                </div>
                <div class="summary-card">
                    <div class="value {$overallStatus['duplicates']}">{$displayDuplicates}</div>
                    <div class="label">Duplicate Blocks</div>
                </div>
            </div>
            <div class="project-meta">
                <strong>Project:</strong> {$projectName}<br>
                <strong>Analyzed Path:</strong> {$analysisPath}<br>
                <strong>Analysis Date:</strong> {$this->timestamp}<br>
                <strong>Overall Status:</strong>
                <span class="status-badge {$overallStatus['overall']}">{$summary}</span>
            </div>
        </section>
HTML;
    }

    private function getPhpcsSection(): string
    {
        if (($this->phpcsResults['status'] ?? null) !== AnalysisStatus::SUCCESS) {
            return $this->unavailableSection('Code Style Analysis', $this->phpcsResults);
        }

        // Safely extract values with proper type checking
        $errors = 0;
        $warnings = 0;
        $issues = [];

        if (isset($this->phpcsResults['errors']) && is_int($this->phpcsResults['errors'])) {
            $errors = $this->phpcsResults['errors'];
        }

        if (isset($this->phpcsResults['warnings']) && is_int($this->phpcsResults['warnings'])) {
            $warnings = $this->phpcsResults['warnings'];
        }

        if (isset($this->phpcsResults['issues']) && is_array($this->phpcsResults['issues'])) {
            $issues = $this->phpcsResults['issues'];
        }

        $status = $this->getPhpcsStatus($errors, $warnings);

        $issuesHtml = '';
        if (!empty($issues) && is_array($issues)) {
            $issuesHtml = '';
            $issuesHtml .= '<div class="table-container">';
            $issuesHtml .= '<table id="phpcs-table"><thead><tr><th>File</th><th>Line</th><th>Type</th>' .
                '<th>Message</th></tr></thead><tbody>';

            foreach ($issues as $issue) {
                if (
                    is_array($issue) &&
                    isset($issue['type'], $issue['file'], $issue['line'], $issue['message'])
                ) {
                    $typeClass = $issue['type'] === 'ERROR' ? 'error' : 'warning';
                    $issuesHtml .= "<tr><td>" . $this->escape($issue['file']) . "</td>" .
                        "<td>" . $this->escape($issue['line']) . "</td>" .
                        "<td><span class='{$typeClass}'>" . $this->escape($issue['type']) . "</span></td>" .
                        "<td>" . $this->escape($issue['message']) . "</td></tr>";
                }
            }
            $issuesHtml .= '</tbody></table></div>';
        }

        $totalIssues = $errors + $warnings;
        $statusText = $totalIssues > 0 ? "{$totalIssues} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header">
                <h2>
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                         fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                         stroke-linejoin="round">
                        <path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"></path>
                        <polyline points="22 4 12 14.01 9 11.01"></polyline>
                    </svg>
                    Code Style Analysis
                </h2>
                <div>
                    <span class="status-badge {$status}">{$statusText}</span>
                </div>
            </div>
            <div id="phpcs-content" class="section-content show">
                <p>Found {$errors} errors and {$warnings} warnings.</p>
                {$issuesHtml}
            </div>
        </section>
HTML;
    }

    private function getPhpStanSection(): string
    {
        if (($this->phpStanResults['status'] ?? null) !== AnalysisStatus::SUCCESS) {
            return $this->unavailableSection('Static Code Analysis (PHPStan)', $this->phpStanResults);
        }

        // Safely extract values with proper type checking
        $issues = 0;
        $issueDetails = [];

        if (isset($this->phpStanResults['issues']) && is_int($this->phpStanResults['issues'])) {
            $issues = $this->phpStanResults['issues'];
        }

        if (isset($this->phpStanResults['issueDetails']) && is_array($this->phpStanResults['issueDetails'])) {
            $issueDetails = $this->phpStanResults['issueDetails'];
        }

        $status = $this->getPhpStanStatus($issues);

        $issuesHtml = '';
        if (!empty($issueDetails) && is_array($issueDetails)) {
            $issuesHtml = '';
            $issuesHtml .= '<div class="table-container">';
            $issuesHtml .= '<table id="phpstan-table"><thead><tr><th>File</th><th>Line</th>' .
                '<th>Severity</th><th>Message</th></tr></thead><tbody>';

            foreach ($issueDetails as $issue) {
                if (
                    is_array($issue) &&
                    isset($issue['file'], $issue['line'], $issue['severity'], $issue['message'])
                ) {
                    $issuesHtml .= "<tr><td>" . $this->escape($issue['file']) . "</td>" .
                        "<td>" . $this->escape($issue['line']) . "</td>" .
                        "<td><span class='error'>" . $this->escape($issue['severity']) . "</span></td>" .
                        "<td>" . $this->escape($issue['message']) . "</td></tr>";
                }
            }
            $issuesHtml .= '</tbody></table></div>';
        }

        $statusText = $issues > 0 ? "{$issues} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header">
                <h2>
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"
                         fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                         stroke-linejoin="round">
                        <path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"></path>
                    </svg>
                    Static Code Analysis (PHPStan)
                </h2>
                <div>
                    <span class="status-badge {$status}">{$statusText}</span>
                </div>
            </div>
            <div id="phpstan-content" class="section-content show">
                <p>Found {$issues} issues.</p>
                {$issuesHtml}
            </div>
        </section>
HTML;
    }

    private function getPhpMetricsSection(): string
    {
        if (($this->phpMetricsResults['status'] ?? null) !== AnalysisStatus::SUCCESS) {
            return $this->unavailableSection('Code Complexity Analysis', $this->phpMetricsResults);
        }

        // Safely extract values with proper type checking
        $complexity = 0.0;
        $functions = 0;

        if (isset($this->phpMetricsResults['complexity']) && is_float($this->phpMetricsResults['complexity'])) {
            $complexity = $this->phpMetricsResults['complexity'];
        }

        if (isset($this->phpMetricsResults['functions']) && is_int($this->phpMetricsResults['functions'])) {
            $functions = $this->phpMetricsResults['functions'];
        }

        $status = $this->getComplexityStatus($complexity);
        $formattedComplexity = number_format($complexity, 2);
        $statusText = "{$formattedComplexity} Avg.";

        return <<<HTML
        <section class="section">
            <div class="section-header">
                <h2>
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M21.21 15.89A10 10 0 1 1 8 2.83"></path>
                        <path d="M22 12A10 10 0 0 0 12 2v10z"></path>
                    </svg>
                    Code Complexity Analysis
                </h2>
                <div>
                    <span class="status-badge {$status}">{$statusText}</span>
                </div>
            </div>
            <div id="phpmetrics-content" class="section-content show">
                <p>Average Cyclomatic Complexity: {$formattedComplexity}</p>
                <p>Total Functions Analyzed: {$functions}</p>
                <div class="complexity-guidelines">
                    <h4>Complexity Guidelines:</h4>
                    <ul class="guidelines-list">
                        <li><strong>1-5:</strong> Simple (Good)</li>
                        <li><strong>6-10:</strong> Moderate (Acceptable)</li>
                        <li><strong>11-20:</strong> Complex (Consider refactoring)</li>
                        <li><strong>21+:</strong> Very Complex (Refactor recommended)</li>
                    </ul>
                </div>
            </div>
        </section>
HTML;
    }

    /**
     * Generate PHPCPD section for duplicate code detection results.
     *
     * @return string HTML content for PHPCPD section
     */
    private function getPhpcpdSection(): string
    {
        if (($this->phpcpdResults['status'] ?? null) !== AnalysisStatus::SUCCESS) {
            return $this->unavailableSection('Duplicate Code Detection', $this->phpcpdResults);
        }

        $duplicates = [];
        if (isset($this->phpcpdResults['duplicates']) && is_array($this->phpcpdResults['duplicates'])) {
            $duplicates = $this->phpcpdResults['duplicates'];
        }

        $count = count($duplicates);
        $status = $this->getDuplicateStatus($count);

        $duplicatesHtml = '';
        if (!empty($duplicates)) {
            $duplicatesHtml = '';
            $duplicatesHtml .= '<div class="table-container">';
            $duplicatesHtml .= '<table id="phpcpd-table"><thead><tr><th>Duplication</th>' .
                '<th>File A</th><th>File B</th></tr></thead><tbody>';

            foreach ($duplicates as $duplicate) {
                if (!is_array($duplicate)) {
                    continue;
                }

                $lines = $this->escape($duplicate['lines'] ?? '');
                $file1 = $this->escape($duplicate['file1'] ?? '');
                $file2 = $this->escape($duplicate['file2'] ?? '');
                $startLine1 = $this->escape($duplicate['startLine1'] ?? '');
                $startLine2 = $this->escape($duplicate['startLine2'] ?? '');

                $duplicatesHtml .= "<tr><td>{$lines} lines duplicated</td>" .
                    "<td>{$file1}:{$startLine1}</td>" .
                    "<td>{$file2}:{$startLine2}</td></tr>";
            }
            $duplicatesHtml .= '</tbody></table></div>';
        }

        $statusText = $count > 0 ? "{$count} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header">
                <h2>
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none"
                        stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0-18 0Z"></path>
                        <path d="M8 8.5a.5.5 0 1 0-1 0a.5.5 0 0 0 1 0Z"></path>
                        <path d="M17 8.5a.5.5 0 1 0-1 0a.5.5 0 0 0 1 0Z"></path>
                        <path d="M12 16h.01"></path>
                    </svg>
                    Duplicate Code Detection
                </h2>
                <div>
                    <span class="status-badge {$status}">{$statusText}</span>
                </div>
            </div>
            <div id="phpcpd-content" class="section-content show">
                <p>Found {$count} duplicated code blocks.</p>
                {$duplicatesHtml}
            </div>
        </section>
HTML;
    }

    /**
     * Generate HTML footer section.
     *
     * @return string HTML footer content
     */
    private function getHtmlFooter(): string
    {
        return <<<HTML
        <footer class="footer">
            <p>Generated by WebGrapple Sentinel</p>
            <p>Report generated on {$this->timestamp}</p>
        </footer>
    </div>

</body>
</html>
HTML;
    }

    /**
     * Get overall status assessment for all analysis results.
     *
     * @param int $errors Number of PHPCS errors
     * @param int $warnings Number of PHPCS warnings
     * @param float $complexity Average cyclomatic complexity
     * @param int $duplicates Number of code duplications
     * @return array<string, string> Status information
     */
    private function getOverallStatus(
        int $errors,
        int $warnings,
        float $complexity,
        int $duplicates
    ): array {
        $phpcsStatus = $errors === 0 ? 'success' :
            ($errors <= 5 ? 'warning' : 'danger');
        $warningsStatus = $warnings === 0 ? 'success' :
            ($warnings <= 10 ? 'warning' : 'danger');
        $complexityStatus = $complexity <= 10 ? 'success' :
            ($complexity <= 20 ? 'warning' : 'danger');
        $duplicatesStatus = $duplicates === 0 ? 'success' :
            ($duplicates <= 5 ? 'warning' : 'danger');

        $overall = 'success';
        if ($errors > 0 || $warnings > 10 || $complexity > 20 || $duplicates > 10) {
            $overall = 'danger';
        } elseif ($warnings > 0 || $complexity > 10 || $duplicates > 5) {
            $overall = 'warning';
        }

        return [
            'phpcs' => $phpcsStatus,
            'warnings' => $warningsStatus,
            'complexity' => $complexityStatus,
            'duplicates' => $duplicatesStatus,
            'overall' => $overall
        ];
    }

    private function getPhpcsStatus(int $errors, int $warnings): string
    {
        if ($errors === 0 && $warnings === 0) {
            return 'success';
        }
        if ($errors === 0) {
            return 'warning';
        }
        return 'danger';
    }

    private function getPhpStanStatus(int $issues): string
    {
        if ($issues === 0) {
            return 'success';
        }
        if ($issues <= 5) {
            return 'warning';
        }
        return 'danger';
    }

    private function getComplexityStatus(float $complexity): string
    {
        if ($complexity <= 5) {
            return 'success';
        }
        if ($complexity <= 10) {
            return 'warning';
        }
        return 'danger';
    }

    private function getDuplicateStatus(int $count): string
    {
        if ($count === 0) {
            return 'success';
        }
        if ($count <= 5) {
            return 'warning';
        }
        return 'danger';
    }
}

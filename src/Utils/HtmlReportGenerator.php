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
        /** @psalm-suppress MixedPropertyTypeCoercion */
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
        /** @psalm-suppress MixedPropertyTypeCoercion */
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
        /** @psalm-suppress MixedPropertyTypeCoercion */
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
        /** @psalm-suppress MixedPropertyTypeCoercion */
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
        $html .= $this->getHtmlFooter();

        return $html;
    }

    /**
     * Copy CSS file to the same directory as the HTML report
     */
    public function copyCssFile(string $htmlReportPath): void
    {
        $cssSourcePath = __DIR__ . '/assets/report.css';
        $cssTargetDir = dirname($htmlReportPath);
        $cssTargetPath = $cssTargetDir . '/report.css';

        if (file_exists($cssSourcePath)) {
            copy($cssSourcePath, $cssTargetPath);
        }
    }

    private function getHtmlHeader(): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Sentinel AI - Code Quality Report</title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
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
                Sentinel AI
            </h1>
            <p class="subtitle">Code Quality Analysis Report</p>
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

        $totalErrors = $phpcsErrors + $phpStanIssues;
        $formattedComplexity = number_format($complexity, 2);
        $overallStatus = $this->getOverallStatus($totalErrors, $totalWarnings, $complexity, $duplicates);

        return <<<HTML
        <section class="summary">
            <h2>📊 Analysis Summary</h2>
            <div class="summary-grid">
                <div class="summary-card">
                    <div class="value {$overallStatus['phpcs']}">{$totalErrors}</div>
                    <div class="label">Total Errors</div>
                </div>
                <div class="summary-card">
                    <div class="value {$overallStatus['warnings']}">{$totalWarnings}</div>
                    <div class="label">Total Warnings</div>
                </div>
                <div class="summary-card">
                    <div class="value {$overallStatus['complexity']}">{$formattedComplexity}</div>
                    <div class="label">Avg. Complexity</div>
                </div>
                <div class="summary-card">
                    <div class="value {$overallStatus['duplicates']}">{$duplicates}</div>
                    <div class="label">Duplicate Blocks</div>
                </div>
            </div>
            <div class="project-meta">
                <strong>Project:</strong> {$this->projectName}<br>
                <strong>Analyzed Path:</strong> {$this->analysisPath}<br>
                <strong>Analysis Date:</strong> {$this->timestamp}<br>
                <strong>Overall Status:</strong>
                <span class="status-badge {$overallStatus['overall']}">Action Required</span>
            </div>
        </section>
HTML;
    }

    private function getPhpcsSection(): string
    {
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
            $issuesHtml = '<input type="text" class="search-box" onkeyup="filterTable(\'phpcs-table\', this.value)" ' .
                'placeholder="Filter issues by file or message...">';
            $issuesHtml .= '<div class="table-container">';
            $issuesHtml .= '<table id="phpcs-table"><thead><tr><th>File</th><th>Line</th><th>Type</th>' .
                '<th>Message</th></tr></thead><tbody>';

            foreach ($issues as $issue) {
                if (
                    is_array($issue) &&
                    isset($issue['type'], $issue['file'], $issue['line'], $issue['message'])
                ) {
                    $typeClass = $issue['type'] === 'ERROR' ? 'error' : 'warning';
                    $issuesHtml .= "<tr><td>{$issue['file']}</td><td>{$issue['line']}</td>" .
                        "<td><span class='{$typeClass}'>{$issue['type']}</span></td>" .
                        "<td>{$issue['message']}</td></tr>";
                }
            }
            $issuesHtml .= '</tbody></table></div>';
        }

        $totalIssues = $errors + $warnings;
        $statusText = $totalIssues > 0 ? "{$totalIssues} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header" onclick="toggleSection('phpcs-content')">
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
                    <span class="chevron">›</span>
                </div>
            </div>
            <div id="phpcs-content" class="section-content">
                <p>Found {$errors} errors and {$warnings} warnings.</p>
                {$issuesHtml}
            </div>
        </section>
HTML;
    }

    private function getPhpStanSection(): string
    {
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
            $issuesHtml = '<input type="text" class="search-box" ' .
                'onkeyup="filterTable(\'phpstan-table\', this.value)" ' .
                'placeholder="Filter issues by file or message...">';
            $issuesHtml .= '<div class="table-container">';
            $issuesHtml .= '<table id="phpstan-table"><thead><tr><th>File</th><th>Line</th>' .
                '<th>Severity</th><th>Message</th></tr></thead><tbody>';

            foreach ($issueDetails as $issue) {
                if (
                    is_array($issue) &&
                    isset($issue['file'], $issue['line'], $issue['severity'], $issue['message'])
                ) {
                    $issuesHtml .= "<tr><td>{$issue['file']}</td><td>{$issue['line']}</td>" .
                        "<td><span class='error'>{$issue['severity']}</span></td>" .
                        "<td>{$issue['message']}</td></tr>";
                }
            }
            $issuesHtml .= '</tbody></table></div>';
        }

        $statusText = $issues > 0 ? "{$issues} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header" onclick="toggleSection('phpstan-content')">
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
                    <span class="chevron">›</span>
                </div>
            </div>
            <div id="phpstan-content" class="section-content">
                <p>Found {$issues} issues.</p>
                {$issuesHtml}
            </div>
        </section>
HTML;
    }

    private function getPhpMetricsSection(): string
    {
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
            <div class="section-header" onclick="toggleSection('phpmetrics-content')">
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
                    <span class="chevron">›</span>
                </div>
            </div>
            <div id="phpmetrics-content" class="section-content">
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
        $duplicates = [];
        if (isset($this->phpcpdResults['duplicates']) && is_array($this->phpcpdResults['duplicates'])) {
            $duplicates = $this->phpcpdResults['duplicates'];
        }

        $count = count($duplicates);
        $status = $this->getDuplicateStatus($count);

        $duplicatesHtml = '';
        if (!empty($duplicates)) {
            $duplicatesHtml = '<input type="text" class="search-box" ' .
                'onkeyup="filterTable(\'phpcpd-table\', this.value)" ' .
                'placeholder="Filter duplicates by file...">';
            $duplicatesHtml .= '<div class="table-container">';
            $duplicatesHtml .= '<table id="phpcpd-table"><thead><tr><th>Duplication</th>' .
                '<th>File A</th><th>File B</th></tr></thead><tbody>';

            foreach ($duplicates as $duplicate) {
                if (!is_array($duplicate)) {
                    continue;
                }

                $lines = isset($duplicate['lines']) ? (string)$duplicate['lines'] : '0';
                $file1 = isset($duplicate['file1']) ? (string)$duplicate['file1'] : '';
                $file2 = isset($duplicate['file2']) ? (string)$duplicate['file2'] : '';
                $startLine1 = isset($duplicate['startLine1']) ? (string)$duplicate['startLine1'] : '';
                $startLine2 = isset($duplicate['startLine2']) ? (string)$duplicate['startLine2'] : '';

                $duplicatesHtml .= "<tr><td>{$lines} lines duplicated</td>" .
                    "<td>{$file1}:{$startLine1}</td>" .
                    "<td>{$file2}:{$startLine2}</td></tr>";
            }
            $duplicatesHtml .= '</tbody></table></div>';
        }

        $statusText = $count > 0 ? "{$count} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header" onclick="toggleSection('phpcpd-content')">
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
                    <span class="chevron">›</span>
                </div>
            </div>
            <div id="phpcpd-content" class="section-content">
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
            <p>Generated by Sentinel AI - Intelligent Code Quality Analysis</p>
            <p>Report generated on {$this->timestamp}</p>
        </footer>
    </div>

    <script>
        function toggleSection(sectionId) {
            const content = document.getElementById(sectionId);
            if (content) {
                content.classList.toggle('show');
            }
        }

        function filterTable(tableId, filterValue) {
            const table = document.getElementById(tableId);
            const tr = table.getElementsByTagName("tr");
            const filter = filterValue.toUpperCase();

            for (let i = 1; i < tr.length; i++) { // Start from 1 to skip header row
                const row = tr[i];
                const rowText = row.textContent || row.innerText;
                if (rowText.toUpperCase().indexOf(filter) > -1) {
                    row.style.display = "";
                } else {
                    row.style.display = "none";
                }
            }
        }

        document.addEventListener('DOMContentLoaded', function() {
            document.querySelectorAll('.section-header').forEach(header => {
                const content = header.nextElementSibling;
                if (content && content.classList.contains('section-content')) {
                    if (header.parentElement.querySelector('.status-badge.danger, .status-badge.warning')) {
                         content.classList.add('show');
                    }
                }
            });
        });
    </script>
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

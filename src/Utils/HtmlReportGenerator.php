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
    private array $psalmResults;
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
        $this->psalmResults = [];
        $this->phpMetricsResults = [];
        $this->phpcpdResults = [];
    }

    public function setPhpcsResults(array $results): void
    {
        /** @psalm-suppress MixedPropertyTypeCoercion */
        $this->phpcsResults = $results;
    }

    public function setPsalmResults(array $results): void
    {
        /** @psalm-suppress MixedPropertyTypeCoercion */
        $this->psalmResults = $results;
    }

    public function setPhpMetricsResults(array $results): void
    {
        /** @psalm-suppress MixedPropertyTypeCoercion */
        $this->phpMetricsResults = $results;
    }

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
        $html .= $this->getPsalmSection();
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
        $phpcsErrors = (int)($this->phpcsResults['errors'] ?? 0);
        $psalmIssues = (int)($this->psalmResults['issues'] ?? 0);
        $totalErrors = $phpcsErrors + $psalmIssues;
        $totalWarnings = (int)($this->phpcsResults['warnings'] ?? 0);
        /** @psalm-suppress MixedAssignment */
        $complexity = (float)($this->phpMetricsResults['complexity'] ?? 0.0);
        /** @psalm-suppress MixedArgument */
        $duplicates = count($this->phpcpdResults['duplicates'] ?? []);

        /** @psalm-suppress MixedArgument */
        $formattedComplexity = number_format($complexity, 2);
        /** @psalm-suppress MixedArgument */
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
        /** @psalm-suppress MixedAssignment */
        $errors = (int)($this->phpcsResults['errors'] ?? 0);
        /** @psalm-suppress MixedAssignment */
        $warnings = (int)($this->phpcsResults['warnings'] ?? 0);
        /** @psalm-suppress MixedArgument */
        $status = $this->getPhpcsStatus($errors, $warnings);
        /** @psalm-suppress MixedAssignment */
        $issues = $this->phpcsResults['issues'] ?? [];

        $issuesHtml = '';
        /** @psalm-suppress RiskyTruthyFalsyComparison */
        if (!empty($issues)) {
            $issuesHtml = '<input type="text" class="search-box" onkeyup="filterTable(\'phpcs-table\', this.value)" ' .
                         'placeholder="Filter issues by file or message...">';
            $issuesHtml .= '<table id="phpcs-table"><thead><tr><th>File</th><th>Line</th><th>Type</th>' .
                          '<th>Message</th></tr></thead><tbody>';
            /** @psalm-suppress MixedAssignment */
            foreach ($issues as $issue) {
                /** @var array{type: string, file: string, line: int, message: string} $issue */
                $typeClass = $issue['type'] === 'ERROR' ? 'error' : 'warning';
                $issuesHtml .= "<tr><td>{$issue['file']}</td><td>{$issue['line']}</td>" .
                              "<td><span class='{$typeClass}'>{$issue['type']}</span></td>" .
                              "<td>{$issue['message']}</td></tr>";
            }
            $issuesHtml .= '</tbody></table>';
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

    private function getPsalmSection(): string
    {
        /** @psalm-suppress MixedAssignment */
        $issues = (int)($this->psalmResults['issues'] ?? 0);
        /** @psalm-suppress MixedArgument */
        $status = $this->getPsalmStatus($issues);
        /** @psalm-suppress MixedAssignment */
        $issueDetails = $this->psalmResults['issueDetails'] ?? [];

        $issuesHtml = '';
        /** @psalm-suppress RiskyTruthyFalsyComparison */
        if (!empty($issueDetails)) {
            $issuesHtml = '<input type="text" class="search-box" onkeyup="filterTable(\'psalm-table\', this.value)" ' .
                         'placeholder="Filter issues by file or message...">';
            $issuesHtml .= '<table id="psalm-table"><thead><tr><th>File</th><th>Line</th><th>Severity</th>' .
                          '<th>Message</th></tr></thead><tbody>';
            /** @psalm-suppress MixedAssignment */
            foreach ($issueDetails as $issue) {
                /** @var array{file: string, line: int, severity: string, message: string} $issue */
                $issuesHtml .= "<tr><td>{$issue['file']}</td><td>{$issue['line']}</td>" .
                              "<td><span class='error'>{$issue['severity']}</span></td>" .
                              "<td>{$issue['message']}</td></tr>";
            }
            $issuesHtml .= '</tbody></table>';
        }

        $statusText = $issues > 0 ? "{$issues} Issues" : "No Issues";

        return <<<HTML
        <section class="section">
            <div class="section-header" onclick="toggleSection('psalm-content')">
                <h2>
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" 
                         fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" 
                         stroke-linejoin="round">
                        <path d="M17.5 19H9a7 7 0 1 1 6.71-9h1.79a4.5 4.5 0 1 1 0 9Z"></path>
                    </svg>
                    Static Code Analysis
                </h2>
                <div>
                    <span class="status-badge {$status}">{$statusText}</span>
                    <span class="chevron">›</span>
                </div>
            </div>
            <div id="psalm-content" class="section-content">
                <p>Found {$issues} issues.</p>
                {$issuesHtml}
            </div>
        </section>
HTML;
    }

    private function getPhpMetricsSection(): string
    {
        /** @psalm-suppress MixedAssignment */
        $complexity = (float)($this->phpMetricsResults['complexity'] ?? 0.0);
        /** @psalm-suppress MixedAssignment */
        $functions = (int)($this->phpMetricsResults['functions'] ?? 0);
        /** @psalm-suppress MixedArgument */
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

    private function getPhpcpdSection(): string
    {
        /** @psalm-suppress MixedAssignment */
        $duplicates = $this->phpcpdResults['duplicates'] ?? [];
        /** @psalm-suppress MixedArgument */
        $count = count($duplicates);
        $status = $this->getDuplicateStatus($count);

        $duplicatesHtml = '';
        /** @psalm-suppress RiskyTruthyFalsyComparison */
        if (!empty($duplicates)) {
                        $duplicatesHtml = '<input type="text" class="search-box" ' .
                'onkeyup="filterTable(\'phpcpd-table\', this.value)" ' .
                'placeholder="Filter duplicates by file...">';
            $duplicatesHtml .= '<table id="phpcpd-table"><thead><tr><th>Duplication</th><th>File A</th>' .
                              '<th>File B</th></tr></thead><tbody>';
            /** @psalm-suppress MixedAssignment */
            foreach ($duplicates as $duplicate) {
                /** @var array{lines: int, file1: string, file2: string, startLine1: int, startLine2: int} $duplicate */
                $duplicatesHtml .= "<tr><td>{$duplicate['lines']} lines duplicated</td>" .
                                  "<td>{$duplicate['file1']}:{$duplicate['startLine1']}</td>" .
                                  "<td>{$duplicate['file2']}:{$duplicate['startLine2']}</td></tr>";
            }
            $duplicatesHtml .= '</tbody></table>';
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

    private function getOverallStatus(int $errors, int $warnings, float $complexity, int $duplicates): array
    {
        $phpcsStatus = $errors === 0 ? 'success' : ($errors <= 5 ? 'warning' : 'danger');
        $warningsStatus = $warnings === 0 ? 'success' : ($warnings <= 10 ? 'warning' : 'danger');
        $complexityStatus = $complexity <= 10 ? 'success' : ($complexity <= 20 ? 'warning' : 'danger');
        $duplicatesStatus = $duplicates === 0 ? 'success' : ($duplicates <= 5 ? 'warning' : 'danger');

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

    private function getPsalmStatus(int $issues): string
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

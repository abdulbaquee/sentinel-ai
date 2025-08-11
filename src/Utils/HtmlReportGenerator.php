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
        $functions = (int)($this->phpMetricsResults['functions'] ?? 0);

        /** @psalm-suppress MixedArgument */
        $formattedComplexity = number_format($complexity, 2);
        /** @psalm-suppress MixedArgument */
        $overallStatus = $this->getOverallStatus($totalErrors, $totalWarnings, $complexity, $duplicates);

        // Calculate additional metrics
        $totalIssues = $totalErrors + $totalWarnings + $duplicates;
        $codeQualityScore = $this->calculateCodeQualityScore($totalErrors, $totalWarnings, $complexity, $duplicates, $functions);
        $riskLevel = $this->calculateRiskLevel($totalErrors, $complexity, $duplicates);
        $maintenanceIndex = $this->calculateMaintenanceIndex($complexity, $totalErrors, $totalWarnings);

        // Get file statistics
        $fileStats = $this->calculateFileStatistics();

        // Get issue distribution
        $issueDistribution = $this->getIssueDistribution();

        // Generate trend indicators (simplified - in production you'd compare with previous reports)
        $trends = $this->generateTrendIndicators();

        return <<<HTML
        <section class="summary">
            <h2>📊 Comprehensive Analysis Summary</h2>
            
            <!-- Primary Metrics Grid -->
            <div class="summary-grid">
                <div class="summary-card primary">
                    <div class="value {$overallStatus['phpcs']}">{$totalErrors}</div>
                    <div class="label">Critical Errors</div>
                    <div class="trend">{$trends['errors']}</div>
                </div>
                <div class="summary-card primary">
                    <div class="value {$overallStatus['warnings']}">{$totalWarnings}</div>
                    <div class="label">Warnings</div>
                    <div class="trend">{$trends['warnings']}</div>
                </div>
                <div class="summary-card primary">
                    <div class="value {$overallStatus['complexity']}">{$formattedComplexity}</div>
                    <div class="label">Avg. Complexity</div>
                    <div class="trend">{$trends['complexity']}</div>
                </div>
                <div class="summary-card primary">
                    <div class="value {$overallStatus['duplicates']}">{$duplicates}</div>
                    <div class="label">Duplicate Blocks</div>
                    <div class="trend">{$trends['duplicates']}</div>
                </div>
            </div>

            <!-- Quality Metrics Grid -->
            <div class="quality-metrics">
                <h3>🎯 Quality Metrics</h3>
                <div class="metrics-grid">
                    <div class="metric-card">
                        <div class="metric-value quality-score-{$codeQualityScore['grade']}">{$codeQualityScore['score']}%</div>
                        <div class="metric-label">Code Quality Score</div>
                        <div class="metric-grade">Grade: {$codeQualityScore['grade']}</div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-value risk-{$riskLevel['level']}">{$riskLevel['level']}</div>
                        <div class="metric-label">Risk Level</div>
                        <div class="metric-description">{$riskLevel['description']}</div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-value maintenance-{$maintenanceIndex['level']}">{$maintenanceIndex['score']}</div>
                        <div class="metric-label">Maintenance Index</div>
                        <div class="metric-description">{$maintenanceIndex['description']}</div>
                    </div>
                    <div class="metric-card">
                        <div class="metric-value">{$totalIssues}</div>
                        <div class="metric-label">Total Issues</div>
                        <div class="metric-description">All detected problems</div>
                    </div>
                </div>
            </div>

            <!-- File & Code Statistics -->
            <div class="code-statistics">
                <h3>📈 Code Statistics</h3>
                <div class="stats-grid">
                    <div class="stat-item">
                        <span class="stat-value">{$fileStats['total_files']}</span>
                        <span class="stat-label">Files Analyzed</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-value">{$fileStats['files_with_issues']}</span>
                        <span class="stat-label">Files with Issues</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-value">{$functions}</span>
                        <span class="stat-label">Functions</span>
                    </div>
                    <div class="stat-item">
                        <span class="stat-value">{$fileStats['issue_density']}</span>
                        <span class="stat-label">Issues per File</span>
                    </div>
                </div>
            </div>

            <!-- Issue Distribution -->
            <div class="issue-distribution">
                <h3>🔍 Issue Distribution</h3>
                <div class="distribution-chart">
                    <div class="distribution-item">
                        <div class="distribution-bar">
                            <div class="bar-fill error" style="width: {$issueDistribution['errors_percentage']}%"></div>
                        </div>
                        <span class="distribution-label">Errors ({$issueDistribution['errors_percentage']}%)</span>
                    </div>
                    <div class="distribution-item">
                        <div class="distribution-bar">
                            <div class="bar-fill warning" style="width: {$issueDistribution['warnings_percentage']}%"></div>
                        </div>
                        <span class="distribution-label">Warnings ({$issueDistribution['warnings_percentage']}%)</span>
                    </div>
                    <div class="distribution-item">
                        <div class="distribution-bar">
                            <div class="bar-fill duplicate" style="width: {$issueDistribution['duplicates_percentage']}%"></div>
                        </div>
                        <span class="distribution-label">Duplicates ({$issueDistribution['duplicates_percentage']}%)</span>
                    </div>
                </div>
            </div>

            <!-- Recommendations -->
            <div class="recommendations">
                <h3>💡 Key Recommendations</h3>
                <div class="recommendation-list">
                    {$this->generateRecommendations($totalErrors, $totalWarnings, $complexity, $duplicates)}
                </div>
            </div>

            <!-- Project Information -->
            <div class="project-meta">
                <div class="meta-grid">
                    <div class="meta-item">
                        <strong>Project:</strong> <span>{$this->projectName}</span>
                    </div>
                    <div class="meta-item">
                        <strong>Path:</strong> <span>{$this->analysisPath}</span>
                    </div>
                    <div class="meta-item">
                        <strong>Date:</strong> <span>{$this->timestamp}</span>
                    </div>
                    <div class="meta-item">
                        <strong>Status:</strong> 
                        <span class="status-badge {$overallStatus['overall']}">{$this->getOverallStatusText($overallStatus['overall'])}</span>
                    </div>
                </div>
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
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21.21 15.89A10 10 0 1 1 8 2.83"></path><path d="M22 12A10 10 0 0 0 12 2v10z"></path></svg>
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
            $duplicatesHtml = '<input type="text" class="search-box" onkeyup="filterTable(\'phpcpd-table\', this.value)" ' .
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
                    <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0-18 0Z"></path><path d="M8 8.5a.5.5 0 1 0-1 0a.5.5 0 0 0 1 0Z"></path><path d="M17 8.5a.5.5 0 1 0-1 0a.5.5 0 0 0 1 0Z"></path><path d="M12 16h.01"></path></svg>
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

    /**
     * Calculate code quality score (0-100)
     */
    private function calculateCodeQualityScore(int $errors, int $warnings, float $complexity, int $duplicates, int $functions): array
    {
        $score = 100;

        // Deduct points for errors (more severe)
        $score -= $errors * 5;

        // Deduct points for warnings (less severe)
        $score -= $warnings * 2;

        // Deduct points for high complexity
        if ($complexity > 10) {
            $score -= ($complexity - 10) * 3;
        }

        // Deduct points for duplicates
        $score -= $duplicates * 4;

        // Ensure score doesn't go below 0
        $score = max(0, $score);

        // Determine grade
        $grade = 'F';
        if ($score >= 90) {
            $grade = 'A';
        } elseif ($score >= 80) {
            $grade = 'B';
        } elseif ($score >= 70) {
            $grade = 'C';
        } elseif ($score >= 60) {
            $grade = 'D';
        }

        return [
            'score' => round($score),
            'grade' => $grade
        ];
    }

    /**
     * Calculate risk level based on code metrics
     */
    private function calculateRiskLevel(int $errors, float $complexity, int $duplicates): array
    {
        $risk = 0;

        // High risk factors
        if ($errors > 10) {
            $risk += 3;
        } elseif ($errors > 5) {
            $risk += 2;
        } elseif ($errors > 0) {
            $risk += 1;
        }

        if ($complexity > 20) {
            $risk += 3;
        } elseif ($complexity > 10) {
            $risk += 2;
        } elseif ($complexity > 5) {
            $risk += 1;
        }

        if ($duplicates > 10) {
            $risk += 2;
        } elseif ($duplicates > 5) {
            $risk += 1;
        }

        $level = 'LOW';
        $description = 'Code is stable and maintainable';

        if ($risk >= 6) {
            $level = 'HIGH';
            $description = 'Immediate attention required';
        } elseif ($risk >= 3) {
            $level = 'MEDIUM';
            $description = 'Some issues need addressing';
        }

        return [
            'level' => $level,
            'description' => $description
        ];
    }

    /**
     * Calculate maintenance index
     */
    private function calculateMaintenanceIndex(float $complexity, int $errors, int $warnings): array
    {
        $totalIssues = $errors + $warnings;

        // Simple maintenance index calculation
        $index = 100 - ($complexity * 2) - ($totalIssues * 1.5);
        $index = max(0, min(100, $index));

        $level = 'poor';
        $description = 'High maintenance effort required';

        if ($index >= 80) {
            $level = 'excellent';
            $description = 'Low maintenance effort';
        } elseif ($index >= 60) {
            $level = 'good';
            $description = 'Moderate maintenance effort';
        } elseif ($index >= 40) {
            $level = 'fair';
            $description = 'Some maintenance required';
        }

        return [
            'score' => round($index),
            'level' => $level,
            'description' => $description
        ];
    }

    /**
     * Calculate file statistics
     */
    private function calculateFileStatistics(): array
    {
        $totalFiles = 0;
        $filesWithIssues = 0;

        // Count files from PHPCS results
        if (!empty($this->phpcsResults['issues'])) {
            $phpcsFiles = [];
            foreach ($this->phpcsResults['issues'] as $issue) {
                $phpcsFiles[$issue['file'] ?? ''] = true;
            }
            $totalFiles += count($phpcsFiles);
            $filesWithIssues += count($phpcsFiles);
        }

        // Count files from Psalm results
        if (!empty($this->psalmResults['issueDetails'])) {
            $psalmFiles = [];
            foreach ($this->psalmResults['issueDetails'] as $issue) {
                $psalmFiles[$issue['file'] ?? ''] = true;
            }
            $totalFiles = max($totalFiles, count($psalmFiles));
            $filesWithIssues += count($psalmFiles);
        }

        // Count files from duplicates
        if (!empty($this->phpcpdResults['duplicates'])) {
            $duplicateFiles = [];
            foreach ($this->phpcpdResults['duplicates'] as $duplicate) {
                $duplicateFiles[$duplicate['file1'] ?? ''] = true;
                $duplicateFiles[$duplicate['file2'] ?? ''] = true;
            }
            $filesWithIssues += count($duplicateFiles);
        }

        // Estimate total files if we don't have an exact count
        if ($totalFiles === 0) {
            $totalFiles = max(1, $filesWithIssues); // At least the files with issues
        }

        $issueDensity = $totalFiles > 0 ? round(($this->getTotalIssues() / $totalFiles), 2) : 0;

        return [
            'total_files' => $totalFiles,
            'files_with_issues' => min($filesWithIssues, $totalFiles),
            'issue_density' => $issueDensity
        ];
    }

    /**
     * Get total issues count
     */
    private function getTotalIssues(): int
    {
        $errors = (int)($this->phpcsResults['errors'] ?? 0);
        $warnings = (int)($this->phpcsResults['warnings'] ?? 0);
        $psalmIssues = (int)($this->psalmResults['issues'] ?? 0);
        $duplicates = count($this->phpcpdResults['duplicates'] ?? []);

        return $errors + $warnings + $psalmIssues + $duplicates;
    }

    /**
     * Get issue distribution percentages
     */
    private function getIssueDistribution(): array
    {
        $errors = (int)($this->phpcsResults['errors'] ?? 0) + (int)($this->psalmResults['issues'] ?? 0);
        $warnings = (int)($this->phpcsResults['warnings'] ?? 0);
        $duplicates = count($this->phpcpdResults['duplicates'] ?? []);
        $total = $errors + $warnings + $duplicates;

        if ($total === 0) {
            return [
                'errors_percentage' => 0,
                'warnings_percentage' => 0,
                'duplicates_percentage' => 0
            ];
        }

        return [
            'errors_percentage' => round(($errors / $total) * 100),
            'warnings_percentage' => round(($warnings / $total) * 100),
            'duplicates_percentage' => round(($duplicates / $total) * 100)
        ];
    }

    /**
     * Generate trend indicators (simplified)
     */
    private function generateTrendIndicators(): array
    {
        // In a real implementation, you'd compare with previous reports
        // For now, we'll return neutral indicators
        return [
            'errors' => '📊',
            'warnings' => '📊',
            'complexity' => '📊',
            'duplicates' => '📊'
        ];
    }

    /**
     * Generate actionable recommendations
     */
    private function generateRecommendations(int $errors, int $warnings, float $complexity, int $duplicates): string
    {
        $recommendations = [];

        if ($errors > 0) {
            $recommendations[] = "🔴 <strong>Critical:</strong> Fix {$errors} error" . ($errors > 1 ? 's' : '') . " immediately";
        }

        if ($warnings > 10) {
            $recommendations[] = "🟡 <strong>Important:</strong> Address {$warnings} warnings to improve code quality";
        }

        if ($complexity > 15) {
            $recommendations[] = "🔄 <strong>Refactor:</strong> High complexity ({$complexity}) - consider breaking down complex functions";
        }

        if ($duplicates > 5) {
            $recommendations[] = "📋 <strong>Consolidate:</strong> {$duplicates} duplicate code blocks found - extract common functionality";
        }

        if (empty($recommendations)) {
            $recommendations[] = "✅ <strong>Great job!</strong> Code quality looks good. Continue monitoring for improvements";
        }

        // Add general recommendations
        $recommendations[] = "📝 <strong>Best Practice:</strong> Run analysis regularly as part of your development workflow";
        $recommendations[] = "🔍 <strong>Monitor:</strong> Set up automated quality gates in your CI/CD pipeline";

        return '<div class="recommendation-item">' . implode('</div><div class="recommendation-item">', $recommendations) . '</div>';
    }

    /**
     * Get overall status text
     */
    private function getOverallStatusText(string $status): string
    {
        return match ($status) {
            'success' => 'Excellent Quality',
            'warning' => 'Needs Improvement',
            'danger' => 'Action Required',
            default => 'Unknown Status'
        };
    }
}

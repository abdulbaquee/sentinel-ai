<?php

namespace Sentinel\Command;

use Sentinel\Runner\DependencyAnalyzerRunner;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'dependencies',
    description: 'Analyzes project dependencies for security vulnerabilities, outdated packages, and license issues.',
)]
class DependenciesCommand extends BaseCommand
{
    protected function configure(): void
    {
        $this
            ->addArgument('path', null, 'The path to the project directory (optional, defaults to current directory)', '.')
            ->addOption('timeout', 't', InputOption::VALUE_REQUIRED, 'The timeout for the process in seconds.', 300)
            ->addOption('format', 'f', InputOption::VALUE_REQUIRED, 'Output format (table, json)', 'table')
            ->addOption('only-security', null, InputOption::VALUE_NONE, 'Show only security-related issues')
            ->addOption('only-outdated', null, InputOption::VALUE_NONE, 'Show only outdated packages')
            ->addOption('include-dev', null, InputOption::VALUE_NONE, 'Include dev dependencies in analysis')
            ->addOption('report', 'r', InputOption::VALUE_REQUIRED, 'Generate HTML report at specified path', null);
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        /** @var string $path */
        $path = $input->getArgument('path');
        $realpath = realpath($path);

        if ($realpath === false) {
            $io->error("The path '{$path}' does not exist or is not accessible.");
            return Command::FAILURE;
        }

        $io->title('Sentinel AI - Dependency Analysis');
        $io->section('Analyzing Dependencies in: ' . $realpath);

        /** @var int $timeout */
        $timeout = $input->getOption('timeout');
        /** @var string $format */
        $format = $input->getOption('format');
        /** @var bool $onlySecurity */
        $onlySecurity = $input->getOption('only-security');
        /** @var bool $onlyOutdated */
        $onlyOutdated = $input->getOption('only-outdated');
        /** @var string|null $reportPath */
        $reportPath = $input->getOption('report');

        try {
            // Initialize dependency analyzer
            $dependencyAnalyzer = new DependencyAnalyzerRunner($this->projectRoot);

            $io->comment('Running dependency analysis...');
            $results = $dependencyAnalyzer->run($realpath, $timeout);

            // Display results based on format and filters
            $this->displayResults($io, $results, $format, $onlySecurity, $onlyOutdated);

            // Generate HTML report if requested
            if ($reportPath !== null) {
                $this->generateHtmlReport($io, $results, $reportPath);
            }

            // Return appropriate exit code
            return $results['total_issues'] > 0 ? Command::SUCCESS : Command::SUCCESS;
        } catch (\Exception $e) {
            $io->error('Dependency analysis failed: ' . $e->getMessage());
            return Command::FAILURE;
        }
    }

    /**
     * Display analysis results
     */
    private function displayResults(
        SymfonyStyle $io,
        array $results,
        string $format,
        bool $onlySecurity,
        bool $onlyOutdated
    ): void {
        if ($format === 'json') {
            $io->writeln(json_encode($results, JSON_PRETTY_PRINT));
            return;
        }

        // Display statistics
        $this->displayStatistics($io, $results['statistics']);

        // Display security vulnerabilities
        if (!$onlyOutdated && !empty($results['security_vulnerabilities'])) {
            $this->displaySecurityVulnerabilities($io, $results['security_vulnerabilities']);
        }

        // Display outdated packages
        if (!$onlySecurity && !empty($results['outdated_packages'])) {
            $this->displayOutdatedPackages($io, $results['outdated_packages']);
        }

        // Display license issues
        if (!$onlySecurity && !$onlyOutdated && !empty($results['license_issues'])) {
            $this->displayLicenseIssues($io, $results['license_issues']);
        }

        // Display dependency conflicts
        if (!$onlySecurity && !$onlyOutdated && !empty($results['dependency_conflicts'])) {
            $this->displayDependencyConflicts($io, $results['dependency_conflicts']);
        }

        // Display recommendations
        if (!empty($results['recommendations'])) {
            $this->displayRecommendations($io, $results['recommendations']);
        }

        // Summary
        $this->displaySummary($io, $results);
    }

    /**
     * Display project statistics
     */
    private function displayStatistics(SymfonyStyle $io, array $statistics): void
    {
        $io->section('📊 Project Statistics');

        $rows = [
            ['Total Packages', $statistics['total_packages']],
            ['Direct Dependencies', $statistics['direct_dependencies']],
            ['Dev Dependencies', $statistics['dev_dependencies']],
            ['Outdated Packages', count($statistics) > 0 ? 'Checking...' : '0'],
            ['Known Vulnerabilities', count($statistics) > 0 ? 'Checking...' : '0']
        ];

        $io->table(['Metric', 'Count'], $rows);
    }

    /**
     * Display security vulnerabilities
     */
    private function displaySecurityVulnerabilities(SymfonyStyle $io, array $vulnerabilities): void
    {
        $io->section('🔒 Security Vulnerabilities');

        if (empty($vulnerabilities)) {
            $io->success('No known security vulnerabilities found!');
            return;
        }

        $rows = [];
        foreach ($vulnerabilities as $vuln) {
            $severity = $this->colorSeverity($vuln['severity']);
            $rows[] = [
                $vuln['package'],
                $vuln['title'],
                $severity,
                $vuln['affected_versions'] ?? 'N/A',
                $vuln['cve'] ?? 'N/A'
            ];
        }

        $io->table(['Package', 'Title', 'Severity', 'Affected Versions', 'CVE'], $rows);
    }

    /**
     * Display outdated packages
     */
    private function displayOutdatedPackages(SymfonyStyle $io, array $outdated): void
    {
        $io->section('📦 Outdated Packages');

        if (empty($outdated)) {
            $io->success('All packages are up to date!');
            return;
        }

        $rows = [];
        foreach ($outdated as $package) {
            $updateType = $this->colorUpdateType($package['update_type']);
            $rows[] = [
                $package['package'],
                $package['current_version'],
                $package['latest_version'],
                $updateType
            ];
        }

        $io->table(['Package', 'Current', 'Latest', 'Update Type'], $rows);
    }

    /**
     * Display license issues
     */
    private function displayLicenseIssues(SymfonyStyle $io, array $licenseIssues): void
    {
        $io->section('⚖️ License Issues');

        if (empty($licenseIssues)) {
            $io->success('No license compatibility issues found!');
            return;
        }

        $rows = [];
        foreach ($licenseIssues as $issue) {
            $rows[] = [
                $issue['package'],
                $issue['license'],
                $issue['message'],
                $issue['recommendation']
            ];
        }

        $io->table(['Package', 'License', 'Issue', 'Recommendation'], $rows);
    }

    /**
     * Display dependency conflicts
     */
    private function displayDependencyConflicts(SymfonyStyle $io, array $conflicts): void
    {
        $io->section('⚠️ Dependency Conflicts');

        if (empty($conflicts)) {
            $io->success('No dependency conflicts found!');
            return;
        }

        foreach ($conflicts as $conflict) {
            $io->warning($conflict['message']);
            if (!empty($conflict['details'])) {
                $io->text($conflict['details']);
            }
        }
    }

    /**
     * Display recommendations
     */
    private function displayRecommendations(SymfonyStyle $io, array $recommendations): void
    {
        $io->section('💡 Recommendations');

        foreach ($recommendations as $rec) {
            $priority = $this->colorPriority($rec['priority']);
            $io->text(sprintf(
                '<options=bold>%s</> [%s]: %s',
                $rec['type'],
                $priority,
                $rec['message']
            ));

            if (!empty($rec['action'])) {
                $io->text('   → ' . $rec['action']);
            }
            $io->newLine();
        }
    }

    /**
     * Display summary
     */
    private function displaySummary(SymfonyStyle $io, array $results): void
    {
        $io->section('📋 Summary');

        $totalIssues = $results['total_issues'];
        $securityCount = count($results['security_vulnerabilities']);
        $outdatedCount = count($results['outdated_packages']);
        $licenseCount = count($results['license_issues']);

        if ($totalIssues === 0) {
            $io->success('🎉 No critical issues found! Your dependencies look good.');
        } else {
            $io->warning(sprintf('Found %d issue(s) requiring attention:', $totalIssues));

            if ($securityCount > 0) {
                $io->text(sprintf('  • %d security vulnerabilit%s', $securityCount, $securityCount === 1 ? 'y' : 'ies'));
            }
            if ($outdatedCount > 0) {
                $io->text(sprintf('  • %d outdated package%s', $outdatedCount, $outdatedCount === 1 ? '' : 's'));
            }
            if ($licenseCount > 0) {
                $io->text(sprintf('  • %d license issue%s', $licenseCount, $licenseCount === 1 ? '' : 's'));
            }
        }
    }

    /**
     * Generate HTML report
     */
    private function generateHtmlReport(SymfonyStyle $io, array $results, string $reportPath): void
    {
        $io->comment('Generating HTML report...');

        // Create report directory if it doesn't exist
        $directory = dirname($reportPath);
        if (!is_dir($directory)) {
            mkdir($directory, 0755, true);
        }

        // Generate HTML content
        $html = $this->generateHtmlContent($results);

        // Write HTML file
        if (file_put_contents($reportPath, $html) !== false) {
            $io->success('HTML report generated: ' . $reportPath);
        } else {
            $io->error('Failed to generate HTML report');
        }
    }

    /**
     * Generate HTML content for the report
     */
    private function generateHtmlContent(array $results): string
    {
        $timestamp = date('Y-m-d H:i:s');
        $totalIssues = $results['total_issues'];

        $html = <<<HTML
<!DOCTYPE html>
<html>
<head>
    <title>Sentinel AI - Dependency Analysis Report</title>
    <style>
        body { font-family: Arial, sans-serif; margin: 20px; }
        .header { background: #f8f9fa; padding: 20px; border-radius: 5px; margin-bottom: 20px; }
        .section { margin: 20px 0; }
        .stats { display: flex; gap: 20px; margin: 20px 0; }
        .stat-card { background: #f8f9fa; padding: 15px; border-radius: 5px; text-align: center; }
        table { border-collapse: collapse; width: 100%; margin: 10px 0; }
        th, td { border: 1px solid #ddd; padding: 8px; text-align: left; }
        th { background-color: #f2f2f2; }
        .severity-critical { color: #dc3545; font-weight: bold; }
        .severity-high { color: #fd7e14; font-weight: bold; }
        .severity-medium { color: #ffc107; font-weight: bold; }
        .severity-low { color: #28a745; }
        .update-major { color: #dc3545; font-weight: bold; }
        .update-minor { color: #ffc107; }
        .update-patch { color: #28a745; }
    </style>
</head>
<body>
    <div class="header">
        <h1>🛡️ Sentinel AI - Dependency Analysis Report</h1>
        <p>Generated on: {$timestamp}</p>
        <p>Total Issues Found: <strong>{$totalIssues}</strong></p>
    </div>
HTML;

        // Add statistics
        $stats = $results['statistics'];
        $html .= <<<HTML
    <div class="section">
        <h2>📊 Project Statistics</h2>
        <div class="stats">
            <div class="stat-card">
                <h3>{$stats['total_packages']}</h3>
                <p>Total Packages</p>
            </div>
            <div class="stat-card">
                <h3>{$stats['direct_dependencies']}</h3>
                <p>Direct Dependencies</p>
            </div>
            <div class="stat-card">
                <h3>{$stats['dev_dependencies']}</h3>
                <p>Dev Dependencies</p>
            </div>
        </div>
    </div>
HTML;

        // Add sections for each type of issue
        if (!empty($results['security_vulnerabilities'])) {
            $html .= $this->generateSecuritySection($results['security_vulnerabilities']);
        }

        if (!empty($results['outdated_packages'])) {
            $html .= $this->generateOutdatedSection($results['outdated_packages']);
        }

        if (!empty($results['license_issues'])) {
            $html .= $this->generateLicenseSection($results['license_issues']);
        }

        if (!empty($results['recommendations'])) {
            $html .= $this->generateRecommendationsSection($results['recommendations']);
        }

        $html .= '</body></html>';

        return $html;
    }

    private function generateSecuritySection(array $vulnerabilities): string
    {
        $html = '<div class="section"><h2>🔒 Security Vulnerabilities</h2><table><tr><th>Package</th><th>Title</th><th>Severity</th><th>CVE</th></tr>';

        foreach ($vulnerabilities as $vuln) {
            $severityClass = 'severity-' . $vuln['severity'];
            $html .= sprintf(
                '<tr><td>%s</td><td>%s</td><td class="%s">%s</td><td>%s</td></tr>',
                htmlspecialchars($vuln['package']),
                htmlspecialchars($vuln['title']),
                $severityClass,
                strtoupper($vuln['severity']),
                htmlspecialchars($vuln['cve'] ?? 'N/A')
            );
        }

        $html .= '</table></div>';
        return $html;
    }

    private function generateOutdatedSection(array $outdated): string
    {
        $html = '<div class="section"><h2>📦 Outdated Packages</h2><table><tr><th>Package</th><th>Current</th><th>Latest</th><th>Update Type</th></tr>';

        foreach ($outdated as $package) {
            $updateClass = 'update-' . $package['update_type'];
            $html .= sprintf(
                '<tr><td>%s</td><td>%s</td><td>%s</td><td class="%s">%s</td></tr>',
                htmlspecialchars($package['package']),
                htmlspecialchars($package['current_version']),
                htmlspecialchars($package['latest_version']),
                $updateClass,
                strtoupper($package['update_type'])
            );
        }

        $html .= '</table></div>';
        return $html;
    }

    private function generateLicenseSection(array $licenseIssues): string
    {
        $html = '<div class="section"><h2>⚖️ License Issues</h2><table><tr><th>Package</th><th>License</th><th>Issue</th></tr>';

        foreach ($licenseIssues as $issue) {
            $html .= sprintf(
                '<tr><td>%s</td><td>%s</td><td>%s</td></tr>',
                htmlspecialchars($issue['package']),
                htmlspecialchars($issue['license']),
                htmlspecialchars($issue['message'])
            );
        }

        $html .= '</table></div>';
        return $html;
    }

    private function generateRecommendationsSection(array $recommendations): string
    {
        $html = '<div class="section"><h2>💡 Recommendations</h2><ul>';

        foreach ($recommendations as $rec) {
            $html .= sprintf(
                '<li><strong>%s</strong> [%s]: %s<br><em>%s</em></li>',
                htmlspecialchars($rec['type']),
                strtoupper($rec['priority']),
                htmlspecialchars($rec['message']),
                htmlspecialchars($rec['action'] ?? '')
            );
        }

        $html .= '</ul></div>';
        return $html;
    }

    /**
     * Color severity levels for console output
     */
    private function colorSeverity(string $severity): string
    {
        $colors = [
            'critical' => '<fg=red;options=bold>CRITICAL</>',
            'high' => '<fg=red>HIGH</>',
            'medium' => '<fg=yellow>MEDIUM</>',
            'low' => '<fg=green>LOW</>'
        ];

        return $colors[$severity] ?? $severity;
    }

    /**
     * Color update types for console output
     */
    private function colorUpdateType(string $updateType): string
    {
        $colors = [
            'major' => '<fg=red;options=bold>MAJOR</>',
            'minor' => '<fg=yellow>MINOR</>',
            'patch' => '<fg=green>PATCH</>'
        ];

        return $colors[$updateType] ?? $updateType;
    }

    /**
     * Color priority levels for console output
     */
    private function colorPriority(string $priority): string
    {
        $colors = [
            'high' => '<fg=red;options=bold>HIGH</>',
            'medium' => '<fg=yellow>MEDIUM</>',
            'low' => '<fg=green>LOW</>'
        ];

        return $colors[$priority] ?? $priority;
    }
}

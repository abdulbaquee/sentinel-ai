<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * Comprehensive dependency analysis runner
 * Analyzes dependencies for security vulnerabilities, outdated packages, and licensing issues
 */
class DependencyAnalyzerRunner extends BaseRunner
{
    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    /**
     * Run comprehensive dependency analysis
     */
    public function run(string $path, int $timeout): array
    {
        $composerPath = $this->projectRoot . '/composer.json';
        $lockPath = $this->projectRoot . '/composer.lock';

        if (!is_file($composerPath)) {
            throw new RuntimeException('composer.json not found in project root');
        }

        if (!is_file($lockPath)) {
            throw new RuntimeException('composer.lock not found in project root - run "composer install" first');
        }

        // Initialize results structure
        $results = [
            'security_vulnerabilities' => [],
            'outdated_packages' => [],
            'license_issues' => [],
            'dependency_conflicts' => [],
            'statistics' => [
                'total_packages' => 0,
                'direct_dependencies' => 0,
                'dev_dependencies' => 0,
                'outdated_count' => 0,
                'vulnerability_count' => 0
            ],
            'recommendations' => [],
            'total_issues' => 0
        ];

        // Analyze composer.json and composer.lock
        $results = array_merge($results, $this->analyzeComposerFiles($composerPath, $lockPath));

        // Check for security vulnerabilities using composer audit
        $results['security_vulnerabilities'] = $this->runComposerAudit();

        // Check for outdated packages
        $results['outdated_packages'] = $this->runComposerOutdated();

        // Analyze license compatibility
        $results['license_issues'] = $this->analyzeLicenses($lockPath);

        // Check for dependency conflicts
        $results['dependency_conflicts'] = $this->checkDependencyConflicts();

        // Generate recommendations
        $results['recommendations'] = $this->generateRecommendations($results);

        // Calculate total issues
        $results['total_issues'] = count($results['security_vulnerabilities']) +
                                  count($results['outdated_packages']) +
                                  count($results['license_issues']) +
                                  count($results['dependency_conflicts']);

        return $results;
    }

    /**
     * Analyze composer.json and composer.lock files
     */
    private function analyzeComposerFiles(string $composerPath, string $lockPath): array
    {
        $statistics = [
            'total_packages' => 0,
            'direct_dependencies' => 0,
            'dev_dependencies' => 0,
            'outdated_count' => 0,
            'vulnerability_count' => 0
        ];

        // Analyze composer.json
        $composerData = json_decode(file_get_contents($composerPath), true);
        if (is_array($composerData)) {
            $statistics['direct_dependencies'] = count($composerData['require'] ?? []);
            $statistics['dev_dependencies'] = count($composerData['require-dev'] ?? []);
        }

        // Analyze composer.lock
        $lockData = json_decode(file_get_contents($lockPath), true);
        if (is_array($lockData) && isset($lockData['packages'])) {
            $statistics['total_packages'] = count($lockData['packages']) + count($lockData['packages-dev'] ?? []);
        }

        return ['statistics' => $statistics];
    }

    /**
     * Run composer audit to check for security vulnerabilities
     */
    private function runComposerAudit(): array
    {
        $vulnerabilities = [];

        $process = new Process(['composer', 'audit', '--format=json'], $this->projectRoot);
        $process->run();

        if ($process->isSuccessful()) {
            $output = $process->getOutput();
            $auditData = json_decode($output, true);

            if (is_array($auditData) && isset($auditData['advisories'])) {
                foreach ($auditData['advisories'] as $package => $advisories) {
                    foreach ($advisories as $advisory) {
                        $vulnerabilities[] = [
                            'package' => $package,
                            'title' => $advisory['title'] ?? 'Security vulnerability',
                            'cve' => $advisory['cve'] ?? null,
                            'severity' => $this->mapSeverity($advisory['severity'] ?? 'medium'),
                            'affected_versions' => $advisory['affectedVersions'] ?? 'Unknown',
                            'link' => $advisory['link'] ?? null,
                            'source' => 'composer-audit'
                        ];
                    }
                }
            }
        }

        return $vulnerabilities;
    }

    /**
     * Run composer outdated to check for outdated packages
     */
    private function runComposerOutdated(): array
    {
        $outdated = [];

        $process = new Process(['composer', 'outdated', '--direct', '--format=json'], $this->projectRoot);
        $process->run();

        if ($process->isSuccessful()) {
            $output = $process->getOutput();
            $outdatedData = json_decode($output, true);

            if (is_array($outdatedData) && isset($outdatedData['installed'])) {
                foreach ($outdatedData['installed'] as $package) {
                    $outdated[] = [
                        'package' => $package['name'] ?? 'Unknown',
                        'current_version' => $package['version'] ?? 'Unknown',
                        'latest_version' => $package['latest'] ?? 'Unknown',
                        'description' => $package['description'] ?? '',
                        'update_type' => $this->determineUpdateType(
                            $package['version'] ?? '',
                            $package['latest'] ?? ''
                        ),
                        'source' => 'composer-outdated'
                    ];
                }
            }
        }

        return $outdated;
    }

    /**
     * Analyze license compatibility issues
     */
    private function analyzeLicenses(string $lockPath): array
    {
        $licenseIssues = [];
        $problematicLicenses = ['GPL-2.0', 'GPL-3.0', 'AGPL-3.0'];

        $lockData = json_decode(file_get_contents($lockPath), true);
        if (!is_array($lockData) || !isset($lockData['packages'])) {
            return $licenseIssues;
        }

        foreach ($lockData['packages'] as $package) {
            $licenses = $package['license'] ?? [];
            $packageName = $package['name'] ?? 'Unknown';

            foreach ($licenses as $license) {
                if (in_array($license, $problematicLicenses, true)) {
                    $licenseIssues[] = [
                        'package' => $packageName,
                        'license' => $license,
                        'severity' => 'warning',
                        'message' => "Package uses {$license} license which may have compatibility issues",
                        'recommendation' => "Review license compatibility for commercial use"
                    ];
                }
            }
        }

        return $licenseIssues;
    }

    /**
     * Check for dependency conflicts
     */
    private function checkDependencyConflicts(): array
    {
        $conflicts = [];

        // Run composer check-platform-reqs to detect platform issues
        $process = new Process(['composer', 'check-platform-reqs'], $this->projectRoot);
        $process->run();

        if (!$process->isSuccessful()) {
            $conflicts[] = [
                'type' => 'platform',
                'message' => 'Platform requirements not satisfied',
                'details' => $process->getErrorOutput(),
                'severity' => 'error'
            ];
        }

        return $conflicts;
    }

    /**
     * Generate recommendations based on analysis results
     */
    private function generateRecommendations(array $results): array
    {
        $recommendations = [];

        // Security recommendations
        if (!empty($results['security_vulnerabilities'])) {
            $recommendations[] = [
                'type' => 'security',
                'priority' => 'high',
                'message' => 'Update packages with security vulnerabilities immediately',
                'action' => 'Run: composer update'
            ];
        }

        // Outdated packages recommendations
        if (!empty($results['outdated_packages'])) {
            $majorUpdates = array_filter($results['outdated_packages'], function ($pkg) {
                return $pkg['update_type'] === 'major';
            });

            if (!empty($majorUpdates)) {
                $recommendations[] = [
                    'type' => 'maintenance',
                    'priority' => 'medium',
                    'message' => 'Consider upgrading packages with major version updates',
                    'action' => 'Review changelog and test thoroughly before upgrading'
                ];
            }
        }

        // License recommendations
        if (!empty($results['license_issues'])) {
            $recommendations[] = [
                'type' => 'legal',
                'priority' => 'medium',
                'message' => 'Review license compatibility for commercial projects',
                'action' => 'Consult legal team about GPL-licensed dependencies'
            ];
        }

        // Add roave/security-advisories if not present
        $composerData = json_decode(file_get_contents($this->projectRoot . '/composer.json'), true);
        if (!isset($composerData['require-dev']['roave/security-advisories'])) {
            $recommendations[] = [
                'type' => 'security',
                'priority' => 'low',
                'message' => 'Add roave/security-advisories to prevent installing vulnerable packages',
                'action' => 'Run: composer require --dev roave/security-advisories:dev-latest'
            ];
        }

        return $recommendations;
    }

    /**
     * Map severity levels
     */
    private function mapSeverity(string $severity): string
    {
        $severityMap = [
            'critical' => 'critical',
            'high' => 'high',
            'medium' => 'medium',
            'low' => 'low'
        ];

        return $severityMap[strtolower($severity)] ?? 'medium';
    }

    /**
     * Determine update type (patch, minor, major)
     */
    private function determineUpdateType(string $current, string $latest): string
    {
        if (empty($current) || empty($latest)) {
            return 'unknown';
        }

        $currentParts = explode('.', ltrim($current, 'v'));
        $latestParts = explode('.', ltrim($latest, 'v'));

        if (count($currentParts) < 3 || count($latestParts) < 3) {
            return 'unknown';
        }

        if ($currentParts[0] !== $latestParts[0]) {
            return 'major';
        }

        if ($currentParts[1] !== $latestParts[1]) {
            return 'minor';
        }

        return 'patch';
    }
}

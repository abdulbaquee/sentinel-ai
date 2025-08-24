<?php

namespace Sentinel\Command;

use Sentinel\Utils\HtmlReportGenerator;
use Sentinel\Utils\TempFileCleanupTrait;
use Sentinel\Utils\FileCacheManager;
use Sentinel\Utils\AnalysisService;
use Sentinel\Support\FrameworkDetector;
use Sentinel\Support\PhpStanConfigGenerator;
use Sentinel\Support\FileFinder;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;
use Exception;

#[AsCommand(
    name: 'analyze',
    description: 'Analyzes a given directory for code quality issues.',
)]
class AnalyzeCommand extends BaseCommand
{
    use TempFileCleanupTrait;

    protected function configure(): void
    {
        $this->configureCommonOptions();
        $this->addOption(
            'min-lines',
            'l',
            InputOption::VALUE_REQUIRED,
            'PHPCpd: Minimum number of identical lines to consider a clone.',
            5
        );
        $this->addOption(
            'html-report',
            null,
            InputOption::VALUE_REQUIRED,
            'Generate additional HTML report at custom location ' .
                '(reports are automatically generated in sentinel-ai-reports/YYYY-MM-DD/).'
        );
        $this->addOption(
            'security',
            null,
            InputOption::VALUE_NONE,
            'Enable security vulnerability analysis (CVE database integration, dependency scanning)'
        );
        $this->addOption(
            'custom-rules',
            null,
            InputOption::VALUE_NONE,
            'Enable custom rules analysis (user-defined analysis rules)'
        );
        $this->addOption(
            'architecture',
            null,
            InputOption::VALUE_NONE,
            'Enable architecture analysis (circular dependencies, god classes, etc.)'
        );
        $this->addOption(
            'framework',
            null,
            InputOption::VALUE_REQUIRED,
            'Manually specify the PHP framework (e.g., laravel, symfony) to bypass automatic detection.'
        );

        $this->addCommonCacheOptions();
        $this->addCommonReportOptions();
    }


    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $realpath = $this->validatePath($input, $io);

        if ($realpath === false) {
            return Command::FAILURE;
        }

        $io->title('Sentinel AI');
        $io->section('Analyzing: ' . $realpath);

        // Initialize FileFinder for intelligent file selection
        $io->comment('Searching for relevant PHP files to analyze...');

        // Handle single file vs directory
        $analysisPath = is_file($realpath) ? dirname($realpath) : $realpath;
        $fileFinder = new FileFinder($analysisPath);
        $fileCount = $fileFinder->getPhpFileCount();

        if ($fileCount === 0) {
            $io->error('No PHP files found to analyze in the specified path.');
            return Command::FAILURE;
        }

        $io->text(sprintf('Found %d PHP files to analyze.', $fileCount));

        // Initialize cache manager
        $cacheManager = new FileCacheManager($this->projectRoot);
        $useCache = !$input->getOption('no-cache') && $cacheManager->isCacheEnabled();
        /** @var bool $cacheOnly */
        $cacheOnly = $input->getOption('cache-only');

        if ($useCache) {
            $io->comment('Incremental analysis cache enabled');
            $changedFiles = $cacheManager->getChangedFiles($analysisPath);
            if (!empty($changedFiles)) {
                $io->text('Changed files detected: ' . count($changedFiles));
            } else {
                $io->text('No changed files detected');
            }
        }

        // Initialize results arrays for HTML report
        /** @var array{errors: int, warnings: int, issues: array<mixed>} $phpcsResults */
        $phpcsResults = [];
        /** @var array{issues: int, issueDetails: array<mixed>} $phpStanResults */
        $phpStanResults = [];
        /** @var array{complexity: float, functions: int} $phpMetricsResults */
        $phpMetricsResults = [];
        /** @var array{duplicates: array<mixed>} $phpcpdResults */
        $phpcpdResults = [];

        // These variables are used in generateHtmlReport() calls below

        // --- Run PHPCS ---
        $io->comment('Running PHP_CodeSniffer...');

        $analysisService = new AnalysisService($this->projectRoot);

        // Check cache first
        if ($useCache) {
            $cachedResults = $cacheManager->getCachedResults('phpcs', $analysisPath);
            if ($cachedResults !== null) {
                $io->text('Using cached PHP_CodeSniffer results');
                /** @var array{errors: int, warnings: int, issues: array<mixed>} $phpcsResults */
                $phpcsResults = $cachedResults['results'];

                // Display summary for cached results
                $errors = $phpcsResults['errors'];
                $warnings = $phpcsResults['warnings'];
                $io->writeln(sprintf('PHP_CodeSniffer Results: Found %d errors and %d warnings.', $errors, $warnings));
            } elseif ($cacheOnly) {
                $io->warning('No valid cache found for PHP_CodeSniffer, skipping analysis');
                $phpcsResults = ['errors' => 0, 'warnings' => 0, 'issues' => []];
            } else {
                $io->text('Cache invalid, running PHP_CodeSniffer analysis');
                $phpcsResults = $analysisService->runPhpcsAnalysis($io, $realpath, $input, $cacheManager);
            }
        } else {
            $phpcsResults = $analysisService->runPhpcsAnalysis($io, $realpath, $input, $cacheManager);
        }

        $io->newLine();

        // --- Framework Detection and Configuration ---
        $manualFramework = $input->getOption('framework');
        $frameworkDetector = new FrameworkDetector();
        $frameworkToUse = null;

        if ($manualFramework) {
            $io->comment("Framework specified manually: {$manualFramework}");
            $frameworkToUse = $manualFramework;
        } else {
            $io->comment('Detecting framework...');
            $frameworkToUse = $frameworkDetector->detect($realpath);
            if ($frameworkToUse) {
                $io->comment("Framework detected: {$frameworkToUse}");
            } else {
                $io->comment('No specific framework detected. Running standard analysis.');
            }
        }

        // --- 2. Run PHPStan ---
        $io->comment('Running PHPStan for static analysis...');

        // Check cache first
        if ($useCache) {
            $cachedResults = $cacheManager->getCachedResults('phpstan', $analysisPath);
            if ($cachedResults !== null) {
                $io->text('Using cached PHPStan results');
                /** @var array{issues: int, issueDetails: array<mixed>} $phpStanResults */
                $phpStanResults = $cachedResults['results'];

                // Display summary for cached results
                $issues = $phpStanResults['issues'];
                $io->writeln(sprintf('PHPStan Results: Found %d issues.', $issues));
            } elseif ($cacheOnly) {
                $io->warning('No valid cache found for PHPStan, skipping analysis');
                $phpStanResults = ['issues' => 0, 'issueDetails' => []];
            } else {
                $io->text('Cache invalid, running PHPStan analysis');
                $phpStanResults = $analysisService->runPhpStanAnalysis(
                    $io,
                    $realpath,
                    $input,
                    $cacheManager,
                    $frameworkToUse
                );
            }
        } else {
            $phpStanResults = $analysisService->runPhpStanAnalysis(
                $io,
                $realpath,
                $input,
                $cacheManager,
                $frameworkToUse
            );
        }
        // --- End of PHPStan Logic ---

        // --- 3. Run PhpMetrics ---
        $io->comment('Running PhpMetrics for complexity analysis...');

        // Check cache first
        if ($useCache) {
            $cachedResults = $cacheManager->getCachedResults('phpmetrics', $analysisPath);
            if ($cachedResults !== null) {
                $io->text('Using cached PhpMetrics results');
                /** @var array{complexity: float, functions: int} $phpMetricsResults */
                $phpMetricsResults = $cachedResults['results'];

                // Display summary for cached results
                $complexity = $phpMetricsResults['complexity'];
                $functions = $phpMetricsResults['functions'];
                $io->writeln(
                    sprintf('PhpMetrics Results: Average complexity %.2f across %d functions.', $complexity, $functions)
                );
            } elseif ($cacheOnly) {
                $io->warning('No valid cache found for PhpMetrics, skipping analysis');
                $phpMetricsResults = ['complexity' => 0.0, 'functions' => 0];
            } else {
                $io->text('Cache invalid, running PhpMetrics analysis');
                $phpMetricsResults = $analysisService->runPhpMetricsAnalysis($io, $realpath, $input, $cacheManager);
            }
        } else {
            $phpMetricsResults = $analysisService->runPhpMetricsAnalysis($io, $realpath, $input, $cacheManager);
        }
        // --- End of PhpMetrics Logic ---

        // --- 4. Run PHPCpd ---
        $io->comment('Running PHPCpd for duplicated code detection...');

        // Check cache first
        if ($useCache) {
            $cachedResults = $cacheManager->getCachedResults('phpcpd', $analysisPath);
            if ($cachedResults !== null) {
                $io->text('Using cached PHPCpd results');
                /** @var array{duplicates: array<mixed>} $phpcpdResults */
                $phpcpdResults = $cachedResults['results'];

                // Display summary for cached results
                $duplicates = $phpcpdResults['duplicates'];
                $duplicateCount = count($duplicates);
                $io->writeln(sprintf('PHPCpd Results: Found %d duplicated code blocks.', $duplicateCount));
            } elseif ($cacheOnly) {
                $io->warning('No valid cache found for PHPCpd, skipping analysis');
                $phpcpdResults = ['duplicates' => []];
            } else {
                $io->text('Cache invalid, running PHPCpd analysis');
                $phpcpdResults = $analysisService->runPhpcpdAnalysis(
                    $io,
                    $realpath,
                    $input,
                    $cacheManager,
                    $fileFinder
                );
            }
        } else {
            $phpcpdResults = $analysisService->runPhpcpdAnalysis(
                $io,
                $realpath,
                $input,
                $cacheManager,
                $fileFinder
            );
        }
        // --- End of PHPCpd Logic ---

        // --- 5. Run Security Analysis (if enabled) ---
        /** @var array{vulnerabilities: array<mixed>, outdated_packages: array<mixed>, security_issues: array<mixed>, total_issues: int} $securityResults */
        $securityResults = [
            'vulnerabilities' => [],
            'outdated_packages' => [],
            'security_issues' => [],
            'total_issues' => 0
        ];

        if ($input->getOption('security')) {
            $io->comment('Running Security Vulnerability Analysis...');

            // Check cache first
            if ($useCache) {
                $cachedResults = $cacheManager->getCachedResults('security', $analysisPath);
                if ($cachedResults !== null) {
                    $io->text('Using cached Security analysis results');
                    /** @var array{total_issues: int, vulnerabilities: array<mixed>, security_issues: array<mixed>, outdated_packages: array<mixed>} $securityResults */
                    $securityResults = $cachedResults['results'];
                } elseif ($cacheOnly) {
                    $io->warning('No valid cache found for Security analysis, skipping analysis');
                } else {
                    $io->text('Cache invalid, running Security analysis');
                    $securityResults = $analysisService->runSecurityAnalysis($io, $realpath, $input, $cacheManager);
                }
            } else {
                $securityResults = $analysisService->runSecurityAnalysis($io, $realpath, $input, $cacheManager);
            }

            // Display security results
            if ($securityResults['total_issues'] > 0) {
                $io->newLine();
                $io->comment('Security Analysis Results:');
                /** @var int $totalIssues */
                $totalIssues = $securityResults['total_issues'];
                $io->writeln(sprintf('Found %d security issues:', $totalIssues));

                if (!empty($securityResults['vulnerabilities'])) {
                    /** @var array<array-key, mixed> $vulnerabilities */
                    $vulnerabilities = $securityResults['vulnerabilities'];
                    $io->writeln(sprintf('  - %d dependency vulnerabilities', count($vulnerabilities)));
                }
                if (!empty($securityResults['security_issues'])) {
                    /** @var array<array-key, mixed> $securityIssues */
                    $securityIssues = $securityResults['security_issues'];
                    $io->writeln(sprintf('  - %d code security issues', count($securityIssues)));
                }
                if (!empty($securityResults['outdated_packages'])) {
                    /** @var array<array-key, mixed> $outdatedPackages */
                    $outdatedPackages = $securityResults['outdated_packages'];
                    $io->writeln(sprintf('  - %d outdated packages', count($outdatedPackages)));
                }
            } else {
                $io->success('Security Analysis: No security issues found.');
            }
        }

        // --- 6. Run Custom Rules Analysis (if enabled) ---
        /** @var array{issues: array<mixed>, total_issues: int, files_analyzed: int} $customRulesResults */
        $customRulesResults = ['issues' => [], 'total_issues' => 0, 'files_analyzed' => 0];

        if ($input->getOption('custom-rules')) {
            $io->comment('Running Custom Rules Analysis...');
            $customRulesResults = $analysisService->runCustomRulesAnalysis($io, $realpath, $input);

            // Display custom rules results
            if ($customRulesResults['total_issues'] > 0) {
                $io->newLine();
                $io->comment('Custom Rules Analysis Results:');
                /** @var int $totalIssues */
                $totalIssues = $customRulesResults['total_issues'];
                /** @var int $filesAnalyzed */
                $filesAnalyzed = $customRulesResults['files_analyzed'];
                $io->writeln(sprintf('Found %d custom rule violations in %d files:', $totalIssues, $filesAnalyzed));

                $rows = [];
                /** @var array<array<string, mixed>> $issues */
                $issues = $customRulesResults['issues'];
                foreach ($issues as $issue) {
                    /** @var array{file: string, line: int, severity: string, message: string} $issue */
                    $severity = $issue['severity'] === 'error'
                        ? "<error>ERROR</error>"
                        : "<fg=yellow>WARNING</fg=yellow>";
                    $rows[] = [
                        $issue['file'],
                        $issue['line'],
                        $severity,
                        $issue['message']
                    ];
                }
                $io->table(['File', 'Line', 'Severity', 'Message'], $rows);
            } else {
                /** @var int $filesAnalyzed */
                $filesAnalyzed = $customRulesResults['files_analyzed'];
                $io->success(sprintf('Custom Rules Analysis: No violations found in %d files.', $filesAnalyzed));
            }
        }

        // --- 7. Run Architecture Analysis (if enabled) ---
        /** @var array{circular_dependencies: array<mixed>, architecture_issues: array<mixed>, dependency_graph: array<mixed>, total_issues: int} $architectureResults */
        $architectureResults = [
            'circular_dependencies' => [],
            'architecture_issues' => [],
            'dependency_graph' => [],
            'total_issues' => 0
        ];

        if ($input->getOption('architecture')) {
            $io->comment('Running Architecture Analysis...');

            // Check cache first
            if ($useCache) {
                $cachedResults = $cacheManager->getCachedResults('architecture', $realpath);
                if ($cachedResults !== null) {
                    $io->text('Using cached Architecture analysis results');
                    /** @var array{circular_dependencies: array<mixed>, architecture_issues: array<mixed>, dependency_graph: array<mixed>, total_issues: int} $architectureResults */
                    $architectureResults = $cachedResults['results'];
                } elseif ($cacheOnly) {
                    $io->warning('No valid cache found for Architecture analysis, skipping analysis');
                } else {
                    $io->text('Cache invalid, running Architecture analysis');
                    $architectureResults = $analysisService->runArchitectureAnalysis(
                        $io,
                        $realpath,
                        $input,
                        $cacheManager
                    );
                }
            } else {
                $architectureResults = $analysisService->runArchitectureAnalysis(
                    $io,
                    $realpath,
                    $input,
                    $cacheManager
                );
            }

            // Display architecture results
            if ($architectureResults['total_issues'] > 0) {
                $io->newLine();
                $io->comment('Architecture Analysis Results:');
                /** @var int $totalIssues */
                $totalIssues = $architectureResults['total_issues'];
                $io->writeln(sprintf('Found %d architecture issues:', $totalIssues));

                if (!empty($architectureResults['circular_dependencies'])) {
                    /** @var array<array-key, mixed> $circularDeps */
                    $circularDeps = $architectureResults['circular_dependencies'];
                    $io->writeln(sprintf('  - %d circular dependencies', count($circularDeps)));
                }
                if (!empty($architectureResults['architecture_issues'])) {
                    /** @var array<array-key, mixed> $archIssues */
                    $archIssues = $architectureResults['architecture_issues'];
                    $io->writeln(sprintf('  - %d other architecture issues', count($archIssues)));
                }
            } else {
                $io->success('Architecture Analysis: No architecture issues found.');
            }
        }

        // Always generate HTML report automatically
        $htmlReportPath = $this->generateUniqueReportPath($realpath);
        $this->generateHtmlReport(
            $io,
            $realpath,
            /** @var array{errors: int, warnings: int, issues: array} */
            $phpcsResults,
            /** @var array{issues: int, issueDetails: array} */
            $phpStanResults,
            /** @var array{complexity: float, functions: int} */
            $phpMetricsResults,
            /** @var array{duplicates: array} */
            $phpcpdResults,
            $htmlReportPath
        );

        // Open the HTML report in default browser (unless --no-open is specified)
        if (!$input->getOption('no-open')) {
            $this->openHtmlReport($io, $htmlReportPath);
        }

        // Also generate custom HTML report if requested
        /** @var string|null $customHtmlReportPath */
        $customHtmlReportPath = $input->getOption('html-report');
        if ($customHtmlReportPath !== null) {
            $this->generateHtmlReport(
                $io,
                $realpath,
                $phpcsResults,
                $phpStanResults,
                $phpMetricsResults,
                $phpcpdResults,
                $customHtmlReportPath
            );
        }

        $io->success('Analysis complete!');
        return Command::SUCCESS;
    }















    private function generateUniqueReportPath(string $analysisPath): string
    {
        // Create reports directory at project root
        $reportsDir = $this->projectRoot . '/sentinel-ai-reports';
        if (!is_dir($reportsDir)) {
            mkdir($reportsDir, 0755, true);
        }

        // Create date-based subdirectory
        $dateFolder = date('Y-m-d');
        $dateDir = $reportsDir . '/' . $dateFolder;
        if (!is_dir($dateDir)) {
            mkdir($dateDir, 0755, true);
        }

        // Generate unique filename based on analysis path and timestamp
        $timestamp = date('H-i-s');
        $pathHash = substr(md5($analysisPath), 0, 8);

        // Create descriptive filename
        $analysisName = basename($analysisPath);
        if ($analysisName === '.' || $analysisName === $this->projectRoot) {
            $analysisName = 'project';
        }

        $filename = "analysis_{$analysisName}_{$timestamp}_{$pathHash}.html";

        return $dateDir . '/' . $filename;
    }

    private function openHtmlReport(SymfonyStyle $io, string $htmlReportPath): void
    {
        try {
            $absolutePath = realpath($htmlReportPath);
            if ($absolutePath === false) {
                $io->warning('Could not resolve absolute path for HTML report');
                return;
            }

            // Convert to file:// URL
            $fileUrl = 'file://' . $absolutePath;

            // Detect OS and open with appropriate command
            if (PHP_OS_FAMILY === 'Darwin') {
                // macOS
                $process = new Process(['open', $fileUrl]);
            } elseif (PHP_OS_FAMILY === 'Windows') {
                // Windows
                $process = new Process(['cmd', '/c', 'start', '', $fileUrl]);
            } else {
                // Linux and other Unix-like systems
                $process = new Process(['xdg-open', $fileUrl]);
            }

            $process->run();

            if ($process->isSuccessful()) {
                $io->success('HTML report opened in default browser');
            } else {
                $io->warning('Could not open HTML report automatically. Please open manually: ' . $absolutePath);
            }
        } catch (Exception $e) {
            $io->warning('Could not open HTML report automatically: ' . $e->getMessage());
            $io->note('Please open manually: ' . $htmlReportPath);
        }
    }

    /**
     * Generate HTML report for analysis results
     *
     * @param SymfonyStyle $io                The console IO interface
     * @param string       $analysisPath      The path that was analyzed
     * @param array<mixed> $phpcsResults      PHPCS analysis results
     * @param array<mixed> $phpStanResults    PHPStan analysis results
     * @param array<mixed> $phpMetricsResults PhpMetrics analysis results
     * @param array<mixed> $phpcpdResults     PHPCpd analysis results
     * @param string       $htmlReportPath    The path for the HTML report
     *
     * @return void
     */
    private function generateHtmlReport(
        SymfonyStyle $io,
        string $analysisPath,
        array $phpcsResults,
        array $phpStanResults,
        array $phpMetricsResults,
        array $phpcpdResults,
        string $htmlReportPath
    ): void {
        try {
            $projectName = basename($this->projectRoot);

            $generator = new HtmlReportGenerator($projectName, $analysisPath);
            $generator->setPhpcsResults($phpcsResults);
            $generator->setPhpStanResults($phpStanResults);
            $generator->setPhpMetricsResults($phpMetricsResults);
            $generator->setPhpcpdResults($phpcpdResults);

            $html = $generator->generateHtml();

            // Ensure directory exists
            $directory = dirname($htmlReportPath);
            if (!is_dir($directory)) {
                mkdir($directory, 0755, true);
            }

            // Write HTML file
            if (file_put_contents($htmlReportPath, $html) !== false) {
                // Copy CSS file to the same directory as the HTML report
                $generator->copyCssFile($htmlReportPath);
                $io->success("HTML report generated successfully: {$htmlReportPath}");
            } else {
                $io->error("Failed to write HTML report to: {$htmlReportPath}");
            }
        } catch (\Exception $e) {
            $io->error("Failed to generate HTML report: " . $e->getMessage());
        }
    }
}

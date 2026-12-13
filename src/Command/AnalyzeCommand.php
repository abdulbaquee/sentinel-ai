<?php

namespace Sentinel\Command;

use Sentinel\Utils\HtmlReportGenerator;
use Sentinel\Utils\TempFileCleanupTrait;
use Sentinel\Utils\FileCacheManager;
use Sentinel\Utils\AnalysisService;
use Sentinel\Utils\AnalysisStatus;
use Sentinel\Utils\SafeReportWriter;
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
            'security',
            null,
            InputOption::VALUE_NONE,
            'Request security analysis (unavailable in v1.0.7; reports an explicit unavailable status)'
        );
        $this->addOption(
            'custom-rules',
            null,
            InputOption::VALUE_NONE,
            'Enable custom rules analysis (user-defined regex and pattern rules)'
        );
        $this->addOption(
            'architecture',
            null,
            InputOption::VALUE_NONE,
            'Enable experimental heuristic architecture analysis (not verified static analysis)'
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

        try {
            $this->getCommonOptions($input);
        } catch (\RuntimeException $error) {
            $io->error($error->getMessage());
            return Command::INVALID;
        }

        $io->title('WebGrapple Sentinel');
        $io->section('Analyzing: ' . $realpath);
        if (!$input->getOption('cache-only')) {
            $io->note('Analyze trusted projects only. Analyzer configurations and autoloaders can execute PHP.');
        }

        // Initialize FileFinder for intelligent file selection
        $io->comment('Searching for relevant PHP files to analyze...');

        // Handle single file vs directory
        $analysisPath = is_file($realpath) ? dirname($realpath) : $realpath;
        $fileFinder = new FileFinder($analysisPath);
        $fileCount = is_file($realpath) ? (int) (strtolower(pathinfo($realpath, PATHINFO_EXTENSION)) === 'php')
            : $fileFinder->getPhpFileCount();

        if ($fileCount === 0) {
            $io->error('No PHP files found to analyze in the specified path.');
            return Command::FAILURE;
        }

        $io->text(sprintf('Found %d PHP files to analyze.', $fileCount));

        // Initialize cache manager
        $cacheManager = $input->getOption('no-cache') ? null : new FileCacheManager($this->projectRoot);
        $useCache = $cacheManager !== null && $cacheManager->isCacheEnabled();
        /** @var bool $cacheOnly */
        $cacheOnly = $input->getOption('cache-only');
        $analysisService = new AnalysisService($this->projectRoot);
        $analysisService->setCacheWritesEnabled($useCache);

        if ($cacheOnly && !$useCache) {
            $io->error('The --cache-only option requires an enabled cache and cannot be combined with --no-cache.');
            return Command::FAILURE;
        }

        if (
            $cacheOnly
            && ($input->getOption('custom-rules') || $input->getOption('architecture') || $input->getOption('security'))
        ) {
            $io->error('--cache-only supports the default analyzers only.');
            return Command::INVALID;
        }

        $analysisFailed = false;
        $analysisIncomplete = false;

        if ($useCache && $cacheManager !== null) {
            $io->comment('Whole-target analysis cache enabled');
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

        // Check cache first
        if ($useCache && $cacheManager !== null) {
            $cachedResults = $cacheManager->getCachedResults(
                'phpcs',
                $realpath,
                $analysisService->getCacheContext('phpcs', $input)
            );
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
                $phpcsResults = [
                    'status' => AnalysisStatus::INCOMPLETE,
                    'errors' => 0,
                    'warnings' => 0,
                    'issues' => [],
                    'error' => 'PHPCS analysis was skipped because no valid cache entry exists.',
                ];
                $analysisIncomplete = true;
            } else {
                $io->text('Cache invalid, running PHP_CodeSniffer analysis');
                $phpcsResults = $analysisService->runPhpcsAnalysis($io, $realpath, $input, $cacheManager);
            }
        } else {
            $phpcsResults = $analysisService->runPhpcsAnalysis($io, $realpath, $input, $cacheManager);
        }

        if (($phpcsResults['status'] ?? AnalysisStatus::SUCCESS) === AnalysisStatus::FAILURE) {
            $analysisFailed = true;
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
        if ($useCache && $cacheManager !== null) {
            $cachedResults = $cacheManager->getCachedResults(
                'phpstan',
                $realpath,
                $analysisService->getCacheContext('phpstan', $input, $frameworkToUse)
            );
            if ($cachedResults !== null) {
                $io->text('Using cached PHPStan results');
                /** @var array{issues: int, issueDetails: array<mixed>} $phpStanResults */
                $phpStanResults = $cachedResults['results'];

                // Display summary for cached results
                $issues = $phpStanResults['issues'];
                $io->writeln(sprintf('PHPStan Results: Found %d issues.', $issues));
            } elseif ($cacheOnly) {
                $io->warning('No valid cache found for PHPStan, skipping analysis');
                $phpStanResults = [
                    'status' => AnalysisStatus::INCOMPLETE,
                    'issues' => 0,
                    'issueDetails' => [],
                    'error' => 'PHPStan analysis was skipped because no valid cache entry exists.',
                ];
                $analysisIncomplete = true;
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

        if (($phpStanResults['status'] ?? AnalysisStatus::SUCCESS) === AnalysisStatus::FAILURE) {
            $analysisFailed = true;
        }
        // --- End of PHPStan Logic ---

        // --- 3. Run PhpMetrics ---
        $io->comment('Running PhpMetrics for complexity analysis...');

        // Check cache first
        if ($useCache && $cacheManager !== null) {
            $cachedResults = $cacheManager->getCachedResults(
                'phpmetrics',
                $realpath,
                $analysisService->getCacheContext('phpmetrics', $input)
            );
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
                $phpMetricsResults = [
                    'status' => AnalysisStatus::INCOMPLETE,
                    'complexity' => 0.0,
                    'functions' => 0,
                    'error' => 'PhpMetrics analysis was skipped because no valid cache entry exists.',
                ];
                $analysisIncomplete = true;
            } else {
                $io->text('Cache invalid, running PhpMetrics analysis');
                $phpMetricsResults = $analysisService->runPhpMetricsAnalysis($io, $realpath, $input, $cacheManager);
            }
        } else {
            $phpMetricsResults = $analysisService->runPhpMetricsAnalysis($io, $realpath, $input, $cacheManager);
        }

        if (($phpMetricsResults['status'] ?? AnalysisStatus::SUCCESS) === AnalysisStatus::FAILURE) {
            $analysisFailed = true;
        }
        // --- End of PhpMetrics Logic ---

        // --- 4. Run PHPCpd ---
        $io->comment('Running PHPCpd for duplicated code detection...');

        // Check cache first
        if ($useCache && $cacheManager !== null) {
            $cachedResults = $cacheManager->getCachedResults(
                'phpcpd',
                $realpath,
                $analysisService->getCacheContext('phpcpd', $input)
            );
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
                $phpcpdResults = [
                    'status' => AnalysisStatus::INCOMPLETE,
                    'duplicates' => [],
                    'error' => 'PHPCpd analysis was skipped because no valid cache entry exists.',
                ];
                $analysisIncomplete = true;
            } else {
                $io->text('Cache invalid, running PHPCpd analysis');
                $phpcpdResults = $analysisService->runPhpcpdAnalysis(
                    $io,
                    $realpath,
                    $input,
                    $cacheManager,
                    is_dir($realpath) ? $fileFinder : null
                );
            }
        } else {
            $phpcpdResults = $analysisService->runPhpcpdAnalysis(
                $io,
                $realpath,
                $input,
                $cacheManager,
                is_dir($realpath) ? $fileFinder : null
            );
        }
        // --- End of PHPCpd Logic ---

        $optionalResults = [];

        // --- 5. Run Security Analysis (if enabled) ---
        /** @var array{vulnerabilities: array<mixed>, outdated_packages: array<mixed>, security_issues: array<mixed>, total_issues: int} $securityResults */
        $securityResults = [
            'vulnerabilities' => [],
            'outdated_packages' => [],
            'security_issues' => [],
            'total_issues' => 0
        ];

        if ($input->getOption('security')) {
            $io->comment('Checking Security Vulnerability Analysis availability...');
            $securityResults = $analysisService->runSecurityAnalysis($io, $realpath, $input, $cacheManager);
            $optionalResults['security'] = $securityResults;

            if (($securityResults['status'] ?? AnalysisStatus::FAILURE) === AnalysisStatus::UNAVAILABLE) {
                $analysisIncomplete = true;
                $io->warning((string) ($securityResults['error'] ?? 'Security analysis is unavailable.'));
                $io->text('Security analysis is experimental and is not included in a clean-result claim.');
            } else {
                $analysisFailed = true;
                $io->error((string) ($securityResults['error'] ?? 'Security analysis failed.'));
            }
        }

        // --- 6. Run Custom Rules Analysis (if enabled) ---
        /** @var array{issues: array<mixed>, total_issues: int, files_analyzed: int} $customRulesResults */
        $customRulesResults = ['issues' => [], 'total_issues' => 0, 'files_analyzed' => 0];

        if ($input->getOption('custom-rules')) {
            $io->comment('Running Custom Rules Analysis...');
            try {
                $customRulesResults = $analysisService->runCustomRulesAnalysis($io, $realpath, $input);
            } catch (\RuntimeException $error) {
                $io->error('Custom rules failed: ' . $error->getMessage());
                $analysisFailed = true;
                $customRulesResults['status'] = AnalysisStatus::FAILURE;
                $customRulesResults['error'] = $error->getMessage();
            }

            $optionalResults['custom-rules'] = $customRulesResults + ['status' => AnalysisStatus::SUCCESS];
            // Display custom rules results
            if (($customRulesResults['status'] ?? null) === AnalysisStatus::FAILURE) {
                $io->text('Custom-rule analysis is incomplete.');
            } elseif ($customRulesResults['total_issues'] > 0) {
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
            $io->comment('Running Architecture Analysis (experimental heuristic)...');
            $architectureResults = $analysisService->runArchitectureAnalysis(
                $io,
                $realpath,
                $input,
                $cacheManager
            );

            $optionalResults['architecture'] = $architectureResults;
            if (($architectureResults['status'] ?? AnalysisStatus::FAILURE) === AnalysisStatus::FAILURE) {
                $analysisFailed = true;
                $io->error((string) ($architectureResults['error'] ?? 'Architecture analysis failed.'));
            } else {
                $io->warning('Architecture analysis is experimental heuristic analysis, not verified static analysis.');
            }

            // Display architecture results
            if (($architectureResults['status'] ?? AnalysisStatus::FAILURE) === AnalysisStatus::FAILURE) {
                $io->text('Architecture analysis is incomplete.');
            } elseif ($architectureResults['total_issues'] > 0) {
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
                $io->note(
                    'Architecture Analysis (experimental heuristic): no issues reported. '
                    . 'This is not a verified clean result.'
                );
            }
        }

        // Always generate HTML report automatically
        $htmlReportPath = $this->generateUniqueReportPath($realpath);
        $reportWritten = $this->generateHtmlReport(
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
            $htmlReportPath,
            $optionalResults,
            $this->projectRoot
        );

        // Also generate custom HTML report if requested
        /** @var string|null $customHtmlReportPath */
        $customHtmlReportPath = $input->getOption('html-report');
        if ($customHtmlReportPath !== null) {
            $reportWritten = $this->generateHtmlReport(
                $io,
                $realpath,
                $phpcsResults,
                $phpStanResults,
                $phpMetricsResults,
                $phpcpdResults,
                $customHtmlReportPath,
                $optionalResults,
                null
            ) && $reportWritten;
        }

        if (!$reportWritten) {
            return Command::FAILURE;
        }

        if ($analysisFailed || $analysisIncomplete) {
            $io->error(
                'Analysis finished with failed or unavailable analyzers. '
                . 'This run must not be treated as a clean analysis.'
            );
            return Command::FAILURE;
        }

        $io->success('Analysis complete!');
        return Command::SUCCESS;
    }















    private function generateUniqueReportPath(string $analysisPath): string
    {
        // Create reports directory at project root
        $reportsDir = $this->projectRoot . '/sentinel-ai-reports';

        // Create date-based subdirectory
        $dateFolder = date('Y-m-d');
        $dateDir = $reportsDir . '/' . $dateFolder;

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
     * @param array<mixed> $optionalResults   Optional analyzer results
     * @param string|null  $boundary          Required containment boundary, if any
     *
     * @return bool
     */
    private function generateHtmlReport(
        SymfonyStyle $io,
        string $analysisPath,
        array $phpcsResults,
        array $phpStanResults,
        array $phpMetricsResults,
        array $phpcpdResults,
        string $htmlReportPath,
        array $optionalResults,
        ?string $boundary
    ): bool {
        try {
            $projectName = basename($this->projectRoot);

            $generator = new HtmlReportGenerator($projectName, $analysisPath);
            $generator->setPhpcsResults($phpcsResults);
            $generator->setPhpStanResults($phpStanResults);
            $generator->setPhpMetricsResults($phpMetricsResults);
            $generator->setPhpcpdResults($phpcpdResults);
            $generator->setOptionalResults($optionalResults);

            $html = $generator->generateHtml();

            // Write the companion stylesheet first and the HTML second. Both
            // writes reject symlinked/hard-linked destinations.
            $generator->copyCssFile($htmlReportPath, $boundary);
            SafeReportWriter::write($htmlReportPath, $html, $boundary);

            $io->success("HTML report generated successfully: {$htmlReportPath}");
            return true;
        } catch (\Exception $e) {
            $io->error("Failed to generate HTML report: " . $e->getMessage());
        }

        return false;
    }
}

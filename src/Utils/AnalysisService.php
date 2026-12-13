<?php

namespace Sentinel\Utils;

use Sentinel\Runner\PhpcsRunner;
use Sentinel\Runner\PhpStanRunner;
use Sentinel\Runner\PhpMetricsRunner;
use Sentinel\Runner\PhpcpdRunner;
use Sentinel\Runner\ArchitectureAnalyzerRunner;
use Sentinel\Support\FileFinder;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Console\Input\InputInterface;

/**
 * Shared service for common analysis operations
 * This helps reduce code duplication between AnalyzeCommand and AutofixCommand
 */
class AnalysisService
{
    use JsonUtilsTrait;
    use ProjectRootTrait;
    use InputOptionsTrait;

    private ToolResultParser $resultParser;
    private bool $cacheWritesEnabled = true;

    public function __construct(string $projectRoot)
    {
        $this->initializeProjectRoot($projectRoot);
        $this->resultParser = new ToolResultParser($projectRoot);
    }

    /**
     * Disable cache writes for --no-cache runs.
     */
    public function setCacheWritesEnabled(bool $enabled): void
    {
        $this->cacheWritesEnabled = $enabled;
    }

    /**
     * Build the cache context for an analyzer invocation.
     *
     * The context is part of cache validity: changing the coding standard,
     * framework selection, phpcpd threshold or other analysis option must not
     * reuse results produced under different options.
     *
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    public function getCacheContext(
        string $tool,
        InputInterface $input,
        ?string $framework = null,
        array $extra = []
    ): array {
        $options = $this->extractCommonOptions($input);

        $context = match ($tool) {
            'phpcs' => [
                'standard' => $options['standard'],
                'ignore' => $options['ignore'],
            ],
            'phpstan' => [
                'framework' => $framework,
                'standard' => $options['standard'],
                'ignore' => $options['ignore'],
            ],
            'phpcpd' => [
                'min_lines' => (int) $input->getOption('min-lines'),
            ],
            'phpmetrics' => [],
            default => [],
        };

        return array_merge($context, $extra);
    }

    /**
     * Extract common options from input interface
     *
     * @param InputInterface $input The console input interface
     *
     * @return array{standard: string, ignore: string|null, timeout: int}
     */
    private function extractCommonOptions(InputInterface $input): array
    {
        $standard = (string) $input->getOption('standard');
        $ignore = $input->getOption('ignore');
        $timeout = (int) $input->getOption('timeout');

        return [
            'standard' => $standard,
            'ignore' => $ignore,
            'timeout' => $timeout,
        ];
    }

    /**
     * Run PHPCS analysis with caching support
     */
    public function runPhpcsAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        ?FileCacheManager $cacheManager
    ): array {
        $phpcsRunner = new PhpcsRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var string $standard */
        $standard = $options['standard'];
        /** @var string|null $ignore */
        $ignore = $options['ignore'];
        /** @var int $timeout */
        $timeout = $options['timeout'];

        $phpcsProcess = $phpcsRunner->run(
            $realpath,
            $standard,
            $ignore,
            $timeout
        );

        $results = $this->parsePhpcsResults($io, $phpcsProcess);

        // Never cache a failed or incomplete run.
        if (
            $this->cacheWritesEnabled
            && $cacheManager !== null && $cacheManager->isCacheEnabled()
            && ($results['status'] ?? AnalysisStatus::SUCCESS) === AnalysisStatus::SUCCESS
        ) {
            $cacheManager->storeResults(
                'phpcs',
                $realpath,
                $results,
                $this->getCacheContext('phpcs', $input)
            );
        }

        return $results;
    }

    /**
     * Run PHPStan analysis with caching support
     */
    public function runPhpStanAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        ?FileCacheManager $cacheManager,
        ?string $framework = null
    ): array {
        $phpstanRunner = new PhpStanRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        $phpstanProcess = $phpstanRunner->run($realpath, $timeout, $framework);

        // Display warning if framework analysis fell back to standard
        $warning = $phpstanRunner->getLastWarning();
        if ($warning !== null) {
            $io->warning($warning);
        }

        $results = $this->parsePhpStanResults($io, $phpstanProcess);

        // Never cache a failed or incomplete run.
        if (
            $this->cacheWritesEnabled
            && $cacheManager !== null && $cacheManager->isCacheEnabled()
            && ($results['status'] ?? AnalysisStatus::SUCCESS) === AnalysisStatus::SUCCESS
        ) {
            $cacheManager->storeResults(
                'phpstan',
                $realpath,
                $results,
                $this->getCacheContext('phpstan', $input, $framework)
            );
        }

        return $results;
    }

    /**
     * Run PhpMetrics analysis with caching support
     */
    public function runPhpMetricsAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        ?FileCacheManager $cacheManager
    ): array {
        $phpMetricsRunner = new PhpMetricsRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        $process = $phpMetricsRunner->run($realpath, $timeout);
        $results = $this->parsePhpMetricsResults($io, $process);

        // Never cache a failed or incomplete run.
        if (
            $this->cacheWritesEnabled
            && $cacheManager !== null && $cacheManager->isCacheEnabled()
            && ($results['status'] ?? AnalysisStatus::SUCCESS) === AnalysisStatus::SUCCESS
        ) {
            $cacheManager->storeResults(
                'phpmetrics',
                $realpath,
                $results,
                $this->getCacheContext('phpmetrics', $input)
            );
        }

        return $results;
    }

    /**
     * Run PHPCpd analysis with caching support
     */
    public function runPhpcpdAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        ?FileCacheManager $cacheManager,
        ?FileFinder $fileFinder = null
    ): array {
        $phpcpdRunner = new PhpcpdRunner();
        $minLines = (int) $input->getOption('min-lines');

        // Use FileFinder if provided for more efficient analysis
        if (is_file($realpath)) {
            $clones = $phpcpdRunner->runWithFileList([$realpath], $minLines);
        } elseif ($fileFinder !== null) {
            $filePaths = $fileFinder->getPhpFilePaths();
            if (empty($filePaths)) {
                $io->warning('No PHP files found for PHPCpd analysis');
                return ['duplicates' => []];
            }

            // Use the filtered file paths for analysis
            $clones = $phpcpdRunner->runWithFileList($filePaths, $minLines);
        } else {
            // Fallback to directory-based analysis with exclude patterns
            $excludePatterns = [
                'vendor',
                'var',
                'node_modules',
                '.git',
                'storage',
                'cache',
                'tmp',
                'temp',
                'build',
                'dist',
                'coverage',
                '.phpunit.cache'
            ];

            $clones = $phpcpdRunner->run($realpath, $excludePatterns, $minLines);
        }

        $results = $this->parsePhpcpdResults($io, $clones);

        if ($this->cacheWritesEnabled && $cacheManager !== null && $cacheManager->isCacheEnabled()) {
            $cacheManager->storeResults(
                'phpcpd',
                $realpath,
                $results,
                $this->getCacheContext('phpcpd', $input)
            );
        }

        return $results;
    }

    /**
     * Run Security analysis with caching support
     */
    public function runSecurityAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        ?FileCacheManager $cacheManager
    ): array {
        // Security analysis is a placeholder in this release. It must not be
        // represented as a verified clean scan merely because it returned no
        // findings, and it must not fail for unrelated target-project reasons.
        return [
            'status' => AnalysisStatus::UNAVAILABLE,
            'available' => false,
            'vulnerabilities' => [],
            'outdated_packages' => [],
            'security_issues' => [],
            'total_issues' => 0,
            'error' => 'Security analysis is not implemented in this release and cannot verify a clean result.',
        ];
    }

    /**
     * Run Custom Rules analysis
     */
    public function runCustomRulesAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input
    ): array {
        $customRuleManager = new CustomRuleManager($this->projectRoot);
        $rules = $customRuleManager->loadCustomRules();
        $files = [$realpath];
        if (is_dir($realpath)) {
            $files = (new \Symfony\Component\Finder\Finder())
                ->files()
                ->name('*.php')
                ->in($realpath)
                ->exclude(['vendor', 'node_modules', '.git', '.sentinel']);
        }

        $allIssues = [];
        $fileCount = 0;
        foreach ($files as $file) {
            if (++$fileCount > 1000) {
                throw new \RuntimeException('Custom rules file count limit exceeded.');
            }
            $allIssues = array_merge($allIssues, $customRuleManager->applyCustomRulesToFile((string) $file, $rules));
            if (count($allIssues) > 10000) {
                throw new \RuntimeException('Custom rules project finding limit exceeded.');
            }
        }

        $results = [
            'issues' => $allIssues,
            'total_issues' => count($allIssues),
            'files_analyzed' => $fileCount
        ];

        return $results;
    }

    /**
     * Run Architecture analysis with caching support
     */
    public function runArchitectureAnalysis(
        SymfonyStyle $io,
        string $realpath,
        InputInterface $input,
        ?FileCacheManager $cacheManager
    ): array {
        $architectureRunner = new ArchitectureAnalyzerRunner($this->projectRoot);
        $options = $this->extractCommonOptions($input);

        /** @var int $timeout */
        $timeout = $options['timeout'];

        try {
            $results = $architectureRunner->run($realpath, $timeout);
        } catch (\Throwable $e) {
            return [
                'status' => AnalysisStatus::FAILURE,
                'experimental' => true,
                'circular_dependencies' => [],
                'architecture_issues' => [],
                'dependency_graph' => [],
                'total_issues' => 0,
                'error' => 'Architecture analysis failed: ' . $e->getMessage(),
            ];
        }

        $results['status'] = AnalysisStatus::EXPERIMENTAL;
        $results['experimental'] = true;

        return $results;
    }

    /**
     * Parse PHPCS results
     */
    private function parsePhpcsResults(SymfonyStyle $io, \Symfony\Component\Process\Process $process): array
    {
        $result = $this->resultParser->parsePhpcs($process);

        if ($result['status'] !== AnalysisStatus::SUCCESS) {
            $io->error((string) ($result['error'] ?? 'PHPCS analysis failed.'));
            return $result;
        }

        $errorCount = $result['errors'];
        $warningCount = $result['warnings'];
        /** @var array<int, array<string, mixed>> $issues */
        $issues = $result['issues'];

        $io->writeln(
            sprintf(
                'PHP_CodeSniffer Results: Found %d errors and %d warnings.',
                $errorCount,
                $warningCount
            )
        );

        if ($errorCount > 0 || $warningCount > 0) {
            $io->newLine();
            $io->comment('Detailed Results:');

            $rows = [];
            foreach ($issues as $issue) {
                /** @var string $messageType */
                $messageType = (string) $issue['type'];
                $type = $messageType === 'ERROR'
                    ? "<error>{$messageType}</error>"
                    : "<fg=yellow>{$messageType}</fg=yellow>";
                $rows[] = [$issue['file'], $issue['line'], $type, $issue['message']];
            }

            if (!empty($rows)) {
                $io->table(['File', 'Line', 'Type', 'Message'], $rows);
            }
        }

        return $result;
    }

    /**
     * Parse PHPStan results from stdout
     */
    private function parsePhpStanResults(SymfonyStyle $io, \Symfony\Component\Process\Process $process): array
    {
        $result = $this->resultParser->parsePhpStan($process);

        if ($result['status'] !== AnalysisStatus::SUCCESS) {
            $io->error((string) ($result['error'] ?? 'PHPStan analysis failed.'));
            return $result;
        }

        $issueCount = $result['issues'];
        /** @var array<int, array<string, mixed>> $issueDetails */
        $issueDetails = $result['issueDetails'];

        $io->writeln(sprintf('PHPStan Results: Found %d issues.', $issueCount));

        if ($issueCount > 0) {
            $io->newLine();
            $io->comment('Detailed Results:');

            $rows = [];
            foreach ($issueDetails as $issue) {
                /** @var string $severityName */
                $severityName = (string) $issue['severity'];
                $severity = $severityName === 'error'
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
        }

        return $result;
    }




    /**
     * Parse PhpMetrics results
     */
    private function parsePhpMetricsResults(
        SymfonyStyle $io,
        \Symfony\Component\Process\Process $process
    ): array {
        $result = $this->resultParser->parsePhpMetrics($process);

        if ($result['status'] !== AnalysisStatus::SUCCESS) {
            $io->error((string) ($result['error'] ?? 'PhpMetrics analysis failed.'));
            return $result;
        }

        /** @var float $averageComplexity */
        $averageComplexity = $result['complexity'];
        /** @var int $functionCount */
        $functionCount = $result['functions'];

        $io->writeln(sprintf('PhpMetrics Results: Average Cyclomatic Complexity: %.2f', $averageComplexity));
        $io->writeln(sprintf('Total Functions Analyzed: %d', $functionCount));

        return $result;
    }

    /**
     * Parse PHPCpd results
     */
    private function parsePhpcpdResults(SymfonyStyle $io, array $clones): array
    {
        $results = [
            'status' => AnalysisStatus::SUCCESS,
            'duplicates' => [],
        ];
        $cloneCount = count($clones);
        $io->writeln(sprintf('PHPCpd Results: Found %d duplicated code blocks.', $cloneCount));

        if ($cloneCount > 0) {
            $rows = [];
            /** @var array{file1: string, file2: string, lines: int, startLine1: int, startLine2: int} $clone */
            foreach ($clones as $clone) {
                $fileA = str_replace($this->projectRoot . '/', '', $clone['file1']);
                $startLineA = $clone['startLine1'];
                $fileB = str_replace($this->projectRoot . '/', '', $clone['file2']);
                $startLineB = $clone['startLine2'];

                $rows[] = [
                    "<error>{$clone['lines']} lines duplicated</error>",
                    "{$fileA}:{$startLineA}",
                    "{$fileB}:{$startLineB}"
                ];

                // Store for HTML report
                $results['duplicates'][] = [
                    'lines' => $clone['lines'],
                    'file1' => $fileA,
                    'file2' => $fileB,
                    'startLine1' => $startLineA,
                    'startLine2' => $startLineB
                ];
            }
            $io->table(['Duplication', 'File A', 'File B'], $rows);
        }

        return $results;
    }
}

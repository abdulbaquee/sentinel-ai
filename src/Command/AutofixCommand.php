<?php

namespace Sentinel\Command;

use RuntimeException;
use Sentinel\Utils\AnalysisService;
use Sentinel\Utils\FileCacheManager;
use Sentinel\Utils\IssueCategorizerService;
use Sentinel\Utils\InteractiveAutofixHandler;
use Sentinel\Utils\PharAwareTrait;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'autofix',
    description: 'Automatically fixes code style issues using PHP_CodeSniffer Beautifier.',
)]
class AutofixCommand extends BaseCommand
{
    use PharAwareTrait;

    /** @var int */
    private const PHPCBF_VIOLATIONS_FIXED_EXIT_CODE = 1;
    /** @var int */
    private const PHPCBF_NO_VIOLATIONS_EXIT_CODE = 0;
    /** @var int */
    private const PHPCBF_VIOLATIONS_FOUND_EXIT_CODE = 2;

    protected function configure(): void
    {
        $this->configureCommonOptions();
        $this->addOption('force', 'f', InputOption::VALUE_NONE, 'Skip confirmation and apply fixes automatically.');
        $this->addOption('dry-run', 'd', InputOption::VALUE_NONE, 'Show what would be fixed without applying changes.');
        $this->addOption(
            'categories',
            'c',
            InputOption::VALUE_REQUIRED,
            'Comma-separated list of categories to fix: formatting,brackets_braces,naming,structure'
        );
        $this->addOption(
            'risk-level',
            'r',
            InputOption::VALUE_REQUIRED,
            'Maximum risk level to auto-fix: low,medium,high'
        );
        $this->addOption(
            'interactive',
            null,
            InputOption::VALUE_NONE,
            'Interactive category selection mode'
        );
        $this->addOption(
            'show-categories',
            null,
            InputOption::VALUE_NONE,
            'Show issue breakdown by categories'
        );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);
        $realpath = $this->validatePath($input, $io);

        if ($realpath === false) {
            return Command::FAILURE;
        }

        $io->title('Sentinel AI Auto-Fix');
        $io->section('Auto-fixing: ' . $realpath);

        // Get options
        $options = $this->getCommonOptions($input);
        /** @var bool $force */
        $force = $input->getOption('force');
        /** @var bool $dryRun */
        $dryRun = $input->getOption('dry-run');
        /** @var string|null $categories */
        $categories = $input->getOption('categories');
        /** @var string|null $riskLevel */
        $riskLevel = $input->getOption('risk-level');
        /** @var bool $interactive */
        $interactive = $input->getOption('interactive');
        /** @var bool $showCategories */
        $showCategories = $input->getOption('show-categories');

        // Handle show-categories option (non-interactive quick info)
        if ($showCategories) {
            return $this->handleCategorizedAutofix($input, $output, $realpath, $options, $dryRun, $force);
        }

        // Handle advanced interactive mode (existing full experience)
        if ($interactive) {
            return $this->handleCategorizedAutofix($input, $output, $realpath, $options, $dryRun, $force);
        }

        // Handle direct category/risk-level options (non-interactive)
        if (($categories !== null && $categories !== '') || ($riskLevel !== null && $riskLevel !== '')) {
            return $this->handleCategorizedAutofix($input, $output, $realpath, $options, $dryRun, $force);
        }

        // DEFAULT BEHAVIOR: Always interactive with simplified flow
        return $this->handleDefaultInteractiveMode($input, $output, $realpath, $options, $dryRun, $force);
    }

    private function displayAutofixResults(SymfonyStyle $io, Process $process, bool $dryRun): void
    {
        $exitCode = $process->getExitCode();
        $output = $process->getOutput();
        $errorOutput = $process->getErrorOutput();

        // Check for process errors
        if (
            !$process->isSuccessful() && !in_array($exitCode, [
                self::PHPCBF_VIOLATIONS_FIXED_EXIT_CODE,
                self::PHPCBF_NO_VIOLATIONS_EXIT_CODE,
                self::PHPCBF_VIOLATIONS_FOUND_EXIT_CODE
            ])
        ) {
            $io->error('PHPCBF process failed with exit code: ' . (string) $exitCode);
            if (!empty($errorOutput)) {
                $io->text('Error output:');
                $io->text($errorOutput);
            }
            return;
        }

        // Parse JSON output
        $cleanJsonOutput = $this->extractFirstJsonObject($output);
        if ($cleanJsonOutput === '' || empty(trim($cleanJsonOutput))) {
            if ($dryRun) {
                $io->success('No code style issues found that need fixing.');
            } else {
                $io->success('No code style issues were fixed.');
            }
            return;
        }

        /** @var array<string, mixed>|null $data */
        $data = json_decode($cleanJsonOutput, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error('Failed to parse PHPCBF output: ' . json_last_error_msg());
            return;
        }

        if ($data === null || !$this->isValidPhpcbfOutput($data)) {
            $io->error('PHPCBF output was not in the expected format.');
            return;
        }

        // Display summary
        $totals = $data['totals'];

        // Safely extract integer values from mixed totals array
        $fixedCount = 0;
        $errorCount = 0;
        $warningCount = 0;

        if (is_array($totals)) {
            $fixedCount = isset($totals['fixed']) && is_int($totals['fixed']) ? $totals['fixed'] : 0;
            $errorCount = isset($totals['errors']) && is_int($totals['errors']) ? $totals['errors'] : 0;
            $warningCount = isset($totals['warnings']) && is_int($totals['warnings']) ? $totals['warnings'] : 0;
        }

        if ($dryRun) {
            $io->writeln(
                sprintf(
                    'PHPCBF Results: Found %d errors and %d warnings that can be auto-fixed.',
                    $errorCount,
                    $warningCount
                )
            );
        } else {
            $io->writeln(
                sprintf(
                    'PHPCBF Results: Fixed %d issues (%d errors, %d warnings).',
                    $fixedCount,
                    $errorCount,
                    $warningCount
                )
            );
        }

        // Display detailed results if there are issues
        if ($errorCount > 0 || $warningCount > 0) {
            $io->newLine();
            $io->comment('Detailed Results:');

            $rows = [];
            /** @var array<string, array<string, mixed>> $files */
            $files = $data['files'];
            foreach ($files as $filename => $fileData) {
                /** @var array<string, mixed> $fileData */
                /** @var array<int, array<string, mixed>> $messages */
                $messages = $fileData['messages'];
                foreach ($messages as $message) {
                    $relativePath = str_replace($this->projectRoot . '/', '', $filename);
                    /** @var string $messageType */
                    $messageType = $message['type'];
                    $type = $messageType === 'ERROR'
                        ? "<error>{$messageType}</error>"
                        : "<fg=yellow>{$messageType}</fg=yellow>";
                    /** @var int $line */
                    $line = $message['line'];
                    /** @var string $messageText */
                    $messageText = $message['message'];
                    $rows[] = [$relativePath, $line, $type, $messageText];
                }
            }

            if (!empty($rows)) {
                $io->table(['File', 'Line', 'Type', 'Message'], $rows);
            }
        }

        // Show summary message
        if ($dryRun) {
            if ($errorCount > 0 || $warningCount > 0) {
                $io->note('Run without --dry-run to apply these fixes.');
            } else {
                $io->success('Your code is already compliant with the selected standard.');
            }
        } else {
            if ($fixedCount > 0) {
                $io->success('Auto-fix completed successfully!');
                $io->text('Review the changes and test your code to ensure everything works correctly.');
            } else {
                $io->success('No issues were fixed. Your code may already be compliant.');
            }
        }
    }

    /**
     * Handle default interactive mode - simplified user experience
     *
     * @param InputInterface  $input    The console input interface
     * @param OutputInterface $output   The console output interface
     * @param string          $realpath The real path being analyzed
     * @param array<string, mixed> $options   Analysis options
     * @param bool            $dryRun   Whether to run in dry-run mode
     * @param bool            $force    Whether to force execution
     *
     * @return int Command exit code
     */
    private function handleDefaultInteractiveMode(
        InputInterface $input,
        OutputInterface $output,
        string $realpath,
        array $options,
        bool $dryRun,
        bool $force
    ): int {
        $io = new SymfonyStyle($input, $output);

        // Step 1: Initial confirmation (skip if --force is used)
        if (!$force) {
            $io->newLine();
            if (!$io->confirm('Do you want to proceed with auto-fixing?', false)) {
                $io->text('Auto-fix cancelled by user.');
                return Command::SUCCESS;
            }
        }

        // Analyze the code to get PHPCS results with categorization data
        $io->comment('Analyzing code to categorize issues...');
        $analysisService = new AnalysisService($this->projectRoot);
        $cacheManager = new FileCacheManager($this->projectRoot);

        $results = $analysisService->runPhpcsAnalysis($io, $realpath, $input, $cacheManager);

        if ($results['errors'] === 0 && $results['warnings'] === 0) {
            $io->success('No code style issues found. Your code is already compliant!');
            return Command::SUCCESS;
        }

        // Categorize issues
        $categorizerService = new IssueCategorizerService();

        // Ensure $results has the expected structure for categorizeIssues
        /** @var array<int, array<string, mixed>> $phpcsResults */
        $phpcsResults = $results['issues'] ?? [];
        /** @var array{issues: array<int, array<string, mixed>>} $formattedResults */
        $formattedResults = ['issues' => $phpcsResults];
        $categorizedIssues = $categorizerService->categorizeIssues($formattedResults);

        // Step 2: Show selection menu with issue counts
        return $this->showDefaultSelectionMenu($io, $realpath, $options, $dryRun, $force, $categorizedIssues);
    }

    /**
     * Show the default selection menu for interactive mode
     *
     * @param array<string, mixed> $options
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    private function showDefaultSelectionMenu(
        SymfonyStyle $io,
        string $realpath,
        array $options,
        bool $dryRun,
        bool $force,
        array $categorizedIssues
    ): int {
        // Calculate counts from the categorized issues directly
        $lowRiskCount = 0;
        $mediumRiskCount = 0;

        foreach ($categorizedIssues as $_categoryName => $categoryData) {
            $fixableCount = $categoryData['fixable_count'];
            $risk = $categoryData['risk'];

            if ($risk === 'low') {
                $lowRiskCount += $fixableCount;
            } elseif ($risk === 'medium') {
                $mediumRiskCount += $fixableCount;
            }
        }

        $totalLowMedium = $lowRiskCount + $mediumRiskCount;

        // Calculate total fixable issues across all categories
        $totalFixableIssues = 0;
        foreach ($categorizedIssues as $_category => $categoryData) {
            $totalFixableIssues += $categoryData['fixable_count'];
        }

        $io->newLine();
        $io->section('Auto-fix Options');

        $choices = [
            sprintf('Fix only LOW risk issues (%d issues) - RECOMMENDED', $lowRiskCount),
            sprintf('Fix LOW + MEDIUM risk issues (%d issues)', $totalLowMedium),
            sprintf('Custom category selection (%d total issues)', $totalFixableIssues),
            'Show detailed breakdown by category',
            'Cancel'
        ];

        $defaultChoice = 0; // LOW risk is recommended
        /** @var string $choice */
        $choice = $io->choice(
            sprintf('Select option [%s]', $choices[$defaultChoice]),
            $choices,
            $defaultChoice
        );

        switch (array_search($choice, $choices)) {
            case 0: // Fix only LOW risk
                return $this->applyRiskLevelFixes(
                    $io,
                    $realpath,
                    $options,
                    $dryRun,
                    $force,
                    'low',
                    $categorizedIssues
                );

            case 1: // Fix LOW + MEDIUM risk
                return $this->applyRiskLevelFixes(
                    $io,
                    $realpath,
                    $options,
                    $dryRun,
                    $force,
                    'medium',
                    $categorizedIssues
                );

            case 2: // Custom category selection
                $interactiveHandler = new InteractiveAutofixHandler();
                $selectedCategories = $interactiveHandler->showCategorySelection($io, $categorizedIssues);
                if (empty($selectedCategories)) {
                    $io->text('No categories selected. Auto-fix cancelled.');
                    return Command::SUCCESS;
                }
                return $this->applyCategoryFixes(
                    $io,
                    $realpath,
                    $options,
                    $dryRun,
                    $force,
                    $selectedCategories,
                    $categorizedIssues
                );

            case 3: // Show detailed breakdown
                $this->showDetailedBreakdown($io, $categorizedIssues);
                // Return to menu after showing breakdown
                return $this->showDefaultSelectionMenu(
                    $io,
                    $realpath,
                    $options,
                    $dryRun,
                    $force,
                    $categorizedIssues
                );

            case 4: // Cancel
            default:
                $io->text('Auto-fix cancelled by user.');
                return Command::SUCCESS;
        }
    }

    /**
     * Apply fixes based on risk level
     *
     * @param array<string, mixed> $options
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    private function applyRiskLevelFixes(
        SymfonyStyle $io,
        string $realpath,
        array $options,
        bool $dryRun,
        bool $force,
        string $riskLevel,
        array $categorizedIssues
    ): int {
        $categorizerService = new IssueCategorizerService();
        $riskCategories = $categorizerService->getCategoriesByRiskLevel($riskLevel);
        $filteredIssues = $categorizerService->filterIssuesByCategories($categorizedIssues, $riskCategories);

        $fixableCount = count(array_filter(
            $filteredIssues,
            fn($issue) => is_array($issue) && isset($issue['fixable']) && $issue['fixable'] === true
        ));

        if ($fixableCount === 0) {
            $io->warning('No fixable issues found in the selected risk level.');
            return Command::SUCCESS;
        }

        $io->comment(sprintf('Found %d fixable issues in selected categories.', $fixableCount));

        // Extract sources for PHPCBF
        $sources = array_column($filteredIssues, 'source');
        $sources = array_filter($sources);

        return $this->runCategorizedPhpcbf($io, $realpath, $options, $sources, $dryRun, $force);
    }

    /**
     * Apply fixes based on selected categories
     *
     * @param array<string, mixed> $options
     * @param array<string> $selectedCategories
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    private function applyCategoryFixes(
        SymfonyStyle $io,
        string $realpath,
        array $options,
        bool $dryRun,
        bool $force,
        array $selectedCategories,
        array $categorizedIssues
    ): int {
        $categorizerService = new IssueCategorizerService();
        $filteredIssues = $categorizerService->filterIssuesByCategories($categorizedIssues, $selectedCategories);

        $fixableCount = count(array_filter(
            $filteredIssues,
            fn($issue) => is_array($issue) && isset($issue['fixable']) && $issue['fixable'] === true
        ));

        if ($fixableCount === 0) {
            $io->warning('No fixable issues found in the selected categories.');
            return Command::SUCCESS;
        }

        $io->comment(sprintf('Found %d fixable issues in selected categories.', $fixableCount));

        // Extract sources for PHPCBF
        $sources = array_column($filteredIssues, 'source');
        $sources = array_filter($sources);

        return $this->runCategorizedPhpcbf($io, $realpath, $options, $sources, $dryRun, $force);
    }

    /**
     * Show detailed breakdown of issues by category
     *
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    private function showDetailedBreakdown(SymfonyStyle $io, array $categorizedIssues): void
    {
        $interactiveHandler = new InteractiveAutofixHandler();
        $interactiveHandler->showDetailedBreakdown($io, $categorizedIssues);
    }

    /**
     * Handle categorized auto-fix workflow
     *
     * @param InputInterface $input Command input interface
     * @param OutputInterface $output Command output interface
     * @param string $realpath Path to analyze
     * @param array<string, mixed> $options Analysis options
     * @param bool $dryRun Whether to run in dry-run mode
     * @param bool $force Whether to force execution
     * @return int Command exit code
     */
    private function handleCategorizedAutofix(
        InputInterface $input,
        OutputInterface $output,
        string $realpath,
        array $options,
        bool $dryRun,
        bool $force
    ): int {
        $io = new SymfonyStyle($input, $output);

        // First, analyze the code to get PHPCS results with categorization data
        $io->comment('Analyzing code to categorize issues...');
        $analysisService = new AnalysisService($this->projectRoot);
        $cacheManager = new FileCacheManager($this->projectRoot);

        $phpcsResults = $analysisService->runPhpcsAnalysis($io, $realpath, $input, $cacheManager);

        if (empty($phpcsResults['issues'])) {
            $io->success('No issues found. Your code is already compliant!');
            return Command::SUCCESS;
        }

        // Categorize the issues
        $categorizer = new IssueCategorizerService();

        // Ensure the results have the expected structure
        $formattedResults = [
            'issues' => $phpcsResults['issues']
        ];
        $categorizedIssues = $categorizer->categorizeIssues($formattedResults);

        /** @var string|null $categories */
        $categories = $input->getOption('categories');
        /** @var string|null $riskLevel */
        $riskLevel = $input->getOption('risk-level');
        /** @var bool $interactive */
        $interactive = $input->getOption('interactive');
        /** @var bool $showCategories */
        $showCategories = $input->getOption('show-categories');

        // Determine which categories to fix
        $selectedCategories = [];

        if ($showCategories) {
            $interactiveHandler = new InteractiveAutofixHandler();
            $interactiveHandler->showDetailedBreakdown($io, $categorizedIssues);
            return Command::SUCCESS;
        }

        if ($interactive) {
            $interactiveHandler = new InteractiveAutofixHandler();
            $selectedCategories = $interactiveHandler->showCategorySelection($io, $categorizedIssues);

            if (empty($selectedCategories)) {
                $io->info('No categories selected. Auto-fix cancelled.');
                return Command::SUCCESS;
            }

            // Confirm selection
            if (!$interactiveHandler->confirmSelection($io, $selectedCategories, $categorizedIssues)) {
                $io->info('Auto-fix cancelled by user.');
                return Command::SUCCESS;
            }
        } elseif ($categories !== null && $categories !== '') {
            $selectedCategories = array_map('trim', explode(',', $categories));
        } elseif ($riskLevel !== null && $riskLevel !== '') {
            $selectedCategories = $this->getCategoriesByRiskLevel($categorizedIssues, $riskLevel);
        }

        if (empty($selectedCategories)) {
            $io->warning('No valid categories specified or found.');
            return Command::FAILURE;
        }

        // Filter issues by selected categories
        $issuesToFix = $categorizer->filterIssuesByCategories($categorizedIssues, $selectedCategories);
        $fixableIssues = array_filter($issuesToFix, function ($issue) {
            return is_array($issue) && isset($issue['fixable']) && $issue['fixable'] === true;
        });

        if (empty($fixableIssues)) {
            $io->warning('No fixable issues found in the selected categories.');
            return Command::SUCCESS;
        }

        $io->comment(sprintf('Found %d fixable issues in selected categories.', count($fixableIssues)));

        // Create a custom sources filter for PHPCBF
        $sources = array_unique(array_column($fixableIssues, 'source'));
        return $this->runCategorizedPhpcbf($io, $realpath, $options, $sources, $dryRun, $force);
    }

    /**
     * Get categories by risk level
     *
     * @param array<string, array<string, mixed>> $categorizedIssues Categorized issues data
     * @param string $maxRiskLevel Maximum risk level to include
     * @return array<string, mixed> Selected categories
     */
    private function getCategoriesByRiskLevel(array $categorizedIssues, string $maxRiskLevel): array
    {
        $riskLevels = ['low' => 1, 'medium' => 2, 'high' => 3];
        $maxRisk = $riskLevels[$maxRiskLevel] ?? 1;

        $selectedCategories = [];
        foreach ($categorizedIssues as $categoryKey => $categoryData) {
            /** @var array<string, mixed> $categoryData */
            $riskValue = $categoryData['risk'] ?? 'high';
            $riskString = is_string($riskValue) ? $riskValue : 'high';
            $categoryRisk = $riskLevels[$riskString] ?? 3;
            $fixableCount = $categoryData['fixable_count'] ?? 0;
            $fixableCountInt = is_int($fixableCount) ? $fixableCount : 0;
            if ($categoryRisk <= $maxRisk && $fixableCountInt > 0) {
                $selectedCategories[$categoryKey] = $categoryData;
            }
        }

        return $selectedCategories;
    }

    /**
     * Run PHPCBF with specific source filters
     */
    private function runCategorizedPhpcbf(
        SymfonyStyle $io,
        string $realpath,
        array $options,
        array $sources,
        bool $dryRun,
        bool $force
    ): int {
        // Get PHPCBF command using PharAwareTrait
        $targetProjectRoot = $this->findTargetProjectRoot($realpath);
        $phpcbfCommand = $this->getBinaryCommandArray('phpcbf', $targetProjectRoot);

        // Check if PHPCBF is available by attempting to get the command
        // The getBinaryCommandArray method already handles PHAR vs regular execution
        $testProcess = new Process(array_merge($phpcbfCommand, ['--version']));
        $testProcess->setTimeout(30);
        $testProcess->run();

        if (!$testProcess->isSuccessful()) {
            $io->error('PHPCBF is not available. Please ensure squizlabs/php_codesniffer is installed.');
            $io->text('Install with: composer require --dev squizlabs/php_codesniffer');
            return Command::FAILURE;
        }

        // Build PHPCBF command with source filtering
        /** @var string $standard */
        $standard = $options['standard'];
        $commandArgs = array_merge($phpcbfCommand, [
            '--standard=' . $standard,
            '--report=json',
        ]);

        // Extract sniff codes from sources (remove message codes)
        // Convert "PSR2.Classes.ClassDeclaration.SpaceAfterKeyword" to "PSR2.Classes.ClassDeclaration"
        if (!empty($sources)) {
            $sniffCodes = array_unique(array_map(function (string $source) {
                $parts = explode('.', $source);
                if (count($parts) >= 3) {
                    return implode('.', array_slice($parts, 0, 3));
                }
                return $source;
            }, $sources));

            /** @var array<string> $sniffCodes */
            $sniffsFilter = implode(',', $sniffCodes);
            $commandArgs[] = '--sniffs=' . $sniffsFilter;
        }

        // Add ignore patterns if specified
        if ($options['ignore'] !== null) {
            /** @var string $ignoreString */
            $ignoreString = $options['ignore'];
            $ignorePatterns = explode(',', $ignoreString);
            foreach ($ignorePatterns as $pattern) {
                $commandArgs[] = '--ignore=' . trim($pattern);
            }
        }

        // For dry-run, use phpcs instead of phpcbf
        if ($dryRun) {
            $commandArgs[0] = str_replace('phpcbf', 'phpcs', $commandArgs[0]);
        }

        // Add the path to analyze
        $commandArgs[] = $realpath;

        // Show command that will be executed
        $io->comment('Command to be executed:');
        $io->text('  ' . implode(' ', $commandArgs));

        // Confirm with user unless --force is used
        if (!$force && !$dryRun) {
            $io->newLine();
            $io->warning('This will modify your source code files in the selected categories.');

            if (!$io->confirm('Do you want to proceed with categorized auto-fixing?', false)) {
                $io->text('Auto-fix cancelled by user.');
                return Command::SUCCESS;
            }
        }

        // Execute PHPCBF/PHPCS
        $io->newLine();
        $io->comment('Running categorized PHP_CodeSniffer Beautifier...');

        $process = new Process($commandArgs);
        /** @var int $timeout */
        $timeout = $options['timeout'];
        $process->setTimeout($timeout);

        try {
            $process->run();
        } catch (RuntimeException $e) {
            $io->error('PHPCBF process failed: ' . $e->getMessage());
            return Command::FAILURE;
        }

        // Display results
        $this->displayAutofixResults($io, $process, $dryRun);

        return Command::SUCCESS;
    }

    private function isValidPhpcbfOutput(array $data): bool
    {
        return isset($data['totals']) && is_array($data['totals']) && isset($data['files']);
    }

    /**
     * Resolve binary path for PHAR-aware execution
     *
     * @param string $projectRoot The project root directory
     * @param string $binaryPath The relative binary path
     * @return string The resolved binary path
     */
    /**
     * Find the project root of the target being analyzed
     *
     * @param string $path The path being analyzed
     * @return string The project root directory
     */
    private function findTargetProjectRoot(string $path): string
    {
        // If it's a file, use its directory
        if (is_file($path)) {
            $dir = dirname($path);
        } else {
            $dir = $path;
        }

        // Look for composer.json to find the actual project root
        while ($dir !== dirname($dir)) {
            if (is_file($dir . '/composer.json')) {
                return $dir;
            }
            $dir = dirname($dir);
        }

        // Fallback to the directory containing the path
        return is_file($path) ? dirname($path) : $path;
    }
}

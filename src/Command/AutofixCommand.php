<?php

namespace Sentinel\Command;

use RuntimeException;
use Sentinel\Support\ToolExecutor;
use Sentinel\Utils\AnalysisStatus;
use Sentinel\Utils\AutofixScope;
use Sentinel\Utils\ToolResultParser;
use Sentinel\Utils\IssueCategorizerService;
use Sentinel\Utils\InteractiveAutofixHandler;
use Sentinel\Utils\ProjectRootResolver;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Sentinel\Utils\ProcessBuilder;
use Symfony\Component\Process\Process;

#[AsCommand(
    name: 'autofix',
    description: 'Automatically fixes code style issues using PHP_CodeSniffer Beautifier.',
)]
class AutofixCommand extends BaseCommand
{
    private AutofixScope $scope;
    private ToolExecutor $tools;
    private string $targetRoot;

    /** @var array<string, string> */
    private array $eligibleFiles;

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

        $io->title('WebGrapple Sentinel Auto-Fix');
        $io->section('Auto-fixing: ' . $realpath);

        // Get options
        try {
            $options = $this->getCommonOptions($input);
        } catch (RuntimeException $error) {
            $io->error($error->getMessage());
            return Command::INVALID;
        }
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

        $categoryNames = array_keys((new IssueCategorizerService())->getCategorizerConfig());
        if ($categories !== null && array_diff(array_map('trim', explode(',', $categories)), $categoryNames)) {
            $io->error('Unknown auto-fix category.');
            return Command::INVALID;
        }
        if ($riskLevel !== null && !in_array($riskLevel, ['low', 'medium', 'high'], true)) {
            $io->error('Invalid risk level. Use low, medium or high.');
            return Command::INVALID;
        }
        if (count(array_filter([$categories !== null, $riskLevel !== null, $showCategories, $interactive])) > 1) {
            $io->error('Choose one auto-fix selector.');
            return Command::INVALID;
        }
        if (!in_array($options['standard'], ['MySource', 'PEAR', 'PSR1', 'PSR2', 'PSR12', 'Squiz', 'Zend'], true)) {
            $io->error('Auto-fix requires a bundled PHP_CodeSniffer standard such as PSR12.');
            return Command::INVALID;
        }

        try {
            $requestedPath = $input->getArgument('path');
            AutofixScope::rejectLinkedTarget($requestedPath);
            $this->targetRoot = ProjectRootResolver::resolve($realpath);
            $this->scope = new AutofixScope($this->targetRoot, $realpath, $options['ignore']);
            $this->eligibleFiles = $this->scope->snapshot();
            $this->tools = new ToolExecutor();
            $io->text('Exclusion root: ' . $this->targetRoot);
        } catch (RuntimeException $error) {
            $io->error($error->getMessage());
            return Command::FAILURE;
        }

        if ($this->eligibleFiles === []) {
            $io->text('No eligible files in the requested scope.');
            return Command::SUCCESS;
        }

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

    private function discover(SymfonyStyle $io, array $options): ?array
    {
        try {
            $process = $this->createScopedProcess('phpcs', $options);
            ProcessBuilder::run($process);
            $result = (new ToolResultParser($this->targetRoot))->parsePhpcs($process);
            if ($result['status'] === AnalysisStatus::SUCCESS) {
                return $result;
            }
            $io->error($result['error'] ?? 'PHPCS discovery failed.');
        } catch (RuntimeException $error) {
            $io->error('PHPCS discovery failed: ' . $error->getMessage());
        }
        return null;
    }

    protected function createScopedProcess(string $tool, array $options, array $args = []): Process
    {
        return new Process(array_merge(
            [PHP_BINARY, $this->tools->getExecutablePath($tool)],
            ['--standard=' . $options['standard'], '--no-colors', '--no-cache'],
            $tool === 'phpcs' ? ['--report=json'] : [],
            $args,
            array_keys($this->eligibleFiles)
        ), $this->targetRoot, null, null, $options['timeout']);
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
        $results = $this->discover($io, $options);
        if ($results === null) {
            return Command::FAILURE;
        }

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
        $phpcsResults = $this->discover($io, $options);
        if ($phpcsResults === null) {
            return Command::FAILURE;
        }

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
            if (!$force && !$interactiveHandler->confirmSelection($io, $selectedCategories, $categorizedIssues)) {
                $io->info('Auto-fix cancelled by user.');
                return Command::SUCCESS;
            }
        } elseif ($categories !== null && $categories !== '') {
            $selectedCategories = array_map('trim', explode(',', $categories));
        } elseif ($riskLevel !== null && $riskLevel !== '') {
            if (!in_array($riskLevel, ['low', 'medium', 'high'], true)) {
                $io->error('Invalid risk level. Use low, medium or high.');
                return Command::FAILURE;
            }

            // Use the categorizer's category-name list, not the category
            // data map: filterIssuesByCategories() expects category names.
            $selectedCategories = $categorizer->getCategoriesByRiskLevel($riskLevel);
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
        $sniffs = [];
        foreach ($sources as $source) {
            $sniff = implode('.', array_slice(explode('.', $source), 0, 3));
            if (preg_match('/^[a-zA-Z0-9_]+\\.[a-zA-Z0-9_]+\\.[a-zA-Z0-9_]+$/D', $sniff) !== 1) {
                $io->error('PHPCS returned an invalid sniff identifier.');
                return Command::FAILURE;
            }
            $sniffs[$sniff] = true;
        }

        if ($sniffs === []) {
            $io->error('No valid sniffs were selected.');
            return Command::FAILURE;
        }

        $tool = $dryRun ? 'phpcs' : 'phpcbf';
        $io->note('A selected sniff can apply multiple corrections in eligible files.');

        if (!$dryRun && !$force && !$io->confirm('Apply fixes to the eligible files?', false)) {
            $io->text('Auto-fix cancelled by user.');
            return Command::SUCCESS;
        }

        try {
            $process = $this->createScopedProcess($tool, $options, ['--sniffs=' . implode(',', array_keys($sniffs))]);
            if ($this->scope->snapshot() !== $this->eligibleFiles) {
                throw new RuntimeException('Eligible files changed since discovery. Run auto-fix again.');
            }
            $io->comment($dryRun ? 'Read-only PHPCS preview command:' : 'PHPCBF command:');
            $io->text(sprintf(
                '%s (%d eligible files)',
                $this->tools->getExecutablePath($tool),
                count($this->eligibleFiles)
            ));
            ProcessBuilder::run($process);

            if ($dryRun) {
                $preview = (new ToolResultParser($this->targetRoot))->parsePhpcs($process);
                if ($preview['status'] !== AnalysisStatus::SUCCESS) {
                    $io->error($preview['error'] ?? 'PHPCS preview failed.');
                    return Command::FAILURE;
                }
                $io->text(sprintf(
                    'Found %d errors and %d warnings in selected sniffs.',
                    $preview['errors'],
                    $preview['warnings']
                ));
                return Command::SUCCESS;
            }

            $changed = $this->reportChangedFiles($io, 'PHPCBF completion');
            if ($changed === null) {
                return Command::FAILURE;
            }
            $changedCount = count($changed);
            $io->text(sprintf('PHPCBF changed %d eligible files.', $changedCount));
            $exitCode = $process->getExitCode();
            if ($exitCode === 2) {
                $io->error(
                    'PHPCBF left fixable violations. Review the Git diff and run project tests before retrying.'
                );
                return Command::FAILURE;
            }
            if (!in_array($exitCode, [0, 1], true) || ($exitCode === 1) !== ($changedCount > 0)) {
                $io->error(
                    'PHPCBF failed or reported an unexpected result. '
                    . 'Review the Git diff and run project tests before retrying.'
                );
                return Command::FAILURE;
            }

            $verification = $this->discover($io, $options);
            if ($verification === null) {
                return Command::FAILURE;
            }
            foreach ($verification['issues'] as $issue) {
                $sniff = implode('.', array_slice(explode('.', $issue['source']), 0, 3));
                if ($issue['fixable'] && isset($sniffs[$sniff])) {
                    $io->error(
                        'Fixable violations from selected sniffs remain. '
                        . 'Review the Git diff and run project tests before retrying.'
                    );
                    return Command::FAILURE;
                }
            }
            $io->text(sprintf(
                'PHPCS verification found %d remaining errors and %d warnings.',
                $verification['errors'],
                $verification['warnings']
            ));
            $io->success(
                $changedCount > 0 ? 'PHPCBF completed its selected fixes.' : 'PHPCBF found no changes to apply.'
            );
            return Command::SUCCESS;
        } catch (\Throwable $error) {
            $io->error($tool . ' failed: ' . $error->getMessage());
            $this->reportChangedFiles($io, 'failed ' . $tool . ' execution');
            $io->warning(
                'The final file state may be incomplete or uncertain. '
                . 'Review the Git diff and run project tests before retrying.'
            );
            return Command::FAILURE;
        }
    }

    /**
     * Compare the eligible-file inventory after a write-capable operation.
     *
     * @return array<string, string>|null Changed paths and status, or null when
     *                                  the final state cannot be established.
     */
    private function reportChangedFiles(SymfonyStyle $io, string $phase): ?array
    {
        try {
            $after = $this->scope->snapshot();
        } catch (\Throwable $error) {
            $io->error(
                'Unable to establish the final file state after ' . $phase . ': ' . $error->getMessage()
            );
            return null;
        }

        $changed = [];
        foreach ($this->eligibleFiles as $path => $hash) {
            if (!array_key_exists($path, $after)) {
                $changed[$path] = 'removed';
            } elseif ($after[$path] !== $hash) {
                $changed[$path] = 'modified';
            }
        }
        foreach (array_diff_key($after, $this->eligibleFiles) as $path => $_hash) {
            $changed[$path] = 'created';
        }
        ksort($changed);

        if ($changed === []) {
            $io->text('No eligible files were changed.');
            return [];
        }

        $io->text('Changed eligible files:');
        foreach ($changed as $path => $status) {
            $io->text(sprintf('  %s (%s)', $path, $status));
        }

        return $changed;
    }
}

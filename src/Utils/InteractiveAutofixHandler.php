<?php

namespace Sentinel\Utils;

use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Handles interactive category selection for auto-fixing
 */
class InteractiveAutofixHandler
{
    private IssueCategorizerService $categorizer;

    public function __construct()
    {
        $this->categorizer = new IssueCategorizerService();
    }

    /**
     * Show interactive category selection interface
     */
    public function showCategorySelection(SymfonyStyle $io, array $categorizedIssues): array
    {
        $io->title('🛡️  WebGrapple Sentinel Auto-Fix - Category Selection');

        $stats = $this->categorizer->getSummaryStats($categorizedIssues);
        $totalFixable = $stats['total_fixable'];
        $totalIssues = $stats['total_issues'];

        $io->text("Found <info>{$totalIssues}</info> issues with <info>{$totalFixable}</info> fixable issues:");
        $io->newLine();

        // Show category table
        $this->showCategoryTable($io, $categorizedIssues);

        $io->newLine();
        $io->section('🔧 Auto-fix Options:');

        $lowRiskFixable = $stats['by_risk_fixable']['low'];
        $mediumRiskFixable = $stats['by_risk_fixable']['medium'];
        $allFixable = $lowRiskFixable + $mediumRiskFixable + $stats['by_risk_fixable']['high'];

        $choices = [
            "Fix only LOW risk issues ({$lowRiskFixable} issues) - RECOMMENDED",
            "Fix LOW + MEDIUM risk issues ({$allFixable} issues)",
            "Custom category selection",
            "Show detailed breakdown by category",
            "Cancel"
        ];

        $choice = $io->choice('Select option', $choices, 0);

        switch ($choice) {
            case $choices[0]: // Low risk only
                return $this->getSelectedCategoriesByRisk($categorizedIssues, 'low');

            case $choices[1]: // Low + Medium risk
                return $this->getSelectedCategoriesByRisk($categorizedIssues, 'medium');

            case $choices[2]: // Custom selection
                return $this->showCustomCategorySelection($io, $categorizedIssues);

            case $choices[3]: // Show breakdown
                $this->showDetailedBreakdown($io, $categorizedIssues);
                return $this->showCategorySelection($io, $categorizedIssues); // Recursively show menu again

            default: // Cancel
                return [];
        }
    }

    /**
     * Show category table
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    private function showCategoryTable(SymfonyStyle $io, array $categorizedIssues): void
    {
        $headers = ['Category', 'Count', 'Risk', 'Fixable', 'Examples'];
        $rows = [];

        foreach ($categorizedIssues as $categoryKey => $categoryData) {
            if ($categoryData['total_count'] === 0) {
                continue; // Skip empty categories
            }

            $riskColor = $this->getRiskColor($categoryData['risk']);
            $fixableText = $categoryData['fixable_count'] . '/' . $categoryData['total_count'];

            // Get first few examples of issues in this category
            $examples = $this->getExampleIssues($categoryData['issues'], 2);

            $rows[] = [
                $this->getCategoryIcon($categoryKey) . ' ' . $categoryData['label'],
                $categoryData['total_count'],
                "<{$riskColor}>" . strtoupper($categoryData['risk']) . "</{$riskColor}>",
                $fixableText,
                $examples
            ];
        }

        $io->table($headers, $rows);
    }

    /**
     * Show custom category selection
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     * @return array<string>
     */
    private function showCustomCategorySelection(SymfonyStyle $io, array $categorizedIssues): array
    {
        $io->section('Custom Category Selection');

        $availableCategories = [];
        $categoryChoices = [];

        foreach ($categorizedIssues as $categoryKey => $categoryData) {
            if ($categoryData['total_count'] > 0) {
                $availableCategories[] = $categoryKey;
                $fixableText = $categoryData['fixable_count'] . '/' . $categoryData['total_count'];
                $riskLevel = strtoupper($categoryData['risk']);
                $categoryChoices[] = "{$categoryData['label']} ({$fixableText} fixable, {$riskLevel} risk)";
            }
        }

        if (empty($availableCategories)) {
            $io->warning('No categories with fixable issues available.');
            return [];
        }

        $selectedIndices = $io->choice(
            'Select categories to fix (comma-separated numbers or ranges)',
            $categoryChoices,
            null,
            true
        );

        $selectedCategories = [];
        foreach ($selectedIndices as $choice) {
            $index = array_search($choice, $categoryChoices);
            if ($index !== false) {
                $selectedCategories[] = $availableCategories[$index];
            }
        }

        return $selectedCategories;
    }

    /**
     * Get selected categories by risk level
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     * @return array<string>
     */
    private function getSelectedCategoriesByRisk(array $categorizedIssues, string $maxRiskLevel): array
    {
        $riskLevels = ['low' => 1, 'medium' => 2, 'high' => 3];
        $maxRisk = $riskLevels[$maxRiskLevel] ?? 1;

        $selectedCategories = [];
        foreach ($categorizedIssues as $categoryKey => $categoryData) {
            $categoryRisk = $riskLevels[$categoryData['risk']] ?? 3;
            if ($categoryRisk <= $maxRisk && $categoryData['fixable_count'] > 0) {
                $selectedCategories[] = $categoryKey;
            }
        }

        return $selectedCategories;
    }

    /**
     * Show detailed breakdown by category
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    public function showDetailedBreakdown(SymfonyStyle $io, array $categorizedIssues): void
    {
        $io->section('📊 Detailed Breakdown by Category');

        foreach ($categorizedIssues as $categoryKey => $categoryData) {
            if ($categoryData['total_count'] === 0) {
                continue;
            }

            $icon = $this->getCategoryIcon($categoryKey);
            $riskColor = $this->getRiskColor($categoryData['risk']);

            $io->writeln(
                "\n<options=bold>{$icon} {$categoryData['label']}</options=bold> " .
                    "(<{$riskColor}>" . strtoupper($categoryData['risk']) . " risk</{$riskColor}>)"
            );

            $io->writeln("Total: {$categoryData['total_count']}, Fixable: {$categoryData['fixable_count']}");

            // Show first few issues as examples
            $exampleIssues = array_slice($categoryData['issues'], 0, 3);
            foreach ($exampleIssues as $issue) {
                $fixableText = ($issue['fixable'] ?? false) ? '✓' : '✗';
                $io->writeln("  {$fixableText} {$issue['file']}:{$issue['line']} - {$issue['message']}");
            }

            if (count($categoryData['issues']) > 3) {
                $remaining = count($categoryData['issues']) - 3;
                $io->writeln("  ... and {$remaining} more issues");
            }
        }
    }

    /**
     * Confirm selection before applying fixes
     */
    /**
     * @param array<string> $selectedCategories
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     */
    public function confirmSelection(SymfonyStyle $io, array $selectedCategories, array $categorizedIssues): bool
    {
        if (empty($selectedCategories)) {
            $io->info('No categories selected for auto-fixing.');
            return false;
        }

        $io->section('Confirmation');

        $totalFixable = 0;
        $io->writeln('Selected categories for auto-fixing:');

        foreach ($selectedCategories as $categoryKey) {
            if (isset($categorizedIssues[$categoryKey])) {
                $categoryData = $categorizedIssues[$categoryKey];
                $icon = $this->getCategoryIcon($categoryKey);
                $fixable = $categoryData['fixable_count'];
                $totalFixable += $fixable;

                $io->writeln("  {$icon} {$categoryData['label']}: {$fixable} fixable issues");
            }
        }

        $io->newLine();
        $io->writeln("Total issues to be fixed: <info>{$totalFixable}</info>");

        return $io->confirm('Do you want to proceed with auto-fixing these categories?', false);
    }

    /**
     * Get category icon
     */
    private function getCategoryIcon(string $categoryKey): string
    {
        $icons = [
            'formatting' => '🎨',
            'brackets_braces' => '🔗',
            'naming' => '📝',
            'structure' => '🏗️',
            'logic_changes' => '⚠️',
            'uncategorized' => '❓'
        ];

        return $icons[$categoryKey] ?? '📋';
    }

    /**
     * Get risk level color
     */
    private function getRiskColor(string $risk): string
    {
        return match ($risk) {
            'low' => 'info',
            'medium' => 'comment',
            'high' => 'error',
            default => 'comment'
        };
    }

    /**
     * Get example issues from a category
     */
    private function getExampleIssues(array $issues, int $maxExamples = 2): string
    {
        $examples = [];
        $count = 0;

        foreach ($issues as $issue) {
            if ($count >= $maxExamples) {
                break;
            }

            // Extract the rule name from source for a concise example
            $source = $issue['source'] ?? '';
            $ruleName = $this->extractRuleName($source);
            $examples[] = $ruleName;
            $count++;
        }

        $result = implode(', ', $examples);
        if (count($issues) > $maxExamples) {
            $result .= '...';
        }

        return $result;
    }

    /**
     * Extract a readable rule name from source
     */
    private function extractRuleName(string $source): string
    {
        $parts = explode('.', $source);
        $lastPart = end($parts);
        // Since explode() always returns at least one element, end() will always return a string
        return (string) $lastPart;
    }
}

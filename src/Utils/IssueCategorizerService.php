<?php

namespace Sentinel\Utils;

/**
 * Service for categorizing PHPCS issues by type and risk level
 */
class IssueCategorizerService
{
    /**
     * Issue categories with risk levels and patterns
     * @var array<string, array<string, mixed>>
     */
    private const AUTOFIX_CATEGORIES = [
        'formatting' => [
            'label' => 'Code Formatting & Spacing',
            'risk' => 'low',
            'patterns' => [
                'PSR2.*.Space*',
                'PSR2.*.Indent*',
                'PSR12.*.Space*',
                'Generic.WhiteSpace.*',
                'Squiz.WhiteSpace.*',
                'PSR2.Classes.ClassDeclaration.SpaceAfterKeyword',
                'PSR12.Functions.ReturnTypeDeclaration.SpaceBeforeColon',
                'Squiz.Functions.MultiLineFunctionDeclaration.SpaceAfterFunction',
                'Squiz.Functions.FunctionDeclarationArgumentSpacing.*',
                '*SpaceAfter*',
                '*SpaceBefore*',
                '*NoSpace*'
            ],
            'examples' => ['Extra spaces', 'Wrong indentation', 'Missing spaces around operators']
        ],
        'brackets_braces' => [
            'label' => 'Brackets & Braces Placement',
            'risk' => 'low',
            'patterns' => [
                'PSR2.*.OpenBrace*',
                'PSR2.*.CloseBrace*',
                'PSR12.*.OpenBrace*',
                'Generic.Functions.OpeningFunctionBrace*',
                'PSR2.Classes.ClassDeclaration.OpenBraceNewLine',
                'PSR2.Methods.FunctionCallSignature.*',
                'Squiz.Functions.MultiLineFunctionDeclaration.BraceOnSameLine'
            ],
            'examples' => ['Brace positioning', 'Function brace style']
        ],
        'naming' => [
            'label' => 'Naming Conventions',
            'risk' => 'medium',
            'patterns' => [
                '*.ValidClassName.*',
                '*.ValidFunctionName.*',
                '*.ValidVariableName.*',
                'Squiz.Classes.ValidClassName.*',
                'PSR1.Classes.ClassDeclaration.MissingNamespace'
            ],
            'examples' => ['Class naming', 'Method naming', 'Variable naming']
        ],
        'structure' => [
            'label' => 'Code Structure & Organization',
            'risk' => 'medium',
            'patterns' => [
                'PSR1.Files.*',
                'PSR2.Files.*',
                'PSR12.Files.*',
                'PSR1.Classes.ClassDeclaration.*',
                'PSR2.Namespaces.*',
                'Squiz.Functions.FunctionDeclaration.Found',
                'PSR2.ControlStructures.*',
                'PSR12.ControlStructures.*'
            ],
            'examples' => ['File structure', 'Class declarations', 'Use statements']
        ],
        'logic_changes' => [
            'label' => 'Logic & Syntax Changes',
            'risk' => 'high',
            'patterns' => [
                '*.Operators.*',
                'PSR2.ControlStructures.SwitchDeclaration.*',
                'Generic.CodeAnalysis.*',
                '*Operator*'
            ],
            'examples' => ['Operator changes', 'Control structure modifications']
        ]
    ];

    /**
     * Categorize PHPCS issues by type and risk level
     */
    /**
     * @param array{issues?: array<int, array<string, mixed>>} $phpcsResults
     * @return array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }>
     */
    public function categorizeIssues(array $phpcsResults): array
    {
        $issues = $phpcsResults['issues'] ?? [];
        $categorized = [];

        // Initialize categories
        foreach (self::AUTOFIX_CATEGORIES as $categoryKey => $categoryData) {
            $categorized[$categoryKey] = [
                'label' => $categoryData['label'],
                'risk' => $categoryData['risk'],
                'issues' => [],
                'fixable_count' => 0,
                'total_count' => 0
            ];
        }

        // Add uncategorized for issues that don't match any pattern
        $categorized['uncategorized'] = [
            'label' => 'Other Issues',
            'risk' => 'high',
            'issues' => [],
            'fixable_count' => 0,
            'total_count' => 0
        ];

        foreach ($issues as $issue) {
            /** @var array<string, mixed> $issue */
            $source = (string) ($issue['source'] ?? '');
            $categorized_issue = false;

            foreach (self::AUTOFIX_CATEGORIES as $categoryKey => $categoryData) {
                if ($this->matchesPattern($source, $categoryData['patterns'])) {
                    $categorized[$categoryKey]['issues'][] = $issue;
                    $categorized[$categoryKey]['total_count']++;
                    if ((bool) ($issue['fixable'] ?? false)) {
                        $categorized[$categoryKey]['fixable_count']++;
                    }
                    $categorized_issue = true;
                    break;
                }
            }

            // If no category matched, put in uncategorized
            if (!$categorized_issue) {
                $categorized['uncategorized']['issues'][] = $issue;
                $categorized['uncategorized']['total_count']++;
                if ((bool) ($issue['fixable'] ?? false)) {
                    $categorized['uncategorized']['fixable_count']++;
                }
            }
        }

        return $categorized;
    }

    /**
     * Get categorizer configuration
     */
    public function getCategorizerConfig(): array
    {
        return self::AUTOFIX_CATEGORIES;
    }

    /**
     * Get fixable issues by category
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     * @return array<string, array<int, array<string, mixed>>>
     */
    public function getFixableByCategory(array $categorizedIssues): array
    {
        $fixable = [];

        foreach ($categorizedIssues as $categoryKey => $categoryData) {
            /** @var array<string, mixed> $categoryData */
            $fixable[$categoryKey] = array_filter($categoryData['issues'], function (array $issue) {
                return (bool) ($issue['fixable'] ?? false);
            });
        }

        return $fixable;
    }

    /**
     * Filter issues by selected categories
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     * @param array<string> $selectedCategories
     * @return array<int, array<string, mixed>>
     */
    public function filterIssuesByCategories(array $categorizedIssues, array $selectedCategories): array
    {
        $filtered = [];

        foreach ($selectedCategories as $category) {
            if (isset($categorizedIssues[$category])) {
                $filtered = array_merge($filtered, $categorizedIssues[$category]['issues']);
            }
        }

        return $filtered;
    }

    /**
     * Filter issues by maximum risk level
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     * @return array<int, array<string, mixed>>
     */
    public function filterIssuesByRiskLevel(array $categorizedIssues, string $maxRiskLevel): array
    {
        $riskLevels = ['low' => 1, 'medium' => 2, 'high' => 3];
        $maxRisk = $riskLevels[$maxRiskLevel] ?? 3;

        $filtered = [];

        foreach ($categorizedIssues as $_categoryKey => $categoryData) {
            /** @var array<string, mixed> $categoryData */
            $categoryRisk = $riskLevels[(string) ($categoryData['risk'] ?? 'high')] ?? 3;
            if ($categoryRisk <= $maxRisk) {
                $filtered = array_merge($filtered, $categoryData['issues']);
            }
        }

        return $filtered;
    }

    /**
     * Check if source matches any of the patterns
     */
    private function matchesPattern(string $source, array $patterns): bool
    {
        foreach ($patterns as $pattern) {
            /** @var string $pattern */
            if (fnmatch($pattern, $source)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Get summary statistics for categorized issues
     */
    /**
     * @param array<string, array{
     *     total_count: int,
     *     fixable_count: int,
     *     risk: string,
     *     label: string,
     *     issues: array<int, array<string, mixed>>
     * }> $categorizedIssues
     * @return array{
     *     total_issues: int,
     *     total_fixable: int,
     *     by_risk_fixable: array<string, int>,
     *     by_risk: array<string, int>
     * }
     */
    public function getSummaryStats(array $categorizedIssues): array
    {
        $stats = [
            'total_issues' => 0,
            'total_fixable' => 0,
            'by_risk' => ['low' => 0, 'medium' => 0, 'high' => 0],
            'by_risk_fixable' => ['low' => 0, 'medium' => 0, 'high' => 0]
        ];

        foreach ($categorizedIssues as $categoryData) {
            /** @var array<string, mixed> $categoryData */
            $risk = (string) ($categoryData['risk'] ?? 'high');
            $stats['total_issues'] += (int) ($categoryData['total_count'] ?? 0);
            $stats['total_fixable'] += (int) ($categoryData['fixable_count'] ?? 0);
            $stats['by_risk'][$risk] += (int) ($categoryData['total_count'] ?? 0);
            $stats['by_risk_fixable'][$risk] += (int) ($categoryData['fixable_count'] ?? 0);
        }

        return $stats;
    }

    /**
     * Get category names by risk level
     */
    public function getCategoriesByRiskLevel(string $riskLevel): array
    {
        $categories = [];

        foreach (self::AUTOFIX_CATEGORIES as $categoryName => $categoryData) {
            if ($categoryData['risk'] === $riskLevel) {
                $categories[] = $categoryName;
            }
        }

        // For medium and high risk levels, include lower risk categories
        if ($riskLevel === 'medium') {
            foreach (self::AUTOFIX_CATEGORIES as $categoryName => $categoryData) {
                if ($categoryData['risk'] === 'low' && !in_array($categoryName, $categories)) {
                    $categories[] = $categoryName;
                }
            }
        } elseif ($riskLevel === 'high') {
            foreach (self::AUTOFIX_CATEGORIES as $categoryName => $categoryData) {
                if (in_array($categoryData['risk'], ['low', 'medium']) && !in_array($categoryName, $categories)) {
                    $categories[] = $categoryName;
                }
            }
        }

        return $categories;
    }
}

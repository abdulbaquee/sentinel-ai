<?php

namespace Sentinel\Runner;

use RuntimeException;
use Symfony\Component\Finder\Finder;

class ArchitectureAnalyzerRunner extends BaseRunner
{
    /** @var string */
    protected string $projectRoot;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
    }

    /**
     * Run architecture analysis
     */
    public function run(string $path, int $timeout = 300): array
    {
        // @phpcs:ignore PossiblyUnusedParam - $timeout reserved for future use
        $results = [
            'circular_dependencies' => [],
            'architecture_issues' => [],
            'dependency_graph' => [],
            'total_issues' => 0
        ];

        // Build dependency graph
        $dependencyGraph = $this->buildDependencyGraph($path);
        $results['dependency_graph'] = $dependencyGraph;

        // Detect circular dependencies
        $circularDeps = $this->detectCircularDependencies($dependencyGraph);
        $results['circular_dependencies'] = $circularDeps;

        // Detect other architecture issues
        $archIssues = $this->detectArchitectureIssues($path, $dependencyGraph);
        $results['architecture_issues'] = $archIssues;

        $results['total_issues'] = count($circularDeps) + count($archIssues);

        return $results;
    }

    /**
     * Build dependency graph from PHP files
     */
    private function buildDependencyGraph(string $path): array
    {
        $graph = [];
        $finder = new Finder();

        $finder
            ->files()
            ->name('*.php')
            ->in($path)
            ->exclude(['vendor', 'node_modules', '.git', '.sentinel'])
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        foreach ($finder as $file) {
            $className = $this->extractClassName($file->getRealPath());
            if ($className !== null) {
                $dependencies = $this->extractDependencies($file->getRealPath());
                $graph[$className] = $dependencies;
            }
        }

        return $graph;
    }

    /**
     * Extract class name from PHP file
     */
    private function extractClassName(string $filePath): ?string
    {
        $content = file_get_contents($filePath);
        if ($content === false) {
            return null;
        }

        // Look for class definition
        if (preg_match('/class\s+(\w+)/', $content, $matches)) {
            return $matches[1];
        }

        // Look for interface definition
        if (preg_match('/interface\s+(\w+)/', $content, $matches)) {
            return $matches[1];
        }

        // Look for trait definition
        if (preg_match('/trait\s+(\w+)/', $content, $matches)) {
            return $matches[1];
        }

        return null;
    }

    /**
     * Extract dependencies from PHP file
     */
    private function extractDependencies(string $filePath): array
    {
        $dependencies = [];
        $content = file_get_contents($filePath);
        if ($content === false) {
            return $dependencies;
        }

        // Extract use statements
        if (preg_match_all('/use\s+([^;]+);/', $content, $matches) !== false) {
            foreach ($matches[1] as $useStatement) {
                $parts = explode('\\', trim($useStatement));
                $className = end($parts);
                $dependencies[] = $className;
            }
        }

        // Extract extends
        if (preg_match_all('/extends\s+(\w+)/', $content, $matches) !== false) {
            foreach ($matches[1] as $extends) {
                $dependencies[] = $extends;
            }
        }

        // Extract implements
        if (preg_match_all('/implements\s+([^{]+)/', $content, $matches) !== false) {
            foreach ($matches[1] as $implements) {
                $interfaces = array_map('trim', explode(',', $implements));
                foreach ($interfaces as $interface) {
                    $dependencies[] = $interface;
                }
            }
        }

        // Extract new class instantiations
        if (preg_match_all('/new\s+(\w+)/', $content, $matches) !== false) {
            foreach ($matches[1] as $newClass) {
                if ($newClass !== 'self' && $newClass !== 'static' && $newClass !== 'parent') {
                    $dependencies[] = $newClass;
                }
            }
        }

        // Extract static method calls
        if (preg_match_all('/(\w+)::/', $content, $matches) !== false) {
            foreach ($matches[1] as $staticClass) {
                if ($staticClass !== 'self' && $staticClass !== 'static' && $staticClass !== 'parent') {
                    $dependencies[] = $staticClass;
                }
            }
        }

        return array_unique($dependencies);
    }

    /**
     * Detect circular dependencies using depth-first search
     */
    private function detectCircularDependencies(array $graph): array
    {
        $circularDeps = [];
        $visited = [];
        $recStack = [];

        foreach (array_keys($graph) as $node) {
            /** @var string $node */
            if (!isset($visited[$node])) {
                $cycle = $this->dfsDetectCycle($graph, $node, $visited, $recStack, []);
                if (!empty($cycle)) {
                    /** @var array<string> $cycle */
                    $circularDeps[] = [
                        'type' => 'circular_dependency',
                        'cycle' => $cycle,
                        'severity' => 'error',
                        'message' => 'Circular dependency detected: ' . implode(' -> ', $cycle),
                        'description' => 'Classes depend on each other in a circular manner, ' .
                                       'which can cause issues with autoloading and testing'
                    ];
                }
            }
        }

        return $circularDeps;
    }

    /**
     * Depth-first search to detect cycles
     */
    private function dfsDetectCycle(array $graph, string $node, array &$visited, array &$recStack, array $path): array
    {
        $visited[$node] = true;
        $recStack[$node] = true;
        $path[] = $node;

        if (isset($graph[$node])) {
            /** @var array<string> $dependencies */
            $dependencies = $graph[$node];
            foreach ($dependencies as $dependency) {
                if (!isset($visited[$dependency])) {
                    $cycle = $this->dfsDetectCycle($graph, $dependency, $visited, $recStack, $path);
                    if (!empty($cycle)) {
                        return $cycle;
                    }
                } elseif (isset($recStack[$dependency]) && $recStack[$dependency] === true) {
                    // Found a cycle
                    $cycleStart = array_search($dependency, $path);
                    if ($cycleStart !== false) {
                        /** @var int $cycleStart */
                        $cycle = array_slice($path, $cycleStart);
                        $cycle[] = $dependency; // Complete the cycle
                        return $cycle;
                    }
                }
            }
        }

        $recStack[$node] = false;
        array_pop($path);
        return [];
    }

    /**
     * Detect other architecture issues
     */
    private function detectArchitectureIssues(string $path, array $dependencyGraph): array
    {
        $issues = [];

        // Check for god classes (too many dependencies)
        $godClassIssues = $this->detectGodClasses($dependencyGraph);
        $issues = array_merge($issues, $godClassIssues);

        // Check for deep inheritance hierarchies
        $inheritanceIssues = $this->detectDeepInheritance($dependencyGraph);
        $issues = array_merge($issues, $inheritanceIssues);

        // Check for missing abstractions
        $abstractionIssues = $this->detectMissingAbstractions($path);
        $issues = array_merge($issues, $abstractionIssues);

        return $issues;
    }

    /**
     * Detect god classes (classes with too many dependencies)
     */
    private function detectGodClasses(array $dependencyGraph): array
    {
        $issues = [];
        $maxDependencies = 10; // Configurable threshold

        /** @var array<string, array<string>> $dependencyGraph */
        foreach ($dependencyGraph as $className => $dependencies) {
            if (count($dependencies) > $maxDependencies) {
                $issues[] = [
                    'type' => 'god_class',
                    'class' => $className,
                    'dependencies' => count($dependencies),
                    'max_dependencies' => $maxDependencies,
                    'severity' => 'warning',
                    'message' => "Class '{$className}' has too many dependencies (" .
                               count($dependencies) . " > {$maxDependencies})",
                    'description' => 'Consider breaking down the class into smaller, more focused classes',
                    'recommendation' => 'Apply Single Responsibility Principle and extract related ' .
                                      'functionality into separate classes'
                ];
            }
        }

        return $issues;
    }

    /**
     * Detect deep inheritance hierarchies
     */
    private function detectDeepInheritance(array $dependencyGraph): array
    {
        $issues = [];
        $maxDepth = 5; // Configurable threshold

        /** @var array<string, array<string>> $dependencyGraph */
        foreach ($dependencyGraph as $className => $_dependencies) {
            // @phpcs:ignore UnusedForeachValue - only className is needed for depth calculation
            $depth = $this->calculateInheritanceDepth($className, $dependencyGraph);
            if ($depth > $maxDepth) {
                $issues[] = [
                    'type' => 'deep_inheritance',
                    'class' => $className,
                    'depth' => $depth,
                    'max_depth' => $maxDepth,
                    'severity' => 'warning',
                    'message' => "Class '{$className}' has deep inheritance hierarchy (depth: {$depth} > {$maxDepth})",
                    'description' => 'Deep inheritance hierarchies can make code harder to understand and maintain',
                    'recommendation' => 'Consider using composition over inheritance or flattening the hierarchy'
                ];
            }
        }

        return $issues;
    }

    /**
     * Calculate inheritance depth for a class
     */
    private function calculateInheritanceDepth(string $className, array $dependencyGraph, array $visited = []): int
    {
        if (isset($visited[$className])) {
            return 0; // Prevent infinite recursion
        }

        $visited[$className] = true;
        $maxDepth = 0;

        if (isset($dependencyGraph[$className])) {
            /** @var array<string> $dependencies */
            $dependencies = $dependencyGraph[$className];
            foreach ($dependencies as $dependency) {
                // Only count extends relationships (simplified)
                if (isset($dependencyGraph[$dependency])) {
                    $depth = $this->calculateInheritanceDepth($dependency, $dependencyGraph, $visited);
                    $maxDepth = max($maxDepth, $depth);
                }
            }
        }

        return $maxDepth + 1;
    }

    /**
     * Detect missing abstractions
     */
    private function detectMissingAbstractions(string $path): array
    {
        $issues = [];
        $finder = new Finder();

        $finder
            ->files()
            ->name('*.php')
            ->in($path)
            ->exclude(['vendor', 'node_modules', '.git', '.sentinel'])
            ->ignoreDotFiles(true)
            ->ignoreVCS(true);

        foreach ($finder as $file) {
            $content = file_get_contents($file->getRealPath());
            if ($content === false) {
                continue;
            }

            $fileIssues = $this->analyzeFileForMissingAbstractions($content, $file->getRelativePathname());
            $issues = array_merge($issues, $fileIssues);
        }

        return $issues;
    }

    /**
     * Analyze file for missing abstractions
     */
    private function analyzeFileForMissingAbstractions(string $content, string $filename): array
    {
        $issues = [];

        // Check for large switch statements (missing polymorphism)
        if (preg_match_all('/switch\s*\([^)]+\)\s*\{[^}]{200,}/s', $content, $matches) !== false) {
            foreach ($matches[0] as $match) {
                $issues[] = [
                    'type' => 'missing_abstraction',
                    'file' => $filename,
                    'pattern' => 'large_switch_statement',
                    'severity' => 'warning',
                    'message' => 'Large switch statement detected',
                    'description' => 'Large switch statements often indicate missing abstractions or polymorphism',
                    'recommendation' => 'Consider using polymorphism, strategy pattern, or command pattern',
                    'line' => $this->findLineNumber($content, $match)
                ];
            }
        }

        // Check for long if-else chains
        $pattern = '/if\s*\([^)]+\)[^{]*\{[^}]*\}\s*else\s*if\s*\([^)]+\)[^{]*\{[^}]*\}\s*else\s*if/s';
        if (preg_match_all($pattern, $content, $matches) !== false) {
            foreach ($matches[0] as $match) {
                $issues[] = [
                    'type' => 'missing_abstraction',
                    'file' => $filename,
                    'pattern' => 'long_if_else_chain',
                    'severity' => 'warning',
                    'message' => 'Long if-else chain detected',
                    'description' => 'Long if-else chains can be simplified with proper abstractions',
                    'recommendation' => 'Consider using polymorphism, strategy pattern, or lookup tables',
                    'line' => $this->findLineNumber($content, $match)
                ];
            }
        }

        // Check for magic numbers
        if (preg_match_all('/\b\d{3,}\b/', $content, $matches) !== false) {
            foreach ($matches[0] as $match) {
                $issues[] = [
                    'type' => 'missing_abstraction',
                    'file' => $filename,
                    'pattern' => 'magic_number',
                    'severity' => 'info',
                    'message' => "Magic number detected: {$match}",
                    'description' => 'Magic numbers should be replaced with named constants',
                    'recommendation' => 'Define constants for magic numbers to improve code readability',
                    'line' => $this->findLineNumber($content, $match)
                ];
            }
        }

        return $issues;
    }

    /**
     * Find line number for a pattern in content
     */
    private function findLineNumber(string $content, string $pattern): int
    {
        $lines = explode("\n", $content);
        foreach ($lines as $lineNumber => $line) {
            if (strpos($line, $pattern) !== false) {
                return $lineNumber + 1;
            }
        }
        return 0;
    }
}

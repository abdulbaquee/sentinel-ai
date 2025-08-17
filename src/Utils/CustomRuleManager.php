<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use Symfony\Component\Finder\Finder;

class CustomRuleManager
{
    /** @var string */
    private const CUSTOM_RULES_FILE = '.sentinel/custom-rules.json';
    /** @var string */
    private const CUSTOM_RULES_DIR = '.sentinel/rules';

    /** @phpstan-ignore-next-line (Property reserved for future functionality) */
    private string $projectRoot;
    private string $rulesFile;
    private string $rulesDir;

    public function __construct(string $projectRoot)
    {
        $this->projectRoot = $projectRoot;
        $this->rulesFile = $projectRoot . '/' . self::CUSTOM_RULES_FILE;
        $this->rulesDir = $projectRoot . '/' . self::CUSTOM_RULES_DIR;

        $this->ensureDirectoryExists();
    }

    /**
     * Load custom rules from file and directory
     *
     * @return array<string, mixed> Custom rules configuration
     */
    public function loadCustomRules(): array
    {
        $rules = [];

        // Load from main rules file
        if (file_exists($this->rulesFile)) {
            $content = file_get_contents($this->rulesFile);
            if ($content !== false) {
                /** @var array<string, mixed>|null $data */
                $data = json_decode($content, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                    $rules = array_merge($rules, $data);
                }
            }
        }

        // Load from rules directory
        if (is_dir($this->rulesDir)) {
            $finder = new Finder();
            $finder->files()->in($this->rulesDir)->name('*.json');

            foreach ($finder as $file) {
                $content = file_get_contents($file->getRealPath());
                if ($content !== false) {
                    /** @var array<string, mixed>|null $data */
                    $data = json_decode($content, true);
                    if (json_last_error() === JSON_ERROR_NONE && is_array($data)) {
                        $rules = array_merge($rules, $data);
                    }
                }
            }
        }

        return $rules;
    }

    /**
     * Apply custom rules to a file
     */
    public function applyCustomRulesToFile(string $filePath): array
    {
        if (!file_exists($filePath)) {
            return [];
        }

        $content = file_get_contents($filePath);
        if ($content === false) {
            return [];
        }

        return $this->applyCustomRules($content, $filePath);
    }

    /**
     * Apply custom rules to content
     */
    public function applyCustomRules(string $content, string $filePath): array
    {
        $issues = [];
        $rules = $this->loadCustomRules();

        foreach ($rules as $ruleName => $rule) {
            if (!is_array($rule)) {
                continue;
            }

            $ruleType = (string) ($rule['type'] ?? 'pattern');
            $ruleIssues = match ($ruleType) {
                'regex' => $this->applyRegexRule($rule, $content, $filePath, (string) $ruleName),
                'function' => $this->applyFunctionRule($rule, $content, $filePath, (string) $ruleName),
                'class' => $this->applyClassRule($rule, $content, $filePath, (string) $ruleName),
                'method' => $this->applyMethodRule($rule, $content, $filePath, (string) $ruleName),
                'variable' => $this->applyVariableRule($rule, $content, $filePath, (string) $ruleName),
                'constant' => $this->applyConstantRule($rule, $content, $filePath, (string) $ruleName),
                default => [],
            };

            $issues = array_merge($issues, $ruleIssues);
        }

        return $issues;
    }

    /**
     * Apply regex rule
     */
    private function applyRegexRule(array $rule, string $content, string $filePath, string $ruleName): array
    {
        $issues = [];

        if (!isset($rule['pattern']) || !is_string($rule['pattern'])) {
            return $issues;
        }

        $pattern = $rule['pattern'];

        $patternString = (string) $pattern;
        if ($patternString === '') {
            return [];
        }
        $result = preg_match_all($patternString, $content, $matches, PREG_OFFSET_CAPTURE);
        if ($result !== false && $result > 0) {
            foreach ($matches[0] as $match) {
                $lineNumber = $this->findLineNumberFromOffset($content, (int) $match[1]);
                $issues[] = [
                    'rule' => $ruleName,
                    'type' => 'custom_rule',
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'severity' => $rule['severity'] ?? 'warning',
                    'message' => $rule['message'] ?? "Pattern '{$pattern}' found",
                    'pattern' => $pattern,
                    'match' => $match[0]
                ];
            }
        }

        return $issues;
    }

    /**
     * Apply function rule
     */
    private function applyFunctionRule(array $rule, string $content, string $filePath, string $ruleName): array
    {
        $issues = [];

        if (!isset($rule['pattern']) || !is_string($rule['pattern'])) {
            return $issues;
        }

        $functionName = $rule['pattern'];

        // Look for function calls
        $pattern = '/\b' . preg_quote($functionName, '/') . '\s*\(/';
        $result = preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
        if ($result !== false && $result > 0) {
            foreach ($matches[0] as $match) {
                $lineNumber = $this->findLineNumberFromOffset($content, (int) $match[1]);
                $issues[] = [
                    'rule' => $ruleName,
                    'type' => 'custom_rule',
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'severity' => $rule['severity'] ?? 'warning',
                    'message' => $rule['message'] ?? "Function '{$functionName}' is not allowed",
                    'pattern' => $functionName,
                    'match' => $match[0]
                ];
            }
        }

        return $issues;
    }

    /**
     * Apply class rule
     */
    private function applyClassRule(array $rule, string $content, string $filePath, string $ruleName): array
    {
        $issues = [];

        if (!isset($rule['pattern']) || !is_string($rule['pattern'])) {
            return $issues;
        }

        $className = $rule['pattern'];

        // Look for class usage (new, extends, implements, instanceof)
        $pattern = '/(new\s+|extends\s+|implements\s+|instanceof\s+)' . preg_quote($className, '/') . '\b/';
        $result = preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
        if ($result !== false && $result > 0) {
            foreach ($matches[0] as $match) {
                $lineNumber = $this->findLineNumberFromOffset($content, (int) $match[1]);
                $issues[] = [
                    'rule' => $ruleName,
                    'type' => 'custom_rule',
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'severity' => $rule['severity'] ?? 'warning',
                    'message' => $rule['message'] ?? "Class '{$className}' is not allowed",
                    'pattern' => $className,
                    'match' => $match[0]
                ];
            }
        }

        return $issues;
    }

    /**
     * Apply method rule
     */
    private function applyMethodRule(array $rule, string $content, string $filePath, string $ruleName): array
    {
        $issues = [];

        if (!isset($rule['pattern']) || !is_string($rule['pattern'])) {
            return $issues;
        }

        $methodName = $rule['pattern'];

        // Look for method calls
        $pattern = '/->' . preg_quote($methodName, '/') . '\s*\(/';
        $result = preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
        if ($result !== false && $result > 0) {
            foreach ($matches[0] as $match) {
                $lineNumber = $this->findLineNumberFromOffset($content, (int) $match[1]);
                $issues[] = [
                    'rule' => $ruleName,
                    'type' => 'custom_rule',
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'severity' => $rule['severity'] ?? 'warning',
                    'message' => $rule['message'] ?? "Method '{$methodName}' is not allowed",
                    'pattern' => $methodName,
                    'match' => $match[0]
                ];
            }
        }

        return $issues;
    }

    /**
     * Apply variable rule
     */
    private function applyVariableRule(array $rule, string $content, string $filePath, string $ruleName): array
    {
        $issues = [];

        if (!isset($rule['pattern']) || !is_string($rule['pattern'])) {
            return $issues;
        }

        $variableName = $rule['pattern'];

        // Look for variable usage
        $pattern = '/\$' . preg_quote($variableName, '/') . '\b/';
        $result = preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
        if ($result !== false && $result > 0) {
            foreach ($matches[0] as $match) {
                $lineNumber = $this->findLineNumberFromOffset($content, (int) $match[1]);
                $issues[] = [
                    'rule' => $ruleName,
                    'type' => 'custom_rule',
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'severity' => $rule['severity'] ?? 'warning',
                    'message' => $rule['message'] ?? "Variable '\${$variableName}' is not allowed",
                    'pattern' => $variableName,
                    'match' => $match[0]
                ];
            }
        }

        return $issues;
    }

    /**
     * Apply constant rule
     */
    private function applyConstantRule(array $rule, string $content, string $filePath, string $ruleName): array
    {
        $issues = [];

        if (!isset($rule['pattern']) || !is_string($rule['pattern'])) {
            return $issues;
        }

        $constantName = $rule['pattern'];

        // Look for constant usage
        $pattern = '/\b' . preg_quote($constantName, '/') . '\b/';
        $result = preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
        if ($result !== false && $result > 0) {
            foreach ($matches[0] as $match) {
                $lineNumber = $this->findLineNumberFromOffset($content, (int) $match[1]);
                $issues[] = [
                    'rule' => $ruleName,
                    'type' => 'custom_rule',
                    'file' => $filePath,
                    'line' => $lineNumber,
                    'severity' => $rule['severity'] ?? 'warning',
                    'message' => $rule['message'] ?? "Constant '{$constantName}' is not allowed",
                    'pattern' => $constantName,
                    'match' => $match[0]
                ];
            }
        }

        return $issues;
    }

    /**
     * Find line number from character offset
     */
    private function findLineNumberFromOffset(string $content, int $offset): int
    {
        $lineNumber = 1;
        for ($i = 0; $i < $offset && $i < strlen($content); $i++) {
            if ($content[$i] === "\n") {
                $lineNumber++;
            }
        }
        return $lineNumber;
    }

    /**
     * Get all available rules
     */
    public function getAllRules(): array
    {
        return $this->loadCustomRules();
    }

    /**
     * Validate a regex pattern
     */
    public function validatePattern(string $pattern): bool
    {
        $patternString = (string) $pattern;
        if ($patternString === '') {
            return false;
        }
        return @preg_match($patternString, '') !== false;
    }

    /**
     * Save a rule to the rules file
     */
    public function saveRule(string $name, array $rule): bool
    {
        $rules = $this->loadCustomRules();
        $rules[$name] = $rule;

        $jsonContent = json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($jsonContent === false) {
            return false;
        }

        return file_put_contents($this->rulesFile, $jsonContent) !== false;
    }

    /**
     * Check if a rule exists
     */
    public function ruleExists(string $name): bool
    {
        $rules = $this->loadCustomRules();
        return isset($rules[$name]);
    }

    /**
     * Delete a rule
     */
    public function deleteRule(string $name): bool
    {
        $rules = $this->loadCustomRules();

        if (!isset($rules[$name])) {
            return false;
        }

        unset($rules[$name]);

        $jsonContent = json_encode($rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($jsonContent === false) {
            return false;
        }

        return file_put_contents($this->rulesFile, $jsonContent) !== false;
    }

    /**
     * Ensure the rules directory exists
     */
    private function ensureDirectoryExists(): void
    {
        $dir = dirname($this->rulesFile);
        if (!is_dir($dir)) {
            mkdir($dir, 0755, true);
        }

        if (!is_dir($this->rulesDir)) {
            mkdir($this->rulesDir, 0755, true);
        }
    }
}

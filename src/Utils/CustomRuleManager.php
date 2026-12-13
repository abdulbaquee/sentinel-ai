<?php

declare(strict_types=1);

namespace Sentinel\Utils;

use RuntimeException;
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
    }

    /**
     * Load custom rules from file and directory
     *
     * @return array<string, mixed> Custom rules configuration
     */
    public function loadCustomRules(): array
    {
        $rules = $this->readRules($this->rulesFile);

        if (is_dir($this->rulesDir)) {
            $finder = new Finder();
            $finder->files()->in($this->rulesDir)->name('*.json')->sortByName();
            foreach ($finder as $file) {
                $additional = $this->readRules($file->getPathname());
                if (array_intersect_key($rules, $additional) !== []) {
                    throw new RuntimeException('Duplicate rule name in ' . $file->getPathname());
                }
                $rules += $additional;
            }
        }

        if (count($rules) > 100) {
            throw new RuntimeException('A project may use up to 100 custom rules.');
        }
        return $rules;
    }

    private function readRules(string $path): array
    {
        if (!file_exists($path)) {
            return [];
        }

        $content = file_get_contents($path, false, null, 0, 262145);
        if ($content === false || strlen($content) > 262144) {
            throw new RuntimeException('Cannot read custom rules file or file exceeds 256 KiB: ' . $path);
        }

        try {
            $data = json_decode($content, false, 32, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new RuntimeException('Invalid custom rules JSON in ' . $path . ': ' . $error->getMessage());
        }

        if (!$data instanceof \stdClass) {
            throw new RuntimeException('Expected an object keyed by rule name in ' . $path);
        }
        $rules = [];
        foreach (get_object_vars($data) as $name => $rule) {
            if (!is_string($name) || !$rule instanceof \stdClass || !$this->isValidRule($name, (array) $rule)) {
                throw new RuntimeException('Invalid custom rule ' . $name . ' in ' . $path);
            }
            $rules[$name] = (array) $rule;
        }
        return $rules;
    }

    public function isValidRule(string $name, array $rule): bool
    {
        $type = $rule['type'] ?? null;
        $pattern = $rule['pattern'] ?? null;
        return trim($name) !== ''
            && !is_numeric($name)
            && in_array($type, ['regex', 'function', 'class', 'method', 'variable', 'constant'], true)
            && is_string($pattern) && trim($pattern) !== '' && strlen($pattern) <= 1024
            && is_string($rule['message'] ?? null) && trim($rule['message']) !== ''
            && in_array($rule['severity'] ?? null, ['error', 'warning', 'info'], true)
            && (!array_key_exists('file_types', $rule) || $rule['file_types'] === ['php'])
            && ($type !== 'regex' || $this->validatePattern($pattern));
    }

    /**
     * Apply custom rules to a file
     */
    public function applyCustomRulesToFile(string $filePath, ?array $rules = null): array
    {
        $content = file_get_contents($filePath, false, null, 0, 262145);
        if ($content === false) {
            throw new RuntimeException('Cannot read file for custom rules: ' . $filePath);
        }
        return $this->applyCustomRules($content, $filePath, $rules);
    }

    /**
     * Apply validated textual rules to file contents.
     */
    public function applyCustomRules(string $content, string $filePath, ?array $rules = null): array
    {
        if (strlen($content) > 262144) {
            throw new RuntimeException('Custom rules file-size limit exceeded: ' . $filePath);
        }
        $issues = [];
        $rules ??= $this->loadCustomRules();

        foreach ($rules as $ruleName => $rule) {
            $ruleType = $rule['type'];
            $ruleIssues = match ($ruleType) {
                'regex' => $this->applyRegexRule($rule, $content, $filePath, (string) $ruleName),
                'function' => $this->applyFunctionRule($rule, $content, $filePath, (string) $ruleName),
                'class' => $this->applyClassRule($rule, $content, $filePath, (string) $ruleName),
                'method' => $this->applyMethodRule($rule, $content, $filePath, (string) $ruleName),
                'variable' => $this->applyVariableRule($rule, $content, $filePath, (string) $ruleName),
                'constant' => $this->applyConstantRule($rule, $content, $filePath, (string) $ruleName),
                default => throw new RuntimeException('Unsupported custom rule type: ' . $ruleType),
            };

            $issues = array_merge($issues, $ruleIssues);
            if (count($issues) > 1000) {
                throw new RuntimeException('Custom rules finding limit exceeded: ' . $filePath);
            }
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
        $result = $this->matchAll($patternString, $content, $matches, $filePath);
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
        $result = $this->matchAll($pattern, $content, $matches, $filePath);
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
        $result = $this->matchAll($pattern, $content, $matches, $filePath);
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
        $result = $this->matchAll($pattern, $content, $matches, $filePath);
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
        $result = $this->matchAll($pattern, $content, $matches, $filePath);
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
        $result = $this->matchAll($pattern, $content, $matches, $filePath);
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
    private function matchAll(string $pattern, string $content, ?array &$matches, string $filePath): int
    {
        $backtrack = ini_set('pcre.backtrack_limit', '100000');
        $recursion = ini_set('pcre.recursion_limit', '1000');
        try {
            $count = @preg_match_all($pattern, $content, $matches, PREG_OFFSET_CAPTURE);
            if ($count === false) {
                throw new RuntimeException(
                    'Custom rule matching failed in ' . $filePath . ': ' . preg_last_error_msg()
                );
            }
            if ($count > 1000) {
                throw new RuntimeException('Custom rule match limit exceeded: ' . $filePath);
            }
            return $count;
        } finally {
            if ($backtrack !== false) {
                ini_set('pcre.backtrack_limit', $backtrack);
            }
            if ($recursion !== false) {
                ini_set('pcre.recursion_limit', $recursion);
            }
        }
    }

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
        if (!$this->isValidRule($name, $rule)) {
            return false;
        }
        $rules = $this->readRules($this->rulesFile);
        if (!isset($rules[$name]) && $this->ruleExists($name)) {
            return false;
        }
        $rules[$name] = $rule;
        $this->ensureDirectoryExists();

        $jsonContent = json_encode((object) $rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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
        $rules = $this->readRules($this->rulesFile);

        if (!isset($rules[$name])) {
            return false;
        }

        unset($rules[$name]);

        $jsonContent = json_encode((object) $rules, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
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

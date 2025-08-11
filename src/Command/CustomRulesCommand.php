<?php

namespace Sentinel\Command;

use Sentinel\Utils\CustomRuleManager;
use Sentinel\Utils\Container;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

#[AsCommand(
    name: 'custom-rules',
    description: 'Manage custom analysis rules for Sentinel AI.',
)]
class CustomRulesCommand extends BaseCommand
{
    private CustomRuleManager $ruleManager;

    public function __construct(?Container $container = null)
    {
        parent::__construct($container);
        $this->ruleManager = $this->getService(CustomRuleManager::class);
    }

    protected function configure(): void
    {
        $this
            ->addOption(
                'list',
                'l',
                InputOption::VALUE_NONE,
                'List all custom rules.'
            )
            ->addOption(
                'create',
                'c',
                InputOption::VALUE_NONE,
                'Create a new custom rule.'
            )
            ->addOption(
                'delete',
                'd',
                InputOption::VALUE_REQUIRED,
                'Delete a custom rule by name.'
            )
            ->addOption(
                'validate',
                null,
                InputOption::VALUE_NONE,
                'Validate all custom rules.'
            )
            ->addOption(
                'export',
                'e',
                InputOption::VALUE_REQUIRED,
                'Export rules to a file.'
            )
            ->addOption(
                'import',
                'i',
                InputOption::VALUE_REQUIRED,
                'Import rules from a file.'
            );
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $io->title('Sentinel AI Custom Rules Manager');

        // Determine which action to take
        if ($input->getOption('list')) {
            return $this->listRules($io);
        }

        if ($input->getOption('create')) {
            return $this->createRule($io);
        }

        /** @var string|null $deleteRule */
        $deleteRule = $input->getOption('delete');
        if ($deleteRule !== null) {
            return $this->deleteRule($io, $deleteRule);
        }

        if ($input->getOption('validate')) {
            return $this->validateRules($io);
        }

        /** @var string|null $exportPath */
        $exportPath = $input->getOption('export');
        if ($exportPath !== null) {
            return $this->exportRules($io, $exportPath);
        }

        /** @var string|null $importPath */
        $importPath = $input->getOption('import');
        if ($importPath !== null) {
            return $this->importRules($io, $importPath);
        }

        // No specific option provided, show help
        $io->section('Available Actions:');
        $io->listing([
            '--list (-l): List all custom rules',
            '--create (-c): Create a new custom rule',
            '--delete (-d) <name>: Delete a custom rule',
            '--validate (-v): Validate all custom rules',
            '--export (-e) <file>: Export rules to a file',
            '--import (-i) <file>: Import rules from a file'
        ]);

        return Command::SUCCESS;
    }

    private function listRules(SymfonyStyle $io): int
    {
        /** @var array<string, array{pattern: string, severity: string, message: string, file_types?: array<string>}> $rules */
        $rules = $this->ruleManager->getAllRules();

        if (empty($rules)) {
            $io->info('No custom rules found.');
            return Command::SUCCESS;
        }

        $io->section('Custom Rules (' . count($rules) . ' found)');

        $rows = [];
        foreach ($rules as $ruleName => $rule) {
            $fileTypes = $rule['file_types'] ?? ['php'];
            $rows[] = [
                $ruleName,
                $rule['severity'],
                substr($rule['pattern'], 0, 50) . (strlen($rule['pattern']) > 50 ? '...' : ''),
                implode(', ', $fileTypes),
                substr($rule['message'], 0, 30) . (strlen($rule['message']) > 30 ? '...' : '')
            ];
        }

        $io->table(['Name', 'Severity', 'Pattern', 'File Types', 'Message'], $rows);

        return Command::SUCCESS;
    }

    private function createRule(SymfonyStyle $io): int
    {
        $io->section('Create New Custom Rule');

        // Get rule details from user
        /** @var string $name */
        $name = $io->ask('Rule name', null, function (?string $value): string {
            if ($value === null || $value === '') {
                throw new \RuntimeException('Rule name cannot be empty.');
            }
            return $value;
        });

        /** @var string $pattern */
        $pattern = $io->ask('Regex pattern', null, function (?string $value): string {
            if ($value === null || $value === '') {
                throw new \RuntimeException('Pattern cannot be empty.');
            }
            return $value;
        });

        /** @var string $severity */
        $severity = $io->choice('Severity level', ['error', 'warning'], 'warning');

        /** @var string $message */
        $message = $io->ask('Violation message', null, function (?string $value): string {
            if ($value === null || $value === '') {
                throw new \RuntimeException('Message cannot be empty.');
            }
            return $value;
        });

        /** @var string $fileTypesInput */
        $fileTypesInput = $io->ask('File types (comma-separated)', 'php');
        $fileTypes = array_map('trim', explode(',', $fileTypesInput));

        // Create rule array
        /** @var array{pattern: string, severity: string, message: string, file_types: array<string>} $rule */
        $rule = [
            'pattern' => $pattern,
            'severity' => $severity,
            'message' => $message,
            'file_types' => $fileTypes
        ];

        // Validate pattern
        if (!$this->ruleManager->validatePattern($pattern)) {
            $io->error('Invalid regex pattern provided.');
            return Command::FAILURE;
        }

        // Save rule
        if ($this->ruleManager->saveRule($name, $rule)) {
            $io->success('Custom rule created successfully: ' . $name);
            return Command::SUCCESS;
        }

        $io->error('Failed to create custom rule.');
        return Command::FAILURE;
    }

    private function deleteRule(SymfonyStyle $io, string $ruleName): int
    {
        if (!$this->ruleManager->ruleExists($ruleName)) {
            $io->error("Rule '{$ruleName}' does not exist.");
            return Command::FAILURE;
        }

        if (!$io->confirm("Are you sure you want to delete rule '{$ruleName}'?", false)) {
            $io->text('Delete operation cancelled.');
            return Command::SUCCESS;
        }

        if ($this->ruleManager->deleteRule($ruleName)) {
            $io->success("Rule '{$ruleName}' deleted successfully.");
            return Command::SUCCESS;
        }

        $io->error("Failed to delete rule '{$ruleName}'.");
        return Command::FAILURE;
    }

    private function validateRules(SymfonyStyle $io): int
    {
        /** @var array<string, array{pattern: string, severity: string, message: string}> $rules */
        $rules = $this->ruleManager->getAllRules();

        if (empty($rules)) {
            $io->info('No rules to validate.');
            return Command::SUCCESS;
        }

        $io->section('Validating Custom Rules');

        $validRules = 0;
        $invalidRules = 0;
        $errors = [];

        foreach ($rules as $ruleName => $rule) {
            if ($this->ruleManager->validatePattern($rule['pattern'])) {
                $validRules++;
                $io->text("✓ $ruleName: Valid");
            } else {
                $invalidRules++;
                $io->text("✗ $ruleName: Invalid pattern");
                $errors[] = "Rule '$ruleName' has invalid regex pattern: {$rule['pattern']}";
            }
        }

        $io->newLine();
        $io->writeln("Validation complete: {$validRules} valid, {$invalidRules} invalid");

        if (!empty($errors)) {
            $io->section('Validation Errors:');
            foreach ($errors as $error) {
                $io->text("• {$error}");
            }
            return Command::FAILURE;
        }

        $io->success('All rules are valid.');
        return Command::SUCCESS;
    }

    private function exportRules(SymfonyStyle $io, string $exportPath): int
    {
        /** @var array<string, array<string, mixed>> $rules */
        $rules = $this->ruleManager->getAllRules();

        if (empty($rules)) {
            $io->warning('No rules to export.');
            return Command::SUCCESS;
        }

        $exportData = [
            'export_date' => date('Y-m-d H:i:s'),
            'sentinel_version' => '1.0.0',
            'rules' => $rules
        ];

        $jsonData = json_encode($exportData, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        if ($jsonData === false) {
            $io->error('Failed to encode rules for export.');
            return Command::FAILURE;
        }

        if (file_put_contents($exportPath, $jsonData) === false) {
            $io->error("Failed to write export file: {$exportPath}");
            return Command::FAILURE;
        }

        $io->success("Rules exported successfully to: {$exportPath}");
        $io->text("Exported " . count($rules) . " rules");

        return Command::SUCCESS;
    }

    private function importRules(SymfonyStyle $io, string $importPath): int
    {
        if (!file_exists($importPath)) {
            $io->error("Import file does not exist: {$importPath}");
            return Command::FAILURE;
        }

        $jsonContent = file_get_contents($importPath);
        if ($jsonContent === false) {
            $io->error("Failed to read import file: {$importPath}");
            return Command::FAILURE;
        }

        /** @var array<string, mixed>|null $importData */
        $importData = json_decode($jsonContent, true);
        if (json_last_error() !== JSON_ERROR_NONE) {
            $io->error('Invalid JSON in import file: ' . json_last_error_msg());
            return Command::FAILURE;
        }

        if ($importData === null || !isset($importData['rules']) || !is_array($importData['rules'])) {
            $io->error('Invalid import file format. Expected structure with "rules" array.');
            return Command::FAILURE;
        }

        /** @var array<array<string, mixed>> $rulesToImport */
        $rulesToImport = $importData['rules'];

        $importedCount = 0;
        $skippedCount = 0;
        $errorCount = 0;

        foreach ($rulesToImport as $ruleName => $rule) {
            // Ensure $rule is an array
            if (!is_array($rule)) {
                $io->text("Skipping invalid rule (not an array)");
                $errorCount++;
                continue;
            }

            // Handle both new format (with rule name as key) and old format (with name in rule)
            /** @var string $actualRuleName */
            if (is_string($ruleName) && !is_numeric($ruleName)) {
                // New format: rule name is the key
                $actualRuleName = $ruleName;
            } elseif (isset($rule['name']) && is_string($rule['name'])) {
                // Old format: rule name is in the rule array
                $actualRuleName = $rule['name'];
            } else {
                $io->text("Skipping invalid rule (missing name)");
                $errorCount++;
                continue;
            }

            if (!isset($rule['pattern'], $rule['severity'], $rule['message'])) {
                $io->text("Skipping invalid rule '$actualRuleName' (missing required fields)");
                $errorCount++;
                continue;
            }

            // Ensure pattern, severity, and message are strings
            if (!is_string($rule['pattern']) || !is_string($rule['severity']) || !is_string($rule['message'])) {
                $io->text("Skipping invalid rule '$actualRuleName' (invalid field types)");
                $errorCount++;
                continue;
            }

            if ($this->ruleManager->ruleExists($actualRuleName)) {
                if (!$io->confirm("Rule '$actualRuleName' already exists. Overwrite?", false)) {
                    $skippedCount++;
                    continue;
                }
            }

            if (!$this->ruleManager->validatePattern($rule['pattern'])) {
                $io->text("Skipping rule '$actualRuleName': Invalid regex pattern");
                $errorCount++;
                continue;
            }

            // Create typed rule array
            $typedRule = [
                'pattern' => $rule['pattern'],
                'severity' => $rule['severity'],
                'message' => $rule['message'],
                'file_types' => isset($rule['file_types']) && is_array($rule['file_types']) ?
                               $rule['file_types'] : ['php']
            ];

            if ($this->ruleManager->saveRule($actualRuleName, $typedRule)) {
                $importedCount++;
                $io->text("✓ Imported: $actualRuleName");
            } else {
                $errorCount++;
                $io->text("✗ Failed to import: $actualRuleName");
            }
        }

        $io->newLine();
        $io->writeln("Import complete:");
        $io->text("• Imported: {$importedCount}");
        $io->text("• Skipped: {$skippedCount}");
        $io->text("• Errors: {$errorCount}");

        if ($importedCount > 0) {
            $io->success("Successfully imported {$importedCount} rules.");
        }

        return $errorCount > 0 ? Command::FAILURE : Command::SUCCESS;
    }
}

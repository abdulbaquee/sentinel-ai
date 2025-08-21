# ToolExecutor Class Documentation

## Overview

The `ToolExecutor` class implements the **"Extract-and-Execute"** pattern for the Sentinel AI tool. It provides a reliable way to access executable paths for analysis tools like `phpcs`, `phpstan`, and `phpmetrics`, whether the application is running from a local development environment or as a self-contained PHAR file.

## Purpose

The primary goal of `ToolExecutor` is to abstract the complexity of tool execution across different deployment scenarios:

- **Development Mode**: When running from source code, tools are accessed directly from `vendor/bin/`
- **Production Mode**: When running from a PHAR file, tools are extracted to a temporary directory and executed from there

## Class Structure

```php
<?php

namespace Sentinel\Support;

use Phar;
use InvalidArgumentException;
use RuntimeException;

class ToolExecutor
{
    private ?string $tempDir = null;
    private bool $isPhar = false;

    public function __construct()
    public function getExecutablePath(string $toolName): string
    public function cleanup(): void
    private function createTempDir(): void
    private function removeDirectory(string $dir): void
    private function getToolMapping(): array
}
```

## Key Features

### 1. Automatic PHAR Detection

The class automatically detects whether it's running from a PHAR file using `Phar::running(false)`:

```php
$this->isPhar = Phar::running(false) !== '';
```

### 2. Tool Mapping

Supports the following tools with their vendor paths:

| Tool Name | Vendor Path |
|-----------|-------------|
| `phpcs` | `vendor/squizlabs/php_codesniffer` |
| `phpstan` | `vendor/phpstan/phpstan` |
| `phpmetrics` | `vendor/phpmetrics/phpmetrics` |

### 3. Temporary Directory Management

- Creates unique temporary directories for each execution
- Automatically cleans up on script termination using `register_shutdown_function`
- Uses system temp directory with `/sentinel/run-{unique-id}` structure

### 4. Error Handling

- Throws `InvalidArgumentException` for unknown tools
- Throws `RuntimeException` for extraction or file system errors
- Validates executable existence and permissions

## Usage Examples

### Basic Usage

```php
use Sentinel\Support\ToolExecutor;
use Symfony\Component\Process\Process;

$executor = new ToolExecutor();

// Get executable path
$phpcsPath = $executor->getExecutablePath('phpcs');

// Use with Symfony Process
$process = new Process([$phpcsPath, '--version']);
$process->run();
echo $process->getOutput();
```

### Integration with Commands

```php
class AnalyzeCommand extends Command
{
    public function __construct(
        private readonly ToolExecutor $toolExecutor
    ) {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $phpcsPath = $this->toolExecutor->getExecutablePath('phpcs');
        $phpstanPath = $this->toolExecutor->getExecutablePath('phpstan');
        
        // Use the paths for analysis...
        
        return Command::SUCCESS;
    }
}
```

## Implementation Details

### Development Mode

When not running from a PHAR, the class simply returns relative paths:

```php
if (!$this->isPhar) {
    return "vendor/bin/{$toolName}";
}
```

### Production Mode (PHAR)

When running from a PHAR, the class performs the following steps:

1. **Create Temporary Directory**:
   ```php
   $baseTempDir = sys_get_temp_dir() . '/sentinel';
   $runId = uniqid('run-', true);
   $this->tempDir = $baseTempDir . '/' . $runId;
   ```

2. **Extract Tool Directory**:
   ```php
   $phar = new Phar(Phar::running(false));
   $phar->extractTo($this->tempDir, $vendorPath);
   ```

3. **Set Executable Permissions**:
   ```php
   chmod($executablePath, 0755);
   ```

4. **Return Absolute Path**:
   ```php
   return $extractedPath . '/bin/' . $toolName;
   ```

### Cleanup Process

The cleanup process is automatically registered in the constructor:

```php
if ($this->isPhar) {
    register_shutdown_function([$this, 'cleanup']);
}
```

The `cleanup()` method recursively removes the temporary directory and all its contents.

## Error Scenarios

### Unknown Tool

```php
try {
    $executor->getExecutablePath('unknown-tool');
} catch (InvalidArgumentException $e) {
    echo $e->getMessage(); // "Unknown tool: unknown-tool"
}
```

### Extraction Failure

```php
try {
    $executor->getExecutablePath('phpcs');
} catch (RuntimeException $e) {
    echo $e->getMessage(); // "Failed to extract phpcs from PHAR: ..."
}
```

### Executable Not Found

```php
try {
    $executor->getExecutablePath('phpcs');
} catch (RuntimeException $e) {
    echo $e->getMessage(); // "Executable not found at: /tmp/sentinel/run-123/..."
}
```

## Testing

The class includes comprehensive unit tests covering:

- Valid tool path retrieval
- Invalid tool exception handling
- PHAR vs development mode detection
- Temporary directory creation and cleanup
- Consistent path generation
- Error scenarios

Run tests with:

```bash
composer test -- --filter=ToolExecutorTest
```

## Performance Considerations

### Caching

- Temporary directories are created once per execution
- Extracted tools are reused within the same execution
- No caching across different executions (by design for security)

### Memory Usage

- Minimal memory footprint
- Temporary files are cleaned up automatically
- No persistent storage of extracted files

### Security

- Unique temporary directories prevent conflicts
- Automatic cleanup prevents disk space accumulation
- Executable permissions are set appropriately

## Integration Points

### With Symfony Console Commands

The `ToolExecutor` is designed to work seamlessly with Symfony Console commands:

```php
// In your command constructor
public function __construct(
    private readonly ToolExecutor $toolExecutor
) {
    parent::__construct();
}

// In your execute method
protected function execute(InputInterface $input, OutputInterface $output): int
{
    $tools = ['phpcs', 'phpstan', 'phpmetrics'];
    
    foreach ($tools as $tool) {
        $path = $this->toolExecutor->getExecutablePath($tool);
        // Use the tool...
    }
    
    return Command::SUCCESS;
}
```

### With Process Builder

Works well with Symfony's Process component:

```php
use Symfony\Component\Process\Process;

$executor = new ToolExecutor();
$phpcsPath = $executor->getExecutablePath('phpcs');

$process = new Process([$phpcsPath, '--standard=PSR12', 'src/']);
$process->run();

if ($process->isSuccessful()) {
    echo $process->getOutput();
} else {
    echo $process->getErrorOutput();
}
```

## Future Enhancements

Potential improvements for the `ToolExecutor` class:

1. **Additional Tools**: Support for more analysis tools
2. **Configuration**: Allow custom tool mappings via configuration
3. **Caching**: Optional persistent caching across executions
4. **Validation**: Tool version compatibility checking
5. **Parallel Execution**: Support for concurrent tool execution

## Troubleshooting

### Common Issues

1. **Permission Denied**: Ensure the script has write permissions to the temp directory
2. **PHAR Not Found**: Verify the PHAR file contains the expected vendor directories
3. **Cleanup Failures**: Check if the temp directory is being used by another process

### Debug Mode

To debug the `ToolExecutor`, you can temporarily modify the cleanup method to not remove the temp directory:

```php
public function cleanup(): void
{
    // Temporarily comment out for debugging
    // $this->removeDirectory($this->tempDir);
    echo "Temp directory: {$this->tempDir}\n";
}
```

This will help you inspect the extracted files and verify the extraction process.

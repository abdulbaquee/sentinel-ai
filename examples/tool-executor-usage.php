<?php

declare(strict_types=1);

require_once __DIR__ . '/../vendor/autoload.php';

use Sentinel\Support\ToolExecutor;
use Symfony\Component\Process\Process;

// Example usage of ToolExecutor
echo "🔧 Sentinel AI - ToolExecutor Example\n";
echo "=====================================\n\n";

try {
    $executor = new ToolExecutor();
    
    // Check if running from PHAR or development
    $isPhar = Phar::running(false) !== '';
    echo "Running from PHAR: " . ($isPhar ? "Yes" : "No") . "\n\n";
    
    // Example 1: Get PHPCS executable path
    echo "1. Getting PHPCS executable path...\n";
    $phpcsPath = $executor->getExecutablePath('phpcs');
    echo "   Path: {$phpcsPath}\n";
    
    // Example 2: Get PHPStan executable path
    echo "\n2. Getting PHPStan executable path...\n";
    $phpstanPath = $executor->getExecutablePath('phpstan');
    echo "   Path: {$phpstanPath}\n";
    
    // Example 3: Get PHPMetrics executable path
    echo "\n3. Getting PHPMetrics executable path...\n";
    $phpmetricsPath = $executor->getExecutablePath('phpmetrics');
    echo "   Path: {$phpmetricsPath}\n";
    
    // Example 4: Test PHPCS version (if available)
    echo "\n4. Testing PHPCS version...\n";
    if (file_exists($phpcsPath)) {
        $process = new Process([$phpcsPath, '--version']);
        $process->run();
        
        if ($process->isSuccessful()) {
            echo "   Version: " . trim($process->getOutput()) . "\n";
        } else {
            echo "   Error: " . $process->getErrorOutput() . "\n";
        }
    } else {
        echo "   PHPCS executable not found at: {$phpcsPath}\n";
    }
    
    // Example 5: Test invalid tool
    echo "\n5. Testing invalid tool...\n";
    try {
        $executor->getExecutablePath('invalid-tool');
        echo "   Unexpected: No exception thrown\n";
    } catch (InvalidArgumentException $e) {
        echo "   Expected error: " . $e->getMessage() . "\n";
    }
    
    echo "\n✅ ToolExecutor example completed successfully!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
    exit(1);
}

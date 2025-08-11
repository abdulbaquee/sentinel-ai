<?php

namespace Sentinel\Utils;

use Monolog\Logger;
use Monolog\Handler\StreamHandler;
use Monolog\Handler\RotatingFileHandler;
use Monolog\Formatter\LineFormatter;
use Throwable;

/**
 * Error Handler and Logger for Sentinel AI
 * Provides centralized error handling and logging capabilities
 */
class ErrorHandler
{
    private Logger $logger;
    private string $projectRoot;
    private bool $debugMode;

    public function __construct(string $projectRoot, bool $debugMode = false)
    {
        $this->projectRoot = $projectRoot;
        $this->debugMode = $debugMode;
        $this->setupLogger();
    }

    /**
     * Setup the logger with appropriate handlers
     */
    private function setupLogger(): void
    {
        $this->logger = new Logger('sentinel-ai');

        // Console handler for development
        if ($this->debugMode) {
            $consoleHandler = new StreamHandler('php://stderr', Logger::DEBUG);
            $consoleHandler->setFormatter(new LineFormatter(
                "[%datetime%] %level_name%: %message% %context%\n",
                'Y-m-d H:i:s'
            ));
            $this->logger->pushHandler($consoleHandler);
        }

        // File handler for production
        $logDir = $this->projectRoot . '/.sentinel/logs';
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }

        $fileHandler = new RotatingFileHandler(
            $logDir . '/sentinel.log',
            7, // Keep 7 days of logs
            Logger::INFO
        );
        
        $fileHandler->setFormatter(new LineFormatter(
            "[%datetime%] %level_name%: %message% %context% %extra%\n",
            'Y-m-d H:i:s'
        ));
        
        $this->logger->pushHandler($fileHandler);
    }

    /**
     * Log an error with context
     */
    public function logError(string $message, array $context = []): void
    {
        $this->logger->error($message, $context);
    }

    /**
     * Log a warning with context
     */
    public function logWarning(string $message, array $context = []): void
    {
        $this->logger->warning($message, $context);
    }

    /**
     * Log info message
     */
    public function logInfo(string $message, array $context = []): void
    {
        $this->logger->info($message, $context);
    }

    /**
     * Log debug message (only in debug mode)
     */
    public function logDebug(string $message, array $context = []): void
    {
        if ($this->debugMode) {
            $this->logger->debug($message, $context);
        }
    }

    /**
     * Handle an exception and log it
     */
    public function handleException(Throwable $exception, array $context = []): void
    {
        $errorContext = array_merge($context, [
            'exception' => get_class($exception),
            'message' => $exception->getMessage(),
            'file' => $exception->getFile(),
            'line' => $exception->getLine(),
            'trace' => $this->debugMode ? $exception->getTraceAsString() : 'Enable debug mode for stack trace'
        ]);

        $this->logger->error('Unhandled exception: ' . $exception->getMessage(), $errorContext);
    }

    /**
     * Handle a process error
     */
    public function handleProcessError(string $command, int $exitCode, string $output, string $errorOutput): void
    {
        $this->logError('Process execution failed', [
            'command' => $command,
            'exit_code' => $exitCode,
            'output' => substr($output, 0, 500), // Limit output length
            'error_output' => substr($errorOutput, 0, 500)
        ]);
    }

    /**
     * Handle file system errors
     */
    public function handleFileSystemError(string $operation, string $path, string $error): void
    {
        $this->logError('File system operation failed', [
            'operation' => $operation,
            'path' => $path,
            'error' => $error
        ]);
    }

    /**
     * Log analysis progress
     */
    public function logAnalysisProgress(string $stage, array $metrics = []): void
    {
        $this->logInfo("Analysis stage: {$stage}", $metrics);
    }

    /**
     * Log performance metrics
     */
    public function logPerformanceMetric(string $operation, float $duration, array $context = []): void
    {
        $context['duration_seconds'] = round($duration, 3);
        $this->logInfo("Performance: {$operation}", $context);
    }

    /**
     * Create a child logger with additional context
     */
    public function withContext(array $context): self
    {
        $handler = clone $this;
        $handler->logger = $this->logger->withName($this->logger->getName());
        
        // Add processors to include context in all log messages
        $handler->logger->pushProcessor(function ($record) use ($context) {
            $record['extra'] = array_merge($record['extra'] ?? [], $context);
            return $record;
        });

        return $handler;
    }

    /**
     * Get the underlying logger instance
     */
    public function getLogger(): Logger
    {
        return $this->logger;
    }

    /**
     * Check if debug mode is enabled
     */
    public function isDebugMode(): bool
    {
        return $this->debugMode;
    }

    /**
     * Enable or disable debug mode
     */
    public function setDebugMode(bool $enabled): void
    {
        $this->debugMode = $enabled;
        
        if ($enabled && !$this->hasConsoleHandler()) {
            $consoleHandler = new StreamHandler('php://stderr', Logger::DEBUG);
            $consoleHandler->setFormatter(new LineFormatter(
                "[%datetime%] %level_name%: %message% %context%\n",
                'Y-m-d H:i:s'
            ));
            $this->logger->pushHandler($consoleHandler);
        }
    }

    /**
     * Check if console handler is already present
     */
    private function hasConsoleHandler(): bool
    {
        foreach ($this->logger->getHandlers() as $handler) {
            if ($handler instanceof StreamHandler && $handler->getUrl() === 'php://stderr') {
                return true;
            }
        }
        return false;
    }
}

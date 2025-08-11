# Sentinel AI

[![Packagist Version](https://img.shields.io/packagist/v/abdulbaquee/sentinel-ai)](https://packagist.org/packages/abdulbaquee/sentinel-ai)
[![Packagist Downloads](https://img.shields.io/packagist/dt/abdulbaquee/sentinel-ai)](https://packagist.org/packages/abdulbaquee/sentinel-ai)
[![GitHub Tests](https://img.shields.io/github/actions/workflow/status/abdulbaquee/sentinel-ai/tests.yml?branch=main&label=tests)](https://github.com/abdulbaquee/sentinel-ai/actions)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

**Sentinel AI** is an intelligent AI-powered code review tool designed specifically for PHP projects. It provides automated analysis and insights to help developers maintain high code quality and security standards.

## Key Features

### **Comprehensive Code Analysis**
- **Multi-Tool Integration** - Combines PHP_CodeSniffer, Psalm, PhpMetrics, and custom duplicate detection
- **Real-time Analysis** - Instant feedback on code quality issues
- **Configurable Standards** - Support for PSR12, PSR2, Squiz, PEAR, Zend, MySource, and custom standards
- **Project-wide Scanning** - Analyze entire projects or specific directories

### **Security & Quality**
- **Static Analysis** - Detect type errors, security vulnerabilities, and code quality issues
- **Complexity Metrics** - Measure cyclomatic complexity and maintainability
- **Duplicate Detection** - Find and eliminate code duplication with configurable sensitivity
- **Best Practices** - Ensure adherence to PHP coding standards and industry best practices

### **Advanced Reporting & Analytics**
- **Enhanced HTML Reports** - Comprehensive analysis summaries with visual metrics
- **Quality Score Grading** - A-F letter grades for code quality assessment  
- **Risk Level Analysis** - LOW/MEDIUM/HIGH risk assessment with actionable insights
- **Interactive Dashboards** - Visual charts for issue distribution and trends
- **Maintenance Indexing** - Predictive maintenance effort scoring
- **Executive Summaries** - High-level views for stakeholders and management

### **Performance & Efficiency**
- **Incremental Analysis** - Cache results for faster subsequent runs
- **Parallel Processing** - Run multiple analyzers simultaneously
- **Memory Optimization** - Efficient processing for large codebases
- **Configurable Timeouts** - Control analysis duration for different project sizes
- **Selective Analysis** - Ignore specific directories and file patterns
- **Verbosity Control** - Adjust output detail from quiet to debug mode
- **Cross-Platform** - Works on macOS, Linux, and Windows

### **Developer Experience**
- **Global Installation** - Install once, use anywhere on your system
- **Simple Commands** - Intuitive CLI interface with helpful options
- **Rich Output** - Color-coded results with detailed error reporting
- **Integration Ready** - Perfect for CI/CD pipelines and development workflows
- **Dependency Analysis** - Comprehensive dependency scanning for security and updates
- **Automated Recommendations** - Specific, actionable suggestions for improvement

## Requirements

- **PHP**: 8.2 or higher
- **Extensions**: PHAR (built-in with PHP 5.3+)
- **Memory**: Minimum 128MB RAM (recommended 256MB+)
- **Disk Space**: ~100MB for installation

## Installation

### Local Development

1. Clone the repository:
```bash
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai
```

2. Install dependencies:
```bash
composer install
```

3. Build the PHAR file:
```bash
composer build
```

4. Use locally:
```bash
./bin/sentinel analyze src
# or
./sentinel.phar analyze src
```

## Usage

### Basic Analysis

Run Sentinel AI to analyze your PHP code:

```bash
# Analyze current directory
./bin/sentinel analyze .

# Analyze specific directory
./bin/sentinel analyze src

# Analyze specific file
./bin/sentinel analyze src/Command/AnalyzeCommand.php
```

### Available Commands

```bash
# List all available commands
./bin/sentinel list

# Show help for analyze command
./bin/sentinel analyze --help

# Show help for autofix command
./bin/sentinel autofix --help

# Show application version
./bin/sentinel --version
```

### Analysis Options

#### Coding Standards

Choose different coding standards for PHP_CodeSniffer analysis:

```bash
# Default PSR12 standard
./bin/sentinel analyze src

# PSR2 standard
./bin/sentinel analyze src --standard=PSR2

# Squiz standard (stricter)
./bin/sentinel analyze src -s Squiz

# Available standards: PSR12, PSR2, Squiz, PEAR, Zend, MySource, PSR1
./bin/sentinel analyze src --standard=PEAR

# Zend standard
./bin/sentinel analyze src --standard=Zend

# MySource standard
./bin/sentinel analyze src --standard=MySource

# PSR1 standard
./bin/sentinel analyze src --standard=PSR1
```

#### Ignoring Directories

Exclude specific directories from analysis:

```bash
# Ignore vendor directory
./bin/sentinel analyze . --ignore=vendor

# Ignore multiple directories
./bin/sentinel analyze . --ignore=vendor,node_modules,tests

# Short form
./bin/sentinel analyze . -i vendor

# Ignore with custom patterns
./bin/sentinel analyze . --ignore=vendor,*.cache,*.log
```

#### Timeout Settings

Control analysis duration for each tool:

```bash
# Default timeout (300 seconds)
./bin/sentinel analyze src

# Custom timeout
./bin/sentinel analyze src --timeout=500

# Short form
./bin/sentinel analyze src -t 500

# Quick analysis with short timeout
./bin/sentinel analyze src --timeout=60
```

#### Duplicate Detection

Configure duplicate code detection sensitivity:

```bash
# Default minimum lines (5)
./bin/sentinel analyze src

# More sensitive detection (3 lines)
./bin/sentinel analyze src --min-lines=3

# Less sensitive detection (10 lines)
./bin/sentinel analyze src --min-lines=10

# Short form
./bin/sentinel analyze src -l 3
```

### Advanced Usage

Combine multiple options for comprehensive analysis:

```bash
# Multiple options together
./bin/sentinel analyze . --ignore=vendor --standard=Squiz --timeout=600 --min-lines=3

# Short form combinations
./bin/sentinel analyze . -s Squiz -i vendor -t 500 -l 3

# Project-wide analysis with exclusions
./bin/sentinel analyze . --ignore=vendor,node_modules,tests,*.cache --timeout=900

# Quick analysis of specific directory
./bin/sentinel analyze src --timeout=120 --min-lines=5
```

### Analysis Tools

Sentinel AI integrates multiple code quality tools:

#### 1. PHP_CodeSniffer (PHPCS)
- **Purpose**: Code style and coding standard compliance
- **Standards**: PSR12, PSR2, Squiz, PEAR, Zend, MySource, PSR1
- **Output**: Errors and warnings with file locations
- **Options**: `--standard`, `--ignore`

#### 2. Psalm
- **Purpose**: Static analysis and type checking
- **Features**: Type safety, error detection, security analysis
- **Output**: Type errors, security issues, code quality problems
- **Configuration**: Uses `psalm.xml` for project-specific settings

#### 3. PhpMetrics
- **Purpose**: Code complexity and metrics analysis
- **Metrics**: Cyclomatic complexity, function count, maintainability
- **Output**: Average complexity, total functions analyzed
- **Configuration**: Uses JSON reports for detailed metrics

#### 4. PHPCpd (Custom Implementation)
- **Purpose**: Duplicate code detection
- **Features**: Configurable minimum line detection, boilerplate filtering
- **Output**: Duplicate code blocks with file locations
- **Options**: `--min-lines`

### Auto-Fix Code Style Issues

Automatically fix code style violations using Sentinel AI's built-in autofix command:

```bash
# Auto-fix with confirmation (recommended)
./bin/sentinel autofix src --standard=PSR12

# Auto-fix without confirmation (use with caution)
./bin/sentinel autofix src --standard=PSR12 --force

# Dry-run to see what would be fixed
./bin/sentinel autofix src --standard=PSR12 --dry-run

# Auto-fix with custom ignore patterns
./bin/sentinel autofix src --standard=PSR12 --ignore=vendor,tests

# Auto-fix specific file
./bin/sentinel autofix src/Command/AnalyzeCommand.php --standard=PSR12

# Auto-fix with different standards
./bin/sentinel autofix src --standard=PSR2
./bin/sentinel autofix src --standard=Squiz
./bin/sentinel autofix src --standard=PEAR
```

### Direct Tool Usage

For advanced users who want to run tools directly:

```bash
# PHP_CodeSniffer
./vendor/bin/phpcs src --standard=PSR12 --report=json

# Auto-fix code style issues (legacy method)
./vendor/bin/phpcbf src --standard=PSR12

# Psalm static analysis
./vendor/bin/psalm src --output-format=json

# PhpMetrics complexity analysis
./vendor/bin/phpmetrics src --report-json=report.json
```

### Verbosity Options

Control output detail level:

```bash
# Normal output (default)
./bin/sentinel analyze src

# More verbose output
./bin/sentinel analyze src -v

# Very verbose output
./bin/sentinel analyze src -vv

# Debug output
./bin/sentinel analyze src -vvv

# Quiet mode
./bin/sentinel analyze src -q
```

## PHAR Distribution

Sentinel AI can be distributed as a standalone PHAR file for easy deployment:

```bash
# Build the PHAR file
composer build

# Use the PHAR file directly
./sentinel.phar analyze src
```

### Global Installation

Install Sentinel AI globally on your system for easy access from anywhere:

#### Quick Installation

**macOS/Linux:**
```bash
# Download and run the installation script
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Or download and run manually
wget https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh
chmod +x install.sh
./install.sh
```

**Windows:**
```powershell
# Download and run the installation script
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content

# Or download and run manually
Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -OutFile "install.ps1"
.\install.ps1
```

#### Manual Installation

**macOS/Linux:**
```bash
# Download the latest release
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
chmod +x /usr/local/bin/sentinel

# Verify installation
sentinel --version
```

**Windows:**
```cmd
# Create tools directory
mkdir C:\tools

# Download the PHAR file
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o C:\tools\sentinel.phar

# Create batch file wrapper
echo @echo off > C:\tools\sentinel.bat
echo php "%~dp0sentinel.phar" %%* >> C:\tools\sentinel.bat

# Add to PATH (run as Administrator)
setx PATH "%PATH%;C:\tools"
```

After global installation, you can use Sentinel AI from any directory:
```bash
sentinel analyze src
sentinel analyze . --ignore=vendor
```

### PHAR Requirements

For building and executing PHAR files, ensure your PHP environment is properly configured. See our [PHAR Configuration Guide](docs/PHP_SETTINGS_PHAR.md) for detailed setup instructions.

**Quick Reference:** [PHAR Quick Reference](docs/PHAR_QUICK_REFERENCE.md)

## Examples

### Quick Start

```bash
# Install globally
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Analyze your project
sentinel analyze .

# Check specific directory with custom settings
sentinel analyze src --standard=PSR12 --timeout=300 --min-lines=5
```

### CI/CD Integration

```yaml
# GitHub Actions example
- name: Run Sentinel AI Analysis
  run: |
    curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
    sentinel analyze . --timeout=600 --ignore=vendor,node_modules
```

### Development Workflow

```bash
# Quick check before commit
sentinel analyze src --timeout=60

# Comprehensive analysis
sentinel analyze . --ignore=vendor,node_modules,tests --timeout=900

# Auto-fix code style issues
sentinel autofix src --standard=PSR12

# Check what would be fixed (dry-run)
sentinel autofix src --standard=PSR12 --dry-run

# Auto-fix without confirmation (CI/CD)
sentinel autofix src --standard=PSR12 --force
```

## Documentation

- [Global Installation Guide](docs/GLOBAL_INSTALLATION.md) - Complete guide for global installation
- [PHAR Configuration Guide](docs/PHP_SETTINGS_PHAR.md) - Comprehensive PHP settings for PHAR execution
- [PHAR Quick Reference](docs/PHAR_QUICK_REFERENCE.md) - Quick troubleshooting and configuration guide

## Troubleshooting

### Common Issues

#### "PHAR is disabled" Error
```bash
# Check PHP PHAR extension
php -r "var_dump(extension_loaded('phar'));"

# Enable PHAR in php.ini
echo "extension=phar" >> /usr/local/etc/php/php.ini
```

#### "Command not found" After Installation
```bash
# Check if sentinel is in PATH
which sentinel

# Reinstall with correct permissions
sudo chmod +x /usr/local/bin/sentinel
```

#### Analysis Timeout
```bash
# Increase timeout for large projects
sentinel analyze . --timeout=900

# Analyze specific directories only
sentinel analyze src --timeout=300
```

#### Memory Issues
```bash
# Increase PHP memory limit
php -d memory_limit=512M ./bin/sentinel analyze src
```

### Getting Help

- **Documentation**: Check our [comprehensive guides](docs/)
- **Issues**: Report bugs and feature requests on [GitHub Issues](https://github.com/abdulbaquee/sentinel-ai/issues)
- **Discussions**: Join the conversation on [GitHub Discussions](https://github.com/abdulbaquee/sentinel-ai/discussions)

## Contributing

We welcome contributions! Please see our [Contributing Guide](CONTRIBUTING.md) for details on how to submit pull requests, report issues, and contribute to the project.

### Development Setup

```bash
# Fork and clone the repository
git clone https://github.com/your-username/sentinel-ai.git
cd sentinel-ai

# Install dependencies
composer install

# Run the test suite
vendor/bin/phpunit

# Test with examples
./bin/sentinel analyze examples --security --architecture
```

## Testing

Sentinel AI includes a comprehensive test suite to ensure reliability and validate architectural improvements.

### Running Tests

```bash
# Run all tests
vendor/bin/phpunit

# Run specific test class
vendor/bin/phpunit tests/DependencyInjectionTest.php

# Run with verbose output
vendor/bin/phpunit --testdox
```

### Test Coverage

The test suite includes:
- **Dependency Injection Tests**: Validates container and service resolution
- **Architecture Tests**: Ensures proper service lifecycles
- **Integration Tests**: Validates end-to-end functionality

### Example Files

The `examples/` directory contains sample files for testing and demonstration:

```bash
# Test security analysis
./bin/sentinel analyze examples --security

# Test architecture analysis  
./bin/sentinel analyze examples --architecture

# Test autofix capabilities
./bin/sentinel autofix examples --dry-run
```

**⚠️ Warning**: Example files contain intentional security vulnerabilities for testing purposes and should never be used in production!
composer install

# Run tests
./vendor/bin/phpunit

# Build PHAR for testing
composer build

# Test the built PHAR
./sentinel.phar analyze src
```

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details. 

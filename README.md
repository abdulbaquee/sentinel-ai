# Sentinel AI

[![Packagist Version](https://img.shields.io/packagist/v/abdulbaquee/sentinel-ai)](https://packagist.org/packages/abdulbaquee/sentinel-ai)
[![Packagist Downloads](https://img.shields.io/packagist/dt/abdulbaquee/sentinel-ai)](https://packagist.org/packages/abdulbaquee/sentinel-ai)
[![GitHub Tests](https://img.shields.io/github/actions/workflow/status/abdulbaquee/sentinel-ai/tests.yml?branch=main&label=tests)](https://github.com/abdulbaquee/sentinel-ai/actions)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

**Sentinel AI** is an intelligent AI-powered code review tool designed specifically for PHP projects. It provides automated analysis and insights to help developers maintain high code quality and security standards.

## Key Features

- **Security Analysis** - Identifies potential security vulnerabilities and security anti-patterns
- **Architecture Review** - Analyzes code structure and architectural patterns
- **Complexity Assessment** - Evaluates code complexity and suggests improvements
- **Best Practices** - Ensures adherence to PHP coding standards and best practices

## Installation

1. Clone the repository:
```bash
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai
```

2. Install dependencies:
```bash
composer install
```

## Usage

### Basic Analysis

Run Sentinel AI to analyze your PHP code:

```bash
# Analyze current directory
./bin/sentinel analyze .

# Analyze specific directory
./bin/sentinel analyze src
```

### Coding Standards

Choose different coding standards for analysis:

```bash
# Default PSR12 standard
./bin/sentinel analyze src

# PSR2 standard
./bin/sentinel analyze src --standard=PSR2

# Squiz standard (stricter)
./bin/sentinel analyze src -s Squiz

# Available standards: PSR12, PSR2, Squiz, PEAR, Zend, MySource, PSR1
./bin/sentinel analyze src --standard=PEAR
```

### Ignoring Directories

Exclude specific directories from analysis:

```bash
# Ignore vendor directory
./bin/sentinel analyze . --ignore=vendor

# Ignore multiple directories
./bin/sentinel analyze . --ignore=vendor,node_modules,tests

# Short form
./bin/sentinel analyze . -i vendor
```

### Timeout Settings

Control analysis duration:

```bash
# Default timeout (300 seconds)
./bin/sentinel analyze src

# Custom timeout
./bin/sentinel analyze src --timeout=500
```

### Advanced Usage

Combine multiple options:

```bash
# Multiple options together
./bin/sentinel analyze . --ignore=vendor --standard=Squiz --timeout=600

# Short form combinations
./bin/sentinel analyze . -s Squiz -i vendor -t 500
```

### PHP Code Style Fixer

For direct PHP_CodeSniffer usage:

```bash
# Check code style with PSR12
./vendor/bin/phpcs src --standard=PSR12

# Auto-fix code style issues
./vendor/bin/phpcbf src --standard=PSR12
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

## Documentation

- [Global Installation Guide](docs/GLOBAL_INSTALLATION.md) - Complete guide for global installation
- [PHAR Configuration Guide](docs/PHP_SETTINGS_PHAR.md) - Comprehensive PHP settings for PHAR execution
- [PHAR Quick Reference](docs/PHAR_QUICK_REFERENCE.md) - Quick troubleshooting and configuration guide

## Contributing

We welcome contributions! Please see our [Contributing Guide](CONTRIBUTING.md) for details on how to submit pull requests, report issues, and contribute to the project.

## License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details. 

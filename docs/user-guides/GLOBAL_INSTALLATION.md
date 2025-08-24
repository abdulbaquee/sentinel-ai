# Global Installation Guide for Sentinel AI

This guide explains how to install Sentinel AI globally on your system, making it available as a command-line tool from anywhere, similar to Composer, PHPUnit, and other global tools.

## Table of Contents

- [Overview](#overview)
- [Prerequisites](#prerequisites)
- [Installation Methods](#installation-methods)
- [Platform-Specific Instructions](#platform-specific-instructions)
- [Verification](#verification)
- [Updating](#updating)
- [Uninstallation](#uninstallation)
- [Troubleshooting](#troubleshooting)

## Overview

Global installation allows you to use Sentinel AI from any directory on your system by simply running `sentinel` instead of `./sentinel.phar` or `php sentinel.phar`.

## Prerequisites

- PHP 8.2 or higher
- PHAR extension enabled
- Proper PHP configuration (see [PHAR Configuration Guide](PHP_SETTINGS_PHAR.md))

## Installation Methods

### Method 1: Manual Installation (Recommended)

#### Step 1: Build the PHAR File

```bash
# Clone the repository
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai

# Install dependencies
composer install

# Build the PHAR file
composer build
```

#### Step 2: Install Globally

**macOS/Linux:**
```bash
# Make the PHAR executable
chmod +x sentinel.phar

# Move to a directory in your PATH
sudo mv sentinel.phar /usr/local/bin/sentinel

# Verify installation
sentinel --version
```

**Windows:**
```cmd
# Create a batch file wrapper
echo @echo off > sentinel.bat
echo php "%~dp0sentinel.phar" %* >> sentinel.bat

# Move to a directory in your PATH
move sentinel.phar C:\tools\sentinel.phar
move sentinel.bat C:\tools\sentinel.bat

# Add C:\tools to your PATH environment variable
```

### Method 2: Using Composer Global Installation

#### Step 1: Create a Global Composer Package

Create a `composer.json` for global installation:

```json
{
    "name": "abdulbaquee/sentinel-ai-global",
    "description": "Global installation of Sentinel AI",
    "type": "project",
    "bin": ["sentinel"],
    "require": {
        "php": "^8.2"
    },
    "config": {
        "bin-dir": "bin"
    }
}
```

#### Step 2: Install Globally

```bash
# Install globally via Composer
composer global require abdulbaquee/sentinel-ai-global

# Or install from local path
composer global require file:///path/to/sentinel-ai
```

### Method 3: Using Package Managers

#### Homebrew (macOS)

```bash
# Create a Homebrew formula
brew tap abdulbaquee/sentinel-ai
brew install sentinel-ai
```

#### Chocolatey (Windows)

```powershell
# Install via Chocolatey
choco install sentinel-ai
```

#### Snap (Linux)

```bash
# Install via Snap
sudo snap install sentinel-ai
```

## Platform-Specific Instructions

### macOS

#### Using Homebrew (Recommended)

```bash
# Install via Homebrew
brew install abdulbaquee/sentinel-ai/sentinel-ai

# Or install manually
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
chmod +x /usr/local/bin/sentinel
```

#### Manual Installation

```bash
# Download the latest release
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel

# Make executable
chmod +x /usr/local/bin/sentinel

# Verify installation
sentinel --version
```

### Linux

#### Ubuntu/Debian

```bash
# Download and install
sudo curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
sudo chmod +x /usr/local/bin/sentinel

# Verify installation
sentinel --version
```

#### CentOS/RHEL/Fedora

```bash
# Download and install
sudo curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
sudo chmod +x /usr/local/bin/sentinel

# Verify installation
sentinel --version
```

#### Arch Linux

```bash
# Using AUR (if available)
yay -S sentinel-ai

# Or manual installation
sudo curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
sudo chmod +x /usr/local/bin/sentinel
```

### Windows

#### Using Chocolatey

```powershell
# Install Chocolatey if not already installed
# Then install Sentinel AI
choco install sentinel-ai
```

#### Manual Installation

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

#### Using PowerShell

```powershell
# Create tools directory
New-Item -ItemType Directory -Force -Path C:\tools

# Download the PHAR file
Invoke-WebRequest -Uri "https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar" -OutFile "C:\tools\sentinel.phar"

# Create PowerShell wrapper
@"
#!/usr/bin/env pwsh
php "C:\tools\sentinel.phar" $args
"@ | Out-File -FilePath "C:\tools\sentinel.ps1" -Encoding UTF8

# Add to PATH
$env:PATH += ";C:\tools"
[Environment]::SetEnvironmentVariable("PATH", $env:PATH, [EnvironmentVariableTarget]::User)
```

## Verification

After installation, verify that Sentinel AI is working correctly:

```bash
# Check version
sentinel --version

# Check help
sentinel --help

# Test analysis
sentinel analyze --help

# Run a quick test
sentinel analyze . --timeout=30
```

Expected output for version check:
```
Sentinel AI v1.0.0
```

## Updating

### Manual Update

```bash
# Download the latest version
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel

# Make executable (if needed)
chmod +x /usr/local/bin/sentinel

# Verify update
sentinel --version
```

### Using Package Managers

```bash
# Homebrew (macOS)
brew upgrade sentinel-ai

# Chocolatey (Windows)
choco upgrade sentinel-ai

# Snap (Linux)
sudo snap refresh sentinel-ai
```

## Uninstallation

### Manual Uninstallation

```bash
# Remove the executable
sudo rm /usr/local/bin/sentinel

# Or on Windows
del C:\tools\sentinel.phar
del C:\tools\sentinel.bat
```

### Using Package Managers

```bash
# Homebrew (macOS)
brew uninstall sentinel-ai

# Chocolatey (Windows)
choco uninstall sentinel-ai

# Snap (Linux)
sudo snap remove sentinel-ai
```

## Troubleshooting

### Common Issues

#### 1. "Command not found"

**Problem:** The `sentinel` command is not recognized.

**Solutions:**
```bash
# Check if the file exists
ls -la /usr/local/bin/sentinel

# Check PATH
echo $PATH

# Reinstall with correct permissions
sudo chmod +x /usr/local/bin/sentinel
```

#### 2. "Permission denied"

**Problem:** Cannot execute the PHAR file.

**Solution:**
```bash
# Fix permissions
chmod +x /usr/local/bin/sentinel

# Or reinstall
sudo curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
sudo chmod +x /usr/local/bin/sentinel
```

#### 3. "PHAR is disabled"

**Problem:** PHP PHAR extension is not enabled.

**Solution:** See [PHAR Configuration Guide](PHP_SETTINGS_PHAR.md)

#### 4. "PHP not found"

**Problem:** PHP is not in the system PATH.

**Solution:**
```bash
# Check PHP installation
which php

# Add PHP to PATH if needed
export PATH="/usr/local/bin:$PATH"
```

### Diagnostic Commands

```bash
# Check if Sentinel AI is installed
which sentinel

# Check file permissions
ls -la $(which sentinel)

# Check PHP version
php --version

# Check PHAR support
php -r "var_dump(extension_loaded('phar'));"

# Test PHAR execution
php -r "var_dump(class_exists('Phar'));"
```

## Advanced Configuration

### Custom Installation Directory

If you prefer a different installation directory:

```bash
# Create custom directory
mkdir -p ~/bin

# Install to custom directory
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o ~/bin/sentinel
chmod +x ~/bin/sentinel

# Add to PATH in your shell profile
echo 'export PATH="$HOME/bin:$PATH"' >> ~/.bashrc
echo 'export PATH="$HOME/bin:$PATH"' >> ~/.zshrc

# Reload shell
source ~/.bashrc
```

### Multiple Versions

To manage multiple versions of Sentinel AI:

```bash
# Create versioned directories
mkdir -p ~/tools/sentinel-ai/{1.0.0,1.1.0,latest}

# Install specific versions
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/download/v1.0.0/sentinel.phar -o ~/tools/sentinel-ai/1.0.0/sentinel
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/download/v1.1.0/sentinel.phar -o ~/tools/sentinel-ai/1.1.0/sentinel

# Create symlinks
ln -sf ~/tools/sentinel-ai/latest/sentinel ~/bin/sentinel
ln -sf ~/tools/sentinel-ai/1.0.0/sentinel ~/bin/sentinel-1.0.0
ln -sf ~/tools/sentinel-ai/1.1.0/sentinel ~/bin/sentinel-1.1.0
```

## References

- [PHAR Configuration Guide](PHP_SETTINGS_PHAR.md)
- [PHAR Quick Reference](PHAR_QUICK_REFERENCE.md)
- [Composer Global Installation](https://getcomposer.org/doc/03-cli.md#global)
- [PHP Installation Guide](https://www.php.net/manual/en/install.php)

## Version Information

- **Sentinel AI Version:** 1.0.0+
- **PHP Requirement:** 8.2+
- **Last Updated:** 2025-01-27
- **Supported Platforms:** macOS, Linux, Windows 
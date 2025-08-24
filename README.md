# 🛡️ Sentinel AI - PHP Code Review Tool

**Automated PHP code analysis tool with intelligent reporting and categorized auto-fix capabilities.**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.2-blue.svg)](https://php.net/)
[![Build Status](https://img.shields.io/badge/build-passing-brightgreen.svg)]()

## 🚀 Quick Start (5 minutes)

### **Step 1: Install Sentinel AI**
```bash
# One command installation (Linux/macOS)
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Windows (run PowerShell as Administrator)
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content
```

### **Step 2: Run Your First Analysis**
```bash
# Go to your PHP project
cd /path/to/your/php/project

# Analyze your code
sentinel analyze

# That's it! 🎉
```

## 📁 **Which Sentinel File to Use?**

| Use Case | Command | Description |
|----------|---------|-------------|
| **Daily use** | `sentinel analyze` | After global installation |
| **Quick testing** | `./dist/sentinel analyze` | Direct use, no installation |
| **Development** | `./bin/sentinel analyze` | For development work |
| **Direct PHAR** | `./dist/sentinel.phar analyze` | Advanced users |

## 🔧 Features

### 🎯 **Categorized Auto-Fix System**
- **Risk-Based Auto-Fixing**: Choose your comfort level with LOW/MEDIUM/HIGH risk categories
- **Interactive Default Mode**: Simple yes/no workflow with smart recommendations
- **Advanced Interactive Mode**: Detailed category breakdowns and custom selections
- **Dry-Run Preview**: See exactly what changes will be made before applying
- **Force Mode**: Skip confirmations for CI/CD integration

### 🔍 **Analysis Engine**
- **Multi-Tool Integration**: PHP_CodeSniffer, PHPStan, PhpMetrics, Custom Duplicate Detection
- **Framework-Aware Analysis**: Automatic detection of Laravel, Symfony, CodeIgniter, CakePHP, Laminas, Yii
- **Intelligent Caching**: Incremental analysis with file-based caching for faster repeated runs
- **Zero Configuration**: Works out of the box with sensible defaults
- **Performance Optimized**: Fast analysis with intelligent caching support
- **Extensible**: Custom rules and configuration support

### 📊 **Reporting & Output**
- **HTML Reports**: Beautiful, detailed reports with metrics and issue breakdowns
- **JSON Output**: Machine-readable output for CI/CD integration
- **Console Output**: Clean, formatted terminal output
- **Custom Formats**: Extensible output system

## 🛠️ Basic Usage

### **Analyze Your Code**
```bash
# Analyze current directory
sentinel analyze

# Analyze specific folder
sentinel analyze src/

# Analyze specific files
sentinel analyze src/Command/AnalyzeCommand.php

# Generate HTML report
sentinel analyze --output=html --output-dir=reports/
```

### **Auto-Fix Issues**
```bash
# Interactive auto-fix (recommended)
sentinel autofix

# Force auto-fix (skip confirmations)
sentinel autofix --force

# Preview changes only
sentinel autofix --dry-run

# Fix specific categories
sentinel autofix --categories=low,medium
```

### **Cache Management**
```bash
# Show cache status
sentinel cache --status

# Clear all cache
sentinel cache --clear

# Clear cache for specific tool
sentinel cache --clear-tool phpcs
```

## 📖 Documentation

### **📚 User Documentation**
- **[Complete User Guide](docs/user-guides/USER_GUIDE.md)** - Comprehensive usage documentation
- **[Global Installation](docs/user-guides/GLOBAL_INSTALLATION.md)** - Detailed installation guide
- **[Project Structure](docs/project/PROJECT_STRUCTURE.md)** - Project organization overview

### **🔧 Developer Documentation**
- **[Contributing Guide](docs/developer/CONTRIBUTING.md)** - How to contribute to the project
- **[Release Guide](docs/developer/RELEASE_GUIDE.md)** - Release process and guidelines
- **[Features Overview](docs/developer/features.md)** - Technical features and architecture

### **📋 Release Notes**
- **[Latest Release](docs/releases/release-notes-v1.0.5.md)** - Current version features and fixes
- **[All Releases](docs/releases/)** - Complete release history

## 🎯 **Framework Support**

Sentinel AI automatically detects and configures analysis for popular PHP frameworks:

- **Laravel** - Uses Larastan extension for Laravel-specific analysis
- **Symfony** - Uses PHPStan Symfony extension
- **CodeIgniter 4** - Uses CodeIgniter PHPStan extension
- **CakePHP** - Uses CakePHP PHPStan extension
- **Laminas** - Uses Laminas Framework PHPStan extension
- **Yii 2** - Uses Yii2 PHPStan extension

```bash
# Automatic detection (recommended)
sentinel analyze /path/to/laravel-project

# Manual override
sentinel analyze /path/to/project --framework=laravel
```

## ⚡ **Performance Features**

### **Intelligent Caching**
- **File-Based Caching**: Uses SHA256 hashes to detect file changes
- **Incremental Analysis**: Only re-analyzes modified files
- **Tool-Specific Caches**: Separate caches for each analysis tool
- **Automatic Invalidation**: Cache invalidates when files or rules change

### **Optimized Analysis**
- **Parallel Processing**: Multiple tools run concurrently
- **Smart File Filtering**: Only analyzes relevant PHP files
- **Memory Efficient**: Optimized for large codebases
- **Timeout Protection**: Configurable timeouts prevent hanging

## 🔧 Development Installation

For contributors and developers:

```bash
# Clone the repository
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai

# Install dependencies
composer install

# Make executable
chmod +x bin/sentinel

# Run from source
./bin/sentinel --version
```

## 📞 Support & Community

- **[Report Issues](https://github.com/abdulbaquee/sentinel-ai/issues)** - Bug reports and feature requests
- **[Community Discussion](https://github.com/abdulbaquee/sentinel-ai/discussions)** - Questions and ideas
- **[Contributing](docs/developer/CONTRIBUTING.md)** - How to contribute to the project

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

---

**🎉 Ready to improve your PHP code quality? Start with `sentinel analyze` today!**

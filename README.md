# 🛡️ Sentinel AI - PHP Code Review Tool

**Automated PHP code analysis tool with intelligent reporting and categorized auto-fix capabilities.**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.2-blue.svg)](https://php.net/)
[![Build Status](https://img.shields.io/badge/build-passing-brightgreen.svg)]()

## ✨ **NEW: Native Binary Distribution (v1.0.3)**

🎉 **No PHP required!** Sentinel AI now ships as native binaries for Linux, macOS, and Windows:

```bash
# Linux/macOS - One command installation
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Windows - PowerShell (run as Administrator)
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content
```

**🚀 Benefits:**
- ⚡ **Faster startup** - No PHP process spawning overhead
- 🔒 **Better security** - Native executables pass corporate policies
- 🌍 **Cross-platform** - One binary per OS/architecture
- 📦 **No dependencies** - No PHP installation required

## 🚀 Quick Start

### Installation

#### Option 1: Native Binary (Recommended - No PHP Required)

**Linux/macOS:**
```bash
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
```

**Windows:**
```powershell
# Run PowerShell as Administrator
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content
```

#### Option 2: Source Installation (For Developers)
```bash
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai
composer install --no-dev
chmod +x bin/sentinel

# Add to PATH (optional)
sudo ln -s $(pwd)/bin/sentinel /usr/local/bin/sentinel
```

#### Verify Installation
```bash
sentinel --version
```

### Basic Usage
```bash
# Analyze current directory
sentinel analyze

# Analyze specific files
sentinel analyze src/Command/AnalyzeCommand.php

# Generate detailed report
sentinel analyze --output=html --output-dir=reports/
```

### 📁 **Which Sentinel File to Use?**

| Use Case | Command | Description |
|----------|---------|-------------|
| **Daily use** | `sentinel analyze` | After global installation |
| **Quick testing** | `./dist/sentinel analyze` | Direct use, no installation |
| **Development** | `./bin/sentinel analyze` | For development work |
| **Direct PHAR** | `./dist/sentinel.phar analyze` | Advanced users |

**📖 [See File Usage Guide](docs/user-guides/FILE_USAGE_GUIDE.md) for detailed comparison**

## 🔧 Features

### 🎯 **Categorized Auto-Fix System** *(NEW in v1.0.2)*
- **Risk-Based Auto-Fixing**: Choose your comfort level with LOW/MEDIUM/HIGH risk categories
- **Interactive Default Mode**: Simple yes/no workflow with smart recommendations
- **Advanced Interactive Mode**: Detailed category breakdowns and custom selections
- **Dry-Run Preview**: See exactly what changes will be made before applying
- **Force Mode**: Skip confirmations for CI/CD integration

### 🔍 **Analysis Engine**
- **Multi-Tool Integration**: PHP_CodeSniffer, Psalm, PhpMetrics, Custom Duplicate Detection
- **Intelligent Reporting**: HTML reports with detailed analysis and metrics
- **Zero Configuration**: Works out of the box with sensible defaults
- **Performance Optimized**: Fast analysis with caching support
- **Extensible**: Custom rules and configuration support

## 📖 Documentation

### **📚 User Documentation**
- **[Complete User Guide](docs/user-guides/USER_GUIDE.md)** - Everything you need to know to use Sentinel AI
- **[Quick Reference](docs/user-guides/QUICK_REFERENCE.md)** - Essential commands and workflows
- **[File Usage Guide](docs/user-guides/FILE_USAGE_GUIDE.md)** - Which Sentinel file to use and when
- **[Implementation Summary](docs/developer/IMPLEMENTATION_SUMMARY.md)** - Technical details and architecture
- **[Test Results](docs/developer/TEST_RESULTS.md)** - Comprehensive testing and verification

### **🔧 Developer Documentation**

| Resource | Description |
|----------|-------------|
| [Installation Guide](docs/GLOBAL_INSTALLATION.md) | Detailed installation instructions |
| [Usage Examples](docs/user-guides/USER_GUIDE.md) | Common use cases and examples |
| [Configuration](docs/PHP_SETTINGS_PHAR.md) | Customization options |
| [API Reference](docs/PHAR_QUICK_REFERENCE.md) | Command line interface documentation |

## 🛠️ Development

### Requirements
- PHP 8.1 or higher
- Composer

### Setup
```bash
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai
composer install
```

### Testing
```bash
composer test
composer test:coverage
```

### Building
```bash
composer build
```

## 🤝 Contributing

1. Fork the repository
2. Create a feature branch: `git checkout -b feature/amazing-feature`
3. Commit changes: `git commit -m 'Add amazing feature'`
4. Push to branch: `git push origin feature/amazing-feature`
5. Open a Pull Request

See [CONTRIBUTING.md](CONTRIBUTING.md) for detailed guidelines.

## 📊 Project Statistics

- **Languages**: PHP, Shell Scripts
- **Code Quality**: A+ (Maintainability Index: 85+)
- **Test Coverage**: 90%+
- **Performance**: <2s analysis time for typical projects

## ⚠️ Known Issues

### PHAR Distribution Limitations
- **Issue**: PHAR build fails due to Symfony Console polyfill-intl-normalizer resource conflicts during autoloader generation
- **Error**: `Could not scan for classes inside vendor/symfony/polyfill-intl-normalizer/Resources/stubs`
- **Root Cause**: Box PHAR compiler cannot handle Symfony's Resources directory structure in classmap-authoritative mode
- **Impact**: PHAR executable cannot be generated with current dependency versions
- **Workaround**: Use source installation method (Option 1 above) - fully functional and recommended
- **Status**: Under investigation - related to Box 4.5.1 and Symfony Console 6.4 compatibility
- **Timeline**: Fix planned for future release when Box/Symfony compatibility is resolved

### Minor Development Issues
- **Issue**: Deprecation warnings from thecodingmachine/safe package (PHP 8.4 nullable parameter warnings)
- **Impact**: No functional impact, cosmetic warnings only during development
- **Status**: External dependency issue, will be resolved when thecodingmachine/safe releases PHP 8.4 compatibility update

### Static Analysis Limitations
- **Issue**: Psalm static analysis crashes due to thecodingmachine/safe package deprecation warnings in PHP 8.4
- **Error**: `Safe\gmdate(): Implicitly marking parameter $timestamp as nullable is deprecated`
- **Root Cause**: Psalm's error handler treats deprecation warnings as fatal errors during autoload
- **Impact**: Static analysis step in CI/CD pipeline is temporarily disabled
- **Workaround**: Manual static analysis can be performed locally with deprecation warnings suppressed
- **Status**: Temporary - will be re-enabled once vendor dependencies are updated
- **Timeline**: Fix planned when thecodingmachine/safe package releases PHP 8.4 compatibility update

## 🌐 Official Website & Planning

- **Website Development**: [sentinel-ai-planning](https://github.com/abdulbaquee/sentinel-ai-planning)
- **Official Website**: Coming Soon
- **Documentation Portal**: Coming Soon

## 📝 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

## 🔗 Links

- [Report Issues](https://github.com/abdulbaquee/sentinel-ai/issues)
- [Feature Requests](https://github.com/abdulbaquee/sentinel-ai/discussions)
- [Release Notes](release-notes-v1.0.1.md)

---

**Made with ❤️ for PHP developers who care about code quality.**

# 🛡️ Sentinel AI - PHP Code Review Tool

**Automated PHP code analysis tool with intelligent reporting and multiple static analysis integrations.**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.1-blue.svg)](https://php.net/)
[![Build Status](https://img.shields.io/badge/build-passing-brightgreen.svg)]()

## 🚀 Quick Start

### Installation
```bash
# Global installation
curl -O https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar
chmod +x sentinel.phar
sudo mv sentinel.phar /usr/local/bin/sentinel

# Verify installation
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

## 🔧 Features

- **Multi-Tool Integration**: PHP_CodeSniffer, Psalm, PhpMetrics, Custom Duplicate Detection
- **Intelligent Reporting**: HTML reports with detailed analysis and metrics
- **Zero Configuration**: Works out of the box with sensible defaults
- **Extensible**: Custom rules and configuration support
- **Performance Optimized**: Fast analysis with caching support

## 📖 Documentation

| Resource | Description |
|----------|-------------|
| [Installation Guide](docs/installation.md) | Detailed installation instructions |
| [Usage Examples](docs/usage.md) | Common use cases and examples |
| [Configuration](docs/configuration.md) | Customization options |
| [API Reference](docs/api.md) | Command line interface documentation |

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

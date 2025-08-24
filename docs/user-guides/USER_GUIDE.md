# 🛡️ Sentinel AI - Complete Developer's Guide

**The easiest way to review your PHP code automatically!**

[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)
[![PHP Version](https://img.shields.io/badge/php-%3E%3D8.2-blue.svg)](https://php.net/)

## 🚀 **Quick Start (5 minutes)**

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

Sentinel AI provides multiple executable options depending on your needs:

### **🚀 For End Users (After Installation)**
```bash
# After running install.sh or install.ps1
sentinel analyze /path/to/project/
sentinel autofix /path/to/project/ --force
```
- **Best for**: Daily use, production environments
- **Requires**: Global installation via install script
- **Works from**: Any directory on your system

### **📦 For Direct Use (No Installation)**
```bash
# Download and use directly
./dist/sentinel analyze /path/to/project/
./dist/sentinel autofix /path/to/project/ --force
```
- **Best for**: Quick testing, portable use
- **Requires**: PHP installed on target system
- **Works from**: The directory containing the binary

### **🔧 For Developers**
```bash
# Development version (requires dependencies)
./bin/sentinel analyze src/
./bin/sentinel autofix src/ --force
```
- **Best for**: Development, debugging, testing new features
- **Requires**: PHP + Composer dependencies installed
- **Works from**: Project root directory

### **📋 File Comparison**

| File | Size | Type | Use Case | Command |
|------|------|------|----------|---------|
| `sentinel` (global) | - | Global binary | **Daily use** | `sentinel analyze` |
| `dist/sentinel` | 901 bytes | Shell wrapper | **Production** | `./dist/sentinel analyze` |
| `bin/sentinel` | 925 bytes | Shell script | Development | `./bin/sentinel analyze` |
| `dist/sentinel.phar` | 489KB | PHAR archive | Direct PHAR | `./dist/sentinel.phar analyze` |

### **🎯 Quick Decision Guide**

- **"I want to install it globally"** → Use `install.sh` → Then use `sentinel analyze`
- **"I want to test it quickly"** → Use `./dist/sentinel analyze`
- **"I'm developing the tool"** → Use `./bin/sentinel analyze`
- **"I prefer direct PHAR access"** → Use `./dist/sentinel.phar analyze`

**All versions provide identical functionality** - the difference is just in how they're packaged and distributed!

## 📖 **What is Sentinel AI?**

Sentinel AI is your **automated code reviewer** that:
- 🔍 **Finds bugs** before they reach production
- 🎨 **Checks code style** automatically
- 📊 **Measures code quality** with metrics
- 🔧 **Fixes simple issues** automatically
- 📈 **Tracks improvements** over time

Think of it as having a **senior developer** review every line of your code!

## 🛠️ **Basic Usage**

### **Analyze Your Code**
```bash
# Analyze current directory
sentinel analyze

# Analyze specific folder
sentinel analyze src/

# Analyze specific file
sentinel analyze app/User.php

# Analyze with custom settings
sentinel analyze --timeout=60 --ignore=vendor,tests
```

### **Auto-Fix Code Issues**
```bash
# See what can be fixed (dry run)
sentinel autofix src/ --dry-run

# Actually fix the issues
sentinel autofix src/ --force

# Fix only specific types of issues
sentinel autofix src/ --categories="style,formatting"

# Interactive mode (choose what to fix)
sentinel autofix src/
```

### **Check Cache Status**
```bash
# See what's cached
sentinel cache --status

# Clear cache (force fresh analysis)
sentinel cache --clear

# See cache statistics
sentinel cache --stats
```

## 🎯 **Real-World Examples**

### **Example 1: Daily Code Review**
```bash
# Every morning, review your changes
cd /path/to/your/project
sentinel analyze

# Fix any style issues automatically
sentinel autofix . --force

# Check if everything is clean
sentinel analyze --no-cache
```

### **Example 2: Before Committing**
```bash
# Add this to your pre-commit hook
#!/bin/bash
sentinel analyze . --timeout=30
if [ $? -ne 0 ]; then
    echo "❌ Code review failed! Fix issues before committing."
    exit 1
fi
echo "✅ Code review passed!"
```

### **Example 3: CI/CD Pipeline**
```bash
# In your GitHub Actions workflow
- name: Code Review
  run: |
    sentinel analyze . --timeout=60
    sentinel autofix . --force
    sentinel analyze . --no-cache
```

## 📊 **Understanding the Results**

### **What Each Tool Does**

| Tool | What It Finds | Example Issues |
|------|---------------|----------------|
| **PHP_CodeSniffer** | Code style violations | Missing spaces, wrong indentation |
| **PHPStan** | Potential bugs | Undefined variables, type mismatches |
| **PhpMetrics** | Code complexity | Functions too long, too many parameters |
| **PHPCpd** | Duplicate code | Copy-pasted functions, repeated logic |

### **Reading the Output**
```
Sentinel AI
===========

Analyzing: /path/to/your/project
----------------------------------------

PHP_CodeSniffer Results: Found 5 errors and 12 warnings.
PHPStan Results: Found 0 issues.
PhpMetrics Results: Average Complexity: 15.2
PHPCpd Results: Found 8 duplicated blocks.

[OK] HTML report generated: /path/to/report.html
```

### **HTML Report**
- 📊 **Visual dashboard** with charts and graphs
- 🔍 **Detailed issue list** with line numbers
- 📈 **Trends over time** (if you run regularly)
- 🎯 **Actionable recommendations**

## 🔧 **Advanced Features**

### **Custom Rules**
```bash
# Create your own rules
sentinel custom-rules --create my-rule

# List your rules
sentinel custom-rules --list

# Export/import rules
sentinel custom-rules --export rules.json
sentinel custom-rules --import rules.json
```

### **Security Analysis**
```bash
# Enable security checks
sentinel analyze --security

# This checks for:
# - Known vulnerabilities in dependencies
# - SQL injection patterns
# - XSS vulnerabilities
# - Insecure file operations
```

### **Architecture Analysis**
```bash
# Check code architecture
sentinel analyze --architecture

# This finds:
# - Circular dependencies
# - God classes (too many responsibilities)
# - Code smells
# - Design pattern violations
```

## ⚙️ **Configuration Options**

### **Common Options**
```bash
# Set timeout (default: 300 seconds)
sentinel analyze --timeout=60

# Use different coding standard
sentinel analyze --standard=PSR2

# Ignore specific folders/files
sentinel analyze --ignore=vendor,tests,node_modules

# Generate custom report location
sentinel analyze --html-report=my-reports/

# Don't open browser automatically
sentinel analyze --no-open
```

### **Auto-Fix Options**
```bash
# Fix only specific risk levels
sentinel autofix . --risk-level=low

# Interactive mode (ask before each fix)
sentinel autofix . --interactive

# Show what categories are available
sentinel autofix . --show-categories
```

## 🚨 **Troubleshooting**

### **Common Issues**

#### **"PHP_CodeSniffer binary not found"**
```bash
# Install dependencies in your project
composer install

# Or install globally
composer global require squizlabs/php_codesniffer
```

#### **"Analysis takes too long"**
```bash
# Increase timeout
sentinel analyze --timeout=600

# Use cache (faster for unchanged files)
sentinel analyze --cache-only

# Ignore large directories
sentinel analyze --ignore=vendor,node_modules,storage
```

#### **"Too many false positives"**
```bash
# Create custom rules to ignore specific patterns
sentinel custom-rules --create ignore-false-positives

# Use different standards
sentinel analyze --standard=PSR2
```

### **Getting Help**
```bash
# Show all commands
sentinel list

# Get help for specific command
sentinel analyze --help
sentinel autofix --help

# Show version
sentinel --version
```

## 🎯 **Best Practices**

### **For Individual Developers**
1. **Run daily**: `sentinel analyze` before starting work
2. **Auto-fix regularly**: `sentinel autofix . --force`
3. **Check before commits**: Add to pre-commit hooks
4. **Review reports**: Look at HTML reports weekly

### **For Teams**
1. **Set standards**: Agree on coding standards
2. **CI/CD integration**: Add to build pipelines
3. **Regular reviews**: Schedule weekly code quality reviews
4. **Track metrics**: Monitor complexity trends

### **For Projects**
1. **Start early**: Use from project beginning
2. **Customize rules**: Create project-specific rules
3. **Document standards**: Share configuration with team
4. **Regular cleanup**: Schedule monthly code cleanup

## 📈 **Measuring Success**

### **Key Metrics to Track**
- **Issues per file**: Should decrease over time
- **Average complexity**: Keep under 15
- **Duplicate code**: Aim for < 5% of codebase
- **Style violations**: Should be near zero

### **Setting Goals**
```bash
# Example: Track weekly progress
echo "Week 1: $(sentinel analyze . | grep -o '[0-9]* issues')"
echo "Week 2: $(sentinel analyze . | grep -o '[0-9]* issues')"
# ... track improvement over time
```

## 🔄 **Integration Examples**

### **VS Code Integration**
```json
// .vscode/settings.json
{
    "php.validate.executablePath": "/usr/bin/php",
    "php.suggest.basic": false,
    "files.associations": {
        "*.php": "php"
    }
}
```

### **Git Hooks**
```bash
#!/bin/bash
# .git/hooks/pre-commit
sentinel analyze . --timeout=30
if [ $? -ne 0 ]; then
    echo "❌ Code review failed!"
    exit 1
fi
```

### **Docker Integration**
```dockerfile
# Dockerfile
FROM php:8.2-cli
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer
RUN curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
CMD ["sentinel", "analyze", "."]
```

## 🎉 **Success Stories**

### **Before Sentinel AI**
- ❌ Manual code reviews took hours
- ❌ Inconsistent coding standards
- ❌ Bugs found in production
- ❌ No code quality metrics

### **After Sentinel AI**
- ✅ Automated reviews in minutes
- ✅ Consistent code style
- ✅ Bugs caught early
- ✅ Measurable quality improvements

## 🆘 **Need Help?**

### **Documentation**
- 📖 **This Guide**: Complete usage instructions
- 🔧 **Implementation Guide**: Technical details
- 🧪 **Test Results**: System verification

### **Community**
- 🐛 **Issues**: Report bugs on GitHub
- 💡 **Feature Requests**: Suggest improvements
- 🤝 **Contributions**: Help improve Sentinel AI

### **Support**
```bash
# Get help for any command
sentinel --help
sentinel analyze --help
sentinel autofix --help

# Check system status
sentinel cache --status
```

## �� **Command Reference**

### **Main Commands**
```bash
sentinel analyze [path] [options]     # Analyze code quality
sentinel autofix [path] [options]     # Auto-fix code issues
sentinel cache [options]              # Manage analysis cache
sentinel custom-rules [options]       # Manage custom rules
sentinel list                         # Show all commands
sentinel --version                    # Show version
sentinel --help                       # Show help
```

### **Common Options**
```bash
--timeout=300                         # Set timeout in seconds
--standard=PSR12                      # Set coding standard
--ignore=vendor,tests                 # Ignore directories
--force                               # Skip confirmations
--dry-run                             # Preview changes only
--no-cache                            # Disable caching
--html-report=path                    # Custom report location
```

## 🎯 **Quick Reference Card**

### **Daily Workflow**
```bash
# Morning routine
sentinel analyze
sentinel autofix . --force
sentinel analyze --no-cache

# Before committing
sentinel analyze . --timeout=30

# Weekly review
sentinel analyze . --html-report=weekly-reports/
```

### **Common Patterns**
```bash
# New project setup
sentinel analyze . --ignore=vendor,tests
sentinel autofix . --force

# Large project analysis
sentinel analyze . --timeout=600 --ignore=vendor,node_modules

# Team code review
sentinel analyze . --html-report=team-reports/ --no-open
```

---

## 🚀 **Ready to Get Started?**

1. **Install**: `curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash`
2. **Analyze**: `sentinel analyze`
3. **Fix**: `sentinel autofix . --force`
4. **Repeat**: Make it part of your daily workflow!

**🎯 Your code will be cleaner, safer, and more maintainable in no time!**

---

*This guide covers everything you need to know to use Sentinel AI effectively. For technical details and advanced configuration, see the [Implementation Guide](IMPLEMENTATION_SUMMARY.md) and [Test Results](TEST_RESULTS.md).*

# 🚀 Sentinel AI - Quick Reference Card

## **Installation**
```bash
# Linux/macOS
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Windows (PowerShell as Administrator)
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content
```

## **Which File to Use?**
```bash
# After installation (recommended)
sentinel analyze

# Direct use (no installation)
./dist/sentinel analyze

# Development
./bin/sentinel analyze

# Direct PHAR
./dist/sentinel.phar analyze
```

## **Daily Commands**
```bash
# Analyze your code
sentinel analyze

# Auto-fix issues
sentinel autofix . --force

# Check cache status
sentinel cache --status

# Get help
sentinel --help
```

## **Common Options**
```bash
--timeout=300          # Set timeout (default: 300s)
--standard=PSR12       # Set coding standard
--ignore=vendor,tests  # Ignore directories
--force                # Skip confirmations
--dry-run              # Preview changes only
--no-cache             # Disable caching
```

## **Workflow Examples**
```bash
# Morning routine
sentinel analyze && sentinel autofix . --force

# Before commit
sentinel analyze . --timeout=30

# Weekly review
sentinel analyze . --html-report=reports/

# Clear cache
sentinel cache --clear
```

## **Troubleshooting**
```bash
# Install dependencies
composer install

# Check version
sentinel --version

# List commands
sentinel list

# Get command help
sentinel analyze --help
```

## **Integration**
```bash
# Git pre-commit hook
#!/bin/bash
sentinel analyze . --timeout=30 || exit 1

# CI/CD pipeline
sentinel analyze . --timeout=60
sentinel autofix . --force
```

---
*For complete documentation, see [USER_GUIDE.md](USER_GUIDE.md)*

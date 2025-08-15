# 📁 Sentinel AI - File Usage Guide

**Which Sentinel file should you use? Here's your complete guide!**

## 🎯 **Quick Decision Guide**

| Your Situation | Use This File | Command |
|----------------|---------------|---------|
| **Daily use, production** | `sentinel` (global) | `sentinel analyze` |
| **Quick testing, portable** | `dist/sentinel` | `./dist/sentinel analyze` |
| **Development, debugging** | `bin/sentinel` | `./bin/sentinel analyze` |
| **Direct PHAR access** | `dist/sentinel.phar` | `./dist/sentinel.phar analyze` |

## 📋 **Detailed File Comparison**

### **1. 🚀 `sentinel` (Global Installation)**
```bash
# After running install.sh or install.ps1
sentinel analyze /path/to/project/
sentinel autofix /path/to/project/ --force
```

**Characteristics:**
- ✅ **Installed globally** on your system
- ✅ **Works from any directory**
- ✅ **Professional distribution method**
- ✅ **Requires**: One-time installation
- ✅ **Best for**: Daily use, production environments

**Installation:**
```bash
# Linux/macOS
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Windows (PowerShell as Administrator)
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content
```

### **2. 📦 `dist/sentinel` (Production Binary)**
```bash
# Download and use directly
./dist/sentinel analyze /path/to/project/
./dist/sentinel autofix /path/to/project/ --force
```

**Characteristics:**
- ✅ **Single executable** (901 bytes)
- ✅ **No installation required**
- ✅ **Portable** - works from any directory
- ✅ **Requires**: PHP installed on target system
- ✅ **Best for**: Quick testing, portable use, distribution

**How it works:**
- Shell wrapper script that executes the PHAR file
- Provides native-like binary experience
- Automatically handles PHP version checking

### **3. 🔧 `bin/sentinel` (Development Version)**
```bash
# Development version (requires dependencies)
./bin/sentinel analyze src/
./bin/sentinel autofix src/ --force
```

**Characteristics:**
- ✅ **Fastest execution** (direct PHP)
- ✅ **Easy debugging** and development
- ✅ **Direct access** to source code
- ✅ **Requires**: PHP + Composer dependencies
- ✅ **Best for**: Development, testing new features

**Requirements:**
```bash
# Install dependencies first
composer install
```

### **4. 📦 `dist/sentinel.phar` (Direct PHAR)**
```bash
# Direct PHAR execution
./dist/sentinel.phar analyze /path/to/project/
./dist/sentinel.phar autofix /path/to/project/ --force
```

**Characteristics:**
- ✅ **Direct PHAR execution** (489KB)
- ✅ **No wrapper overhead**
- ✅ **Advanced user preference**
- ✅ **Requires**: PHP installed on target system
- ✅ **Best for**: Users who prefer direct PHAR access

## 🔍 **Technical Details**

### **File Sizes and Types**
| File | Size | Type | Description |
|------|------|------|-------------|
| `sentinel` (global) | - | Global binary | System-wide installation |
| `dist/sentinel` | 901 bytes | Shell wrapper | Native-like binary experience |
| `bin/sentinel` | 925 bytes | Shell script | Development entry point |
| `dist/sentinel.phar` | 489KB | PHAR archive | Self-contained PHP application |

### **Performance Comparison**
| File | Startup Speed | Memory Usage | Portability |
|------|---------------|--------------|-------------|
| `bin/sentinel` | ⚡ Fastest | 🟢 Low | 🔴 Project-specific |
| `dist/sentinel` | ⚡ Fast | 🟢 Low | 🟢 High |
| `dist/sentinel.phar` | 🟡 Medium | 🟡 Medium | 🟢 High |
| `sentinel` (global) | ⚡ Fast | 🟢 Low | 🟢 High |

## 🎯 **Use Case Scenarios**

### **Scenario 1: Daily Development**
```bash
# You're working on your PHP project daily
cd /path/to/your/project
sentinel analyze  # Global installation
sentinel autofix . --force
```

### **Scenario 2: Quick Testing**
```bash
# You want to test Sentinel AI quickly
wget https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel
chmod +x sentinel
./sentinel analyze /path/to/test/project/
```

### **Scenario 3: Development Work**
```bash
# You're developing Sentinel AI itself
cd /path/to/sentinel-ai
./bin/sentinel analyze src/
./bin/sentinel autofix src/ --force
```

### **Scenario 4: CI/CD Pipeline**
```bash
# In your CI/CD pipeline
wget https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel
chmod +x sentinel
./sentinel analyze . --timeout=300
./sentinel autofix . --force
```

### **Scenario 5: Portable Development**
```bash
# You want to carry Sentinel AI on a USB drive
cp dist/sentinel /path/to/usb/sentinel
# Use from any computer with PHP
/path/to/usb/sentinel analyze /path/to/project/
```

## 🔧 **Troubleshooting**

### **"Command not found" Error**
```bash
# If sentinel command is not found
# Option 1: Install globally
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Option 2: Use direct binary
./dist/sentinel analyze
```

### **"PHP not found" Error**
```bash
# Check if PHP is installed
php --version

# Install PHP if needed
# Ubuntu/Debian
sudo apt install php8.2-cli

# macOS
brew install php

# Windows
# Download from https://windows.php.net/
```

### **"Permission denied" Error**
```bash
# Make the file executable
chmod +x dist/sentinel
chmod +x bin/sentinel
chmod +x dist/sentinel.phar
```

## 📚 **Related Documentation**

- **[Complete User Guide](USER_GUIDE.md)** - Everything you need to know
- **[Quick Reference](QUICK_REFERENCE.md)** - Essential commands
- **[Installation Guide](../GLOBAL_INSTALLATION.md)** - Detailed installation instructions

## 🎉 **Summary**

**All Sentinel AI files provide identical functionality** - they're just packaged differently for different use cases:

- **🚀 For daily use**: Install globally with `install.sh`
- **📦 For quick testing**: Use `./dist/sentinel`
- **🔧 For development**: Use `./bin/sentinel`
- **📦 For direct access**: Use `./dist/sentinel.phar`

Choose the one that fits your workflow best!

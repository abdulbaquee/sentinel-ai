# 🌍 WebGrapple Sentinel - Portability Guide

> Historical material. For v1.0.7, follow the [current maintainer procedure](RELEASE_GUIDE.md) and the [verified PHAR installation guide](../user-guides/GLOBAL_INSTALLATION.md). Commands below are archived and should not be used for the current release.
>
> The portability claims below describe historical development goals, not verified platform support. Current release targets are PHP CLI 8.2.x and 8.3.x, subject to pending platform acceptance.

**Historical portability goals for the WebGrapple Sentinel project.**

## 🎯 **What Makes a Project Portable?**

A portable project should work correctly when:

- ✅ **Cloned to different paths** (e.g., `/home/user/projects/`, `C:\dev\`, `/tmp/`)
- ✅ **Used on different operating systems** (Linux, macOS, Windows)
- ✅ **Run by different users** with different home directories
- ✅ **Deployed to different environments** (development, staging, production)

## 📋 **Current Portability Status**

### **✅ Already Portable**

- **Source Code**: All PHP code uses relative paths
- **Configuration Files**: All config files use relative paths
- **Composer**: Uses relative paths for autoloading
- **Build Scripts**: Use relative paths for file operations
- **Documentation**: All documentation uses relative links

### **✅ Fixed Issues**

- **VS Code Settings**: Updated to use `${workspaceFolder}` instead of hardcoded paths
- **PHP CS Fixer**: Created portable configuration in `config/php-cs-fixer.php`
- **Terminal Profiles**: Use workspace-relative paths

## 🔧 **Portability Features**

### **1. Relative Paths Everywhere**

```php
// ✅ Good - Relative paths
$configPath = $this->projectRoot . '/config/phpstan.neon';
$sourcePath = __DIR__ . '/../src';

// ❌ Bad - Absolute paths
$configPath = '/var/www/html/sentinel-ai/config/phpstan.neon';
```

### **2. Environment-Agnostic Configuration**

```php
// ✅ Good - Uses project root
$projectRoot = getcwd();
$configPath = $projectRoot . '/config/phpstan.neon';

// ❌ Bad - Hardcoded paths
$configPath = '/var/www/html/sentinel-ai/config/phpstan.neon';
```

### **3. Cross-Platform Compatibility**

```bash
# ✅ Good - Works on all platforms
./bin/sentinel analyze src/
./dist/sentinel analyze /path/to/project/

# ❌ Bad - Platform-specific
/var/www/html/sentinel-ai/bin/sentinel analyze src/
```

## 🚀 **Testing Portability**

### **Test Scenario 1: Different Path**

```bash
# Clone to a different location
git clone https://github.com/abdulbaquee/sentinel-ai.git /tmp/test-sentinel
cd /tmp/test-sentinel

# Test that everything works
composer install
./bin/sentinel analyze src/
./dist/sentinel analyze /path/to/external/project/
```

### **Test Scenario 2: Different User**

```bash
# Switch to different user
sudo su - otheruser
cd /home/otheruser
git clone https://github.com/abdulbaquee/sentinel-ai.git
cd sentinel-ai

# Test functionality
composer install
./bin/sentinel --version
```

### **Test Scenario 3: Different OS**

```bash
# On Windows
git clone https://github.com/abdulbaquee/sentinel-ai.git C:\dev\sentinel-ai
cd C:\dev\sentinel-ai
composer install
.\bin\sentinel analyze src\
```

## 📁 **File Structure Portability**

### **Project Root Detection**

```php
// ✅ Good - Detect project root dynamically
class ProjectRootTrait
{
    protected function getProjectRoot(): string
    {
        return dirname(__DIR__, 2); // Go up from src/Command to project root
    }
}
```

### **Configuration Paths**

```php
// ✅ Good - Use relative paths from project root
$configPath = $this->projectRoot . '/config/phpstan.neon';
$configPath = $this->projectRoot . '/config/phpcs.xml';
$configPath = $this->projectRoot . '/config/phpunit.xml';
```

### **Build Outputs**

```php
// ✅ Good - Use relative paths
$distPath = $this->projectRoot . '/dist';
$cachePath = $this->projectRoot . '/.sentinel';
```

## 🔍 **Portability Checklist**

### **Before Committing**

- [ ] **No hardcoded paths** in source code
- [ ] **No absolute paths** in configuration
- [ ] **No user-specific paths** in scripts
- [ ] **No OS-specific paths** in documentation
- [ ] **All paths are relative** to project root
- [ ] **Test on different systems** if possible

### **Configuration Files**

- [ ] **composer.json**: Uses relative paths ✅
- [ ] **box.json**: Uses relative paths ✅
- [ ] **phpcs.xml**: Uses relative paths ✅
- [ ] **phpstan.neon**: Uses relative paths ✅
- [ ] **phpunit.xml**: Uses relative paths ✅
- [ ] **.editorconfig**: Uses relative paths ✅

### **Scripts and Build Tools**

- [ ] **build-binaries.sh**: Uses relative paths ✅
- [ ] **install.sh**: Uses relative paths ✅
- [ ] **install.ps1**: Uses relative paths ✅
- [ ] **GitHub Actions**: Uses relative paths ✅

## 🛠️ **Portability Best Practices**

### **1. Use Relative Paths**

```php
// ✅ Always use relative paths
$configPath = __DIR__ . '/../config/phpstan.neon';
$sourcePath = $this->projectRoot . '/src';
```

### **2. Detect Project Root**

```php
// ✅ Detect project root dynamically
protected function getProjectRoot(): string
{
    return dirname(__DIR__, 2); // Adjust levels as needed
}
```

### **3. Use Environment Variables**

```php
// ✅ Use environment variables when needed
$cacheDir = $_ENV['SENTINEL_CACHE_DIR'] ?? $this->projectRoot . '/.sentinel';
```

### **4. Cross-Platform Path Handling**

```php
// ✅ Use DIRECTORY_SEPARATOR for cross-platform compatibility
$configPath = $this->projectRoot . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'phpstan.neon';
```

### **5. Validate Paths**

```php
// ✅ Validate paths exist before using them
if (!file_exists($configPath)) {
    throw new RuntimeException("Configuration file not found: $configPath");
}
```

## 🔧 **Troubleshooting Portability Issues**

### **Common Issues**

#### **Issue 1: "Configuration file not found"**

```bash
# Problem: Hardcoded path in configuration
# Solution: Use relative paths
$configPath = $this->projectRoot . '/config/phpstan.neon';
```

#### **Issue 2: "Permission denied"**

```bash
# Problem: Scripts not executable
# Solution: Make scripts executable
chmod +x bin/sentinel
chmod +x scripts/*.sh
chmod +x install.sh
chmod +x uninstall.sh
```

#### **Issue 3: "PHP not found"**

```bash
# Problem: PHP not in PATH
# Solution: Use full path or ensure PHP is in PATH
which php
export PATH="/usr/local/bin:$PATH"
```

#### **Issue 4: "Composer not found"**

```bash
# Problem: Composer not installed
# Solution: Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

### **Debugging Commands**

```bash
# Check current working directory
pwd

# Check if files exist
ls -la config/
ls -la bin/
ls -la scripts/

# Check PHP version and location
php --version
which php

# Check Composer
composer --version
which composer

# Test relative paths
php -r "echo __DIR__ . PHP_EOL;"
```

## 🌐 **Cross-Platform Considerations**

### **Line Endings**

- **Linux/macOS**: LF (`\n`)
- **Windows**: CRLF (`\r\n`)
- **Solution**: Use `.editorconfig` and Git's `core.autocrlf`

### **Path Separators**

- **Linux/macOS**: Forward slash (`/`)
- **Windows**: Backslash (`\`)
- **Solution**: Use `DIRECTORY_SEPARATOR` or forward slashes (PHP handles both)

### **File Permissions**

- **Linux/macOS**: Executable permissions matter
- **Windows**: File extensions matter
- **Solution**: Make scripts executable and use proper extensions

### **Environment Variables**

- **Linux/macOS**: `$PATH`, `$HOME`
- **Windows**: `%PATH%`, `%USERPROFILE%`
- **Solution**: Use PHP's `$_ENV` or `getenv()`

## 📚 **Related Documentation**

- **[Installation Guide](../GLOBAL_INSTALLATION.md)** - System-wide installation
- **[File Usage Guide](../user-guides/FILE_USAGE_GUIDE.md)** - Which files to use
- **[Development Setup](.cursorrules)** - Development environment guidelines
- **[Testing Guide](TEST_RESULTS.md)** - Comprehensive testing procedures

## 🎉 **Portability Achievement**

Your WebGrapple Sentinel project was designed to be portable across the following environments. These remain historical development goals rather than verified support claims:

- ✅ **Any Linux distribution** (Ubuntu, CentOS, Alpine, etc.)
- ✅ **Any macOS version** (10.15+, 11+, 12+, 13+)
- ✅ **Any Windows version** (10, 11, Server editions)
- ✅ **Any path** (`/home/user/`, `C:\dev\`, `/tmp/`, etc.)
- ✅ **Any user** (with proper permissions)
- ✅ **Any environment** (development, staging, production)

**Historical note:** portability was a development objective. Verify each target platform against the current release acceptance evidence before making support claims.

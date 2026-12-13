# PHAR Build Deprecation Warning Fixes

> Historical material. For v1.0.7, follow the [current maintainer procedure](RELEASE_GUIDE.md) and the [verified PHAR installation guide](../user-guides/GLOBAL_INSTALLATION.md). Commands below are archived and should not be used for the current release.

## 🔍 **Problem Overview**

When building the WebGrapple Sentinel PHAR file with PHP 8.4, you may encounter numerous deprecation warnings from the `thecodingmachine/safe` package. These warnings are caused by PHP 8.4's stricter type system requirements for nullable parameters.

### **Example Warnings:**
```
PHP Deprecated: Safe\gmdate(): Implicitly marking parameter $timestamp as nullable is deprecated
PHP Deprecated: Safe\mktime(): Implicitly marking parameter $minute as nullable is deprecated
PHP Deprecated: Safe\substr(): Implicitly marking parameter $length as nullable is deprecated
```

## 🎯 **Root Cause**

The deprecation warnings originate from:
- **`humbug/box`** (PHAR builder) → requires `thecodingmachine/safe ^2.5`
- **`fidry/console`** → requires `thecodingmachine/safe ^2.0 || ^3.0`
- **`humbug/php-scoper`** → requires `thecodingmachine/safe ^2.0`

The `thecodingmachine/safe` package version 2.5.0 uses implicit nullable types that PHP 8.4 now deprecates.

## 🔧 **Solutions Implemented**

### **Solution 1: Updated Composer Scripts**

The main `build:phar` script now suppresses deprecation warnings:

```json
{
  "scripts": {
    "build:phar": "php -d phar.readonly=0 -d error_reporting=\"E_ALL & ~E_DEPRECATED\" vendor/bin/box compile"
  }
}
```

**Usage:**
```bash
composer run build:phar
```

### **Solution 2: Clean Build Script**

A dedicated clean build script that suppresses warnings and provides better feedback:

**File:** `scripts/build-phar-clean.sh`

**Features:**
- ✅ Suppresses deprecation warnings
- ✅ Comprehensive error handling
- ✅ Automatic testing of built PHAR
- ✅ Colored output for better UX
- ✅ File size reporting

**Usage:**
```bash
./scripts/build-phar-clean.sh
# or
composer run build:phar:clean
```

### **Solution 3: Environment-Based Build Script**

A flexible build script with configurable options via environment variables:

**File:** `scripts/build-phar-env.sh`

**Environment Variables:**
- `SUPPRESS_WARNINGS=true|false` - Suppress deprecation warnings (default: true)
- `VERBOSE=true|false` - Enable verbose output (default: false)
- `SKIP_TESTS=true|false` - Skip PHAR testing (default: false)
- `CLEAN_BUILD=true|false` - Clean previous build (default: true)

**Usage Examples:**
```bash
# Build with default settings (warnings suppressed)
./scripts/build-phar-env.sh

# Build with verbose output
VERBOSE=true ./scripts/build-phar-env.sh

# Build showing all warnings
SUPPRESS_WARNINGS=false ./scripts/build-phar-env.sh

# Build without testing
SKIP_TESTS=true ./scripts/build-phar-env.sh

# Show help
./scripts/build-phar-env.sh --help
```

**Composer Integration:**
```bash
composer run build:phar:env
```

### **Solution 4: Updated Build Binaries Script**

The main build script has been updated to suppress warnings:

**File:** `scripts/build-binaries.sh`

**Changes:**
- Modified to use warning suppression during PHAR compilation
- Maintains all existing functionality
- Provides clean output

## 📋 **Available Build Commands**

| Command | Description | Warning Suppression |
|---------|-------------|-------------------|
| `composer run build:phar` | Standard build with warnings suppressed | ✅ Yes |
| `composer run build:phar:clean` | Clean build with testing | ✅ Yes |
| `composer run build:phar:env` | Environment-based build | ✅ Configurable |
| `composer run build:local` | Full build process | ✅ Yes |
| `composer run build` | Direct box compile | ❌ No |

## 🧪 **Testing the Fixes**

### **Test with PHP 8.4 (Warnings Expected):**
```bash
# This should show warnings
php -d phar.readonly=0 vendor/bin/box compile
```

### **Test with Fixed Scripts (No Warnings):**
```bash
# These should be clean
composer run build:phar
./scripts/build-phar-clean.sh
./scripts/build-phar-env.sh
```

### **Test with Warnings Visible:**
```bash
# This will show all warnings
SUPPRESS_WARNINGS=false ./scripts/build-phar-env.sh
```

## 🔄 **Long-term Solutions**

### **Option 1: Wait for Package Updates**
- Monitor `humbug/box` for updates to newer `thecodingmachine/safe` versions
- The safe package team is working on PHP 8.4 compatibility

### **Option 2: Use PHP 8.3 for Development**
```bash
# Switch to PHP 8.3 (no warnings)
usephp83
composer run build:phar
```

### **Option 3: Manual Dependency Override**
If needed, you can override the safe package version in `composer.json`:
```json
{
  "require": {
    "thecodingmachine/safe": "^3.0"
  }
}
```

## 📊 **Impact Assessment**

| Aspect | Impact | Status |
|--------|--------|--------|
| **Functionality** | None | ✅ Working |
| **Performance** | None | ✅ No impact |
| **Build Process** | Visual noise | ✅ Fixed |
| **PHAR Quality** | None | ✅ No impact |
| **User Experience** | Improved | ✅ Clean output |

## 🎯 **Recommendations**

### **For Development:**
1. Use `composer run build:phar:clean` for daily builds
2. Use `./scripts/build-phar-env.sh` for custom builds
3. Consider using PHP 8.3 for development builds

### **For CI/CD:**
1. Use `composer run build:phar` for automated builds
2. Set `SUPPRESS_WARNINGS=true` in CI environment
3. Monitor for package updates

### **For Production:**
1. All solutions maintain full functionality
2. PHAR files work identically regardless of build method
3. No performance impact from warning suppression

## 🔍 **Monitoring**

- **Package Updates:** Monitor `humbug/box` and `thecodingmachine/safe` for updates
- **PHP Compatibility:** Test with new PHP versions as they're released
- **Build Success:** All build methods should produce identical PHAR files

## 📝 **Notes**

- The deprecation warnings are purely cosmetic and don't affect functionality
- All build methods produce identical PHAR files
- The fixes are backward compatible with PHP 8.2 and 8.3
- Future PHP versions may require additional updates

---

**Last Updated:** $(date)
**PHP Version Tested:** 8.4.8
**Status:** ✅ All solutions implemented and tested

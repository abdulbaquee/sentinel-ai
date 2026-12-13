# 🛡️ WebGrapple Sentinel - Laravel Analysis Strategy & Implementation Guide

> **Correction (v1.0.7):** The bundled Larastan 2.11.2 requires Illuminate `9.52.20+`, `10.48.28+` or `11.41.3+` below Laravel 12. Sentinel now reads the installed/locked Laravel version, not the declared Composer constraint, and falls back explicitly when the version is unknown, unsupported, or `laravel/framework` is absent from the target vendor directory. The obsolete `11.16` cutoff and dual-PHAR proposal below are historical strategy notes, not current release behavior.

## 📋 Table of Contents

1. [Executive Summary](#executive-summary)
2. [Problem Analysis](#problem-analysis)
3. [Research Findings](#research-findings)
4. [Solution Approaches](#solution-approaches)
5. [Recommended Implementation](#recommended-implementation)
6. [Long-term Maintenance](#long-term-maintenance)
7. [Migration Guide](#migration-guide)
8. [Troubleshooting](#troubleshooting)

---

## 🎯 Executive Summary

### Current Situation
- **Issue**: Laravel 12.x projects return 0 issues due to Larastan version incompatibility
- **Root Cause**: Larastan 2.x doesn't support Laravel 11.16+, Larastan 3.x requires PHPStan 2.0+
- **Impact**: Critical functionality failure for modern Laravel projects

### Recommended Solution
**Dual PHAR Strategy**: Create two specialized versions for maximum compatibility and user choice.

---

## 🔍 Problem Analysis

### The Core Issue
```bash
# Current behavior with Laravel 12.x
./sentinel analyze /path/to/laravel-12-project --framework=laravel
# Output: PHPStan Results: Found 0 issues. ⚠️
```

### Root Cause Chain
1. **Laravel 12.x** requires **Larastan 3.0+**
2. **Larastan 3.0+** requires **PHPStan 2.0+**
3. **PHPStan 2.0+** conflicts with other framework extensions
4. **Result**: Silent failure with 0 issues reported

### Version Compatibility Matrix
| Laravel Version | Larastan Version | PHPStan Version | Status |
|-----------------|------------------|-----------------|---------|
| < 9.52.20, or 10.x < 10.48.28, or 11.x < 11.41.3 | Not supported by bundled 2.11 | 1.x | ❌ Explicit fallback |
| 9.52.20+ below 10, 10.48.28+ below 11, 11.41.3+ below 12 | 2.11 | 1.12 | ✅ Framework analysis when target vendor is installed |
| 12.x | 3.x | 2.x | ❌ Not supported by this release |

---

## 📊 Research Findings

### 1. Dependency Analysis

#### Current Dependencies (Universal Version)
```json
{
    "phpstan/phpstan": "^1.10",
    "larastan/larastan": "^2.0",
    "phpstan/phpstan-symfony": "^1.3",
    "codeigniter/phpstan-codeigniter": "^1.1",
    "phungduckien/phpstan-cakephp": "^0.1.1",
    "slam/phpstan-laminas-framework": "^1.0",
    "proget-hq/phpstan-yii2": "^0.8.0"
}
```

#### Conflicts Identified
- **All non-Laravel extensions** require PHPStan 1.x
- **Larastan 3.0+** requires PHPStan 2.0+
- **Symfony Console** version conflicts with Laravel 12+
- **Result**: Impossible to upgrade Larastan without breaking other frameworks

### 2. Performance Analysis

#### Current Issues
- **Memory**: 256M limit insufficient for large Laravel projects
- **Timeout**: Large projects hit execution limits
- **Configuration**: Restrictive paths causing missed files
- **Working Directory**: Incorrect CWD for framework extensions

#### Solutions Implemented
- **Memory**: Increased to 2G (Larastan recommendation)
- **Paths**: Explicit source directories instead of project root
- **CWD**: Correct working directory for framework bootstrap
- **Fallback**: Smart version detection and graceful degradation

### 3. User Impact Analysis

#### Affected Users
- **Laravel 12.x developers**: 0 issues (critical failure)
- **Laravel 11.16+ developers**: 0 issues (critical failure)
- **Laravel 9-11 developers**: Full functionality ✅
- **Mixed framework users**: Partial functionality ⚠️

---

## 🛠️ Solution Approaches

### Approach 1: Current Implementation (Hybrid)
**Status**: ✅ **Working but limited**

```php
// Smart fallback logic
if (version_compare($laravelVersion, '11.16', '>=')) {
    // Use standard PHPStan for Laravel 12+
    return ['configPath' => $standardConfig, 'fallback' => true];
} else {
    // Use Larastan 2.x for Laravel 9-11
    return ['configPath' => $laravelConfig, 'fallback' => false];
}
```

**Pros:**
- ✅ Works for Laravel 9-11
- ✅ Graceful fallback for Laravel 12+
- ✅ No breaking changes
- ✅ Clear user feedback

**Cons:**
- ❌ Limited Laravel 12+ features
- ❌ Standard analysis only for newer Laravel versions

### Approach 2: Laravel-Only Focus
**Status**: 🎯 **Recommended for future**

```json
{
    "phpstan/phpstan": "^2.0",
    "larastan/larastan": "^3.0"
}
```

**Pros:**
- ✅ Full Laravel 9-12+ support
- ✅ No dependency conflicts
- ✅ Smaller PHAR size
- ✅ Better performance

**Cons:**
- ❌ No other framework support
- ❌ Breaking change for mixed users

### Approach 3: Dual PHAR Strategy
**Status**: 🚀 **Best long-term solution**

```
📦 sentinel-laravel.phar (Laravel-focused)
   → PHPStan 2.0 + Larastan 3.0
   → Full Laravel 9-12+ support
   → ~50MB, optimized

📦 sentinel-universal.phar (Multi-framework)
   → PHPStan 1.10 + Larastan 2.0 + All extensions
   → Laravel 9-11 + Other frameworks
   → ~75MB, comprehensive
```

**Pros:**
- ✅ User choice and flexibility
- ✅ Full Laravel support in dedicated version
- ✅ Backward compatibility maintained
- ✅ Optimized performance for each use case

**Cons:**
- ❌ Maintenance overhead (two versions)
- ❌ Release complexity
- ❌ Potential user confusion

---

## 🎯 Recommended Implementation

### Phase 1: Immediate Fix (Current)
**Timeline**: Immediate
**Status**: ✅ **Implemented and working**

```bash
# Current working solution
./sentinel analyze /path/to/laravel-project --framework=laravel
# Output: ⚠️ Warning + Standard PHPStan analysis
```

### Phase 2: Laravel-Only Version
**Timeline**: Next major release
**Goal**: Full Laravel support

```bash
# Build Laravel-focused version
composer build:laravel-phar

# Usage
./sentinel-laravel analyze /path/to/laravel-12-project
# Output: ✅ Full Laravel 12+ analysis
```

### Phase 3: Dual PHAR Strategy
**Timeline**: Future release
**Goal**: Maximum user flexibility

```bash
# User choice
./sentinel-laravel analyze /path/to/laravel-project    # Full Laravel support
./sentinel-universal analyze /path/to/mixed-project    # Multi-framework support
```

---

## 🔧 Long-term Maintenance

### 1. Version Management Strategy

#### Laravel Version Tracking
```php
class LaravelVersionTracker {
    private const VERSION_MATRIX = [
        '9.52.20' => ['larastan' => '2.0', 'phpstan' => '1.10'],
        '11.16.0' => ['larastan' => '3.0', 'phpstan' => '2.0'],
        '12.0.0' => ['larastan' => '3.0', 'phpstan' => '2.0'],
    ];
    
    public function getRecommendedVersions(string $laravelVersion): array {
        // Return optimal Larastan/PHPStan versions for given Laravel version
    }
}
```

#### Automated Testing Strategy
```yaml
# .github/workflows/test-versions.yml
name: Laravel Version Testing
on: [push, pull_request]

jobs:
  test-laravel-versions:
    runs-on: ubuntu-latest
    strategy:
      matrix:
        laravel-version: ['9.52.20', '10.0.0', '11.0.0', '12.0.0']
    
    steps:
      - name: Test Laravel ${{ matrix.laravel-version }}
        run: |
          composer create-project laravel/laravel test-project ${{ matrix.laravel-version }}
          ./sentinel analyze test-project --framework=laravel
```

### 2. Dependency Management

#### Regular Updates Schedule
```bash
# Monthly dependency review
composer outdated
composer audit

# Quarterly major version assessment
composer show larastan/larastan --available
composer show phpstan/phpstan --available
```

#### Breaking Change Detection
```php
class DependencyAnalyzer {
    public function detectBreakingChanges(): array {
        return [
            'larastan' => $this->checkLarastanCompatibility(),
            'phpstan' => $this->checkPhpStanCompatibility(),
            'frameworks' => $this->checkFrameworkCompatibility(),
        ];
    }
}
```

### 3. User Communication Strategy

#### Version Announcements
```markdown
# Release Notes Template

## 🚀 WebGrapple Sentinel v2.0.0

### ✨ New Features
- Full Laravel 12+ support
- Laravel-focused PHAR version
- Improved performance and reliability

### 🔄 Migration Guide
- Laravel developers: Use `sentinel-laravel.phar`
- Mixed projects: Continue with `sentinel-universal.phar`

### 📊 Compatibility Matrix
| Laravel Version | Recommended PHAR | Support Level |
|-----------------|------------------|---------------|
| 9.52.20+ | sentinel-laravel | ✅ Full |
| < 9.52.20 | sentinel-universal | ⚠️ Standard |
```

#### Deprecation Timeline
```yaml
# Deprecation Schedule
v2.0.0: Introduce Laravel-focused PHAR
v2.1.0: Deprecate universal PHAR for Laravel 12+
v3.0.0: Remove universal PHAR, Laravel-only
```

---

## 📚 Migration Guide

### For Laravel Developers

#### Current Users (Laravel 9-11)
```bash
# No action required - continue using current version
./sentinel analyze /path/to/project --framework=laravel
```

#### Laravel 12+ Users
```bash
# Option 1: Use current version (standard analysis)
./sentinel analyze /path/to/project --framework=laravel
# ⚠️ Warning: Using standard PHPStan analysis

# Option 2: Wait for Laravel-focused version
# (Coming in next release)
```

### For Mixed Framework Users

#### Current Setup
```bash
# Continue using universal version
./sentinel analyze /path/to/mixed-project
```

#### Future Options
```bash
# Laravel projects
./sentinel-laravel analyze /path/to/laravel-project

# Mixed projects  
./sentinel-universal analyze /path/to/mixed-project
```

---

## 🔍 Troubleshooting

### Common Issues

#### Issue: "0 issues found" on Laravel 12+
**Cause**: Larastan version incompatibility
**Solution**: 
```bash
# Check Laravel version
grep '"laravel/framework"' composer.json

# If Laravel 12+, use standard analysis
./sentinel analyze /path/to/project --framework=laravel
# ⚠️ Warning is expected, analysis still works
```

#### Issue: Memory exhausted
**Cause**: Large project analysis
**Solution**: 
```bash
# Increase memory limit
php -d memory_limit=2G sentinel.phar analyze /path/to/project
```

#### Issue: Timeout errors
**Cause**: Large project or slow analysis
**Solution**:
```bash
# Analyze specific directories
./sentinel analyze /path/to/project/app --framework=laravel
./sentinel analyze /path/to/project/config --framework=laravel
```

### Debug Commands

#### Check Framework Detection
```bash
# Verbose output
./sentinel analyze /path/to/project --framework=laravel --verbose

# Check generated config
grep -A 20 "Generated PHPStan config" output.log
```

#### Check Laravel Version
```bash
# Extract Laravel version
grep '"laravel/framework"' /path/to/project/composer.json
```

#### Test Specific Scenarios
```bash
# Test app directory only
./sentinel analyze /path/to/project/app --framework=laravel

# Test without framework detection
./sentinel analyze /path/to/project/app

# Compare results
diff <(./sentinel analyze app --framework=laravel) <(./sentinel analyze app)
```

---

## 📈 Performance Metrics

### Current Performance
```bash
# Laravel 9-11 (Full Larastan support)
Analysis Time: ~30-60 seconds
Memory Usage: ~200-400MB
Issues Found: Full Laravel-specific analysis

# Laravel 12+ (Standard PHPStan)
Analysis Time: ~20-40 seconds  
Memory Usage: ~150-300MB
Issues Found: Standard PHP analysis only
```

### Target Performance (Laravel-focused version)
```bash
# Laravel 9-12+ (Full Larastan 3.x support)
Analysis Time: ~25-50 seconds
Memory Usage: ~180-350MB
Issues Found: Full Laravel-specific analysis
PHAR Size: ~50MB (vs current ~75MB)
```

---

## 🎯 Success Metrics

### Technical Metrics
- [ ] Laravel 12+ projects return >0 issues
- [ ] No dependency conflicts in Laravel-focused version
- [ ] PHAR size reduced by 30%
- [ ] Analysis time improved by 20%

### User Experience Metrics
- [ ] 95% of Laravel users can analyze their projects
- [ ] Clear warning messages for version limitations
- [ ] Smooth migration path for users
- [ ] Positive user feedback on Laravel support

### Maintenance Metrics
- [ ] Automated testing for all Laravel versions
- [ ] Monthly dependency review process
- [ ] Clear deprecation timeline
- [ ] Comprehensive documentation

---

## 📞 Support & Resources

### Documentation Links
- [Larastan Documentation](https://github.com/larastan/larastan)
- [PHPStan Documentation](https://phpstan.org/)
- [Laravel Version Support](https://laravel.com/docs/releases)

### Community Resources
- GitHub Issues: Report bugs and feature requests
- Discussions: Community support and questions
- Releases: Version announcements and changelog

### Internal Resources
- Development Guide: `docs/developer/`
- User Guide: `docs/user-guides/`
- Release Notes: `docs/releases/`

---

*Last Updated: December 2024*
*Version: 1.0*
*Maintainer: WebGrapple Sentinel Team*

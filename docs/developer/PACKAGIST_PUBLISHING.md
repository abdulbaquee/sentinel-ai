# Publishing to Packagist

> Historical material. For v1.0.7, follow the [current maintainer procedure](RELEASE_GUIDE.md) and the [verified PHAR installation guide](../user-guides/GLOBAL_INSTALLATION.md). Commands below are archived and should not be used for the current release.

This guide explains how to publish WebGrapple Sentinel to Packagist for Composer installation.

## Prerequisites

1. **Packagist Account**: Create an account at https://packagist.org
2. **GitHub Integration**: Connect your GitHub account to Packagist
3. **Repository Access**: Ensure Packagist can access your repository

## Publishing Steps

### 1. Prepare the Package

The package is already configured for Packagist with:
- `composer.json` with proper package information
- `LICENSE` file (MIT)
- Proper namespace structure
- README.md with installation instructions

### 2. Submit to Packagist

1. **Go to**: https://packagist.org/packages/submit
2. **Repository URL**: Enter `https://github.com/abdulbaquee/sentinel-ai`
3. **Check**: Verify the package information is correct
4. **Submit**: Click "Submit" to publish

### 3. Configure Auto-Update

1. **Go to**: Your package page on Packagist
2. **Click**: "Settings" tab
3. **Enable**: "Auto-update" option
4. **Save**: Changes

### 4. Update Badges

After publishing, update the README.md badges:

```markdown
[![Packagist Version](https://img.shields.io/packagist/v/abdulbaquee/sentinel-ai)](https://packagist.org/packages/abdulbaquee/sentinel-ai)
[![Packagist Downloads](https://img.shields.io/packagist/dt/abdulbaquee/sentinel-ai)](https://packagist.org/packages/abdulbaquee/sentinel-ai)
[![Tests](https://img.shields.io/github/actions/workflow/status/abdulbaquee/sentinel-ai/tests.yml?branch=main&label=tests)](https://github.com/abdulbaquee/sentinel-ai/actions)
[![License](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)
```

## Installation via Composer

After publishing, users can install via Composer:

```bash
# Global installation
composer global require abdulbaquee/sentinel-ai

# Local installation
composer require abdulbaquee/sentinel-ai
```

## Benefits of Packagist Publishing

- **Composer Integration**: Users can install via Composer
- **Version Management**: Automatic version tracking
- **Dependency Resolution**: Handle dependencies automatically
- **Wider Distribution**: Reach more PHP developers

## Current Status

**Recommendation**: Keep the current PHAR-based distribution for now, as it's simpler and more direct for a standalone tool.

If you want to publish to Packagist later, follow this guide.

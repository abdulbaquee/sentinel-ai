# Production Deployment Guide

> Historical material. For v1.0.7, follow the [current maintainer procedure](RELEASE_GUIDE.md) and the [verified PHAR installation guide](../user-guides/GLOBAL_INSTALLATION.md). Commands below are archived and should not be used for the current release.

This guide provides comprehensive instructions for deploying WebGrapple Sentinel in a production environment.

## Prerequisites

### System Requirements

- **PHP**: 8.2 or higher
- **Memory**: Minimum 256MB RAM (recommended 512MB+)
- **Disk Space**: ~100MB for installation + cache space
- **Extensions**: PHAR (built-in with PHP 5.3+)

### Required PHP Extensions

```bash
# Check if required extensions are installed
php -m | grep -E "(phar|json|mbstring|openssl)"
```

## Installation Methods

### Method 1: Global Installation (Recommended)

#### Linux/macOS
```bash
# Download and install globally
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Verify installation
sentinel --version
```

#### Windows
```powershell
# Download and install globally
Invoke-Expression (Invoke-WebRequest -Uri "https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.ps1" -UseBasicParsing).Content

# Verify installation
sentinel --version
```

### Method 2: Manual Installation

#### Linux/macOS
```bash
# Download the latest release (after creating a GitHub release)
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel
chmod +x /usr/local/bin/sentinel

# Verify installation
sentinel --version
```

**Note**: If the download URL returns "not found", you need to create a GitHub release first. See the [Release Process](#release-process) section below. Private repositories work fine for releases, but API access may be limited.

#### Windows
```cmd
# Create tools directory
mkdir C:\tools

# Download the PHAR file
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o C:\tools\sentinel.phar

# Create batch file wrapper
echo @echo off > C:\tools\sentinel.bat
echo php "%~dp0sentinel.phar" %%* >> C:\tools\sentinel.bat

# Add to PATH (run as Administrator)
setx PATH "%PATH%;C:\tools"
```

### Method 3: Docker Installation

```dockerfile
# Dockerfile
FROM php:8.4-cli

# Install required extensions
RUN docker-php-ext-install phar

# Download WebGrapple Sentinel
RUN curl -L https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar -o /usr/local/bin/sentinel \
    && chmod +x /usr/local/bin/sentinel

# Set working directory
WORKDIR /app

# Create entrypoint
ENTRYPOINT ["sentinel"]
```

## Configuration

### Environment Variables

```bash
# Set PHP memory limit for large projects
export PHP_MEMORY_LIMIT=512M

# Set timeout for analysis (in seconds)
export SENTINEL_TIMEOUT=900

# Set cache directory
export SENTINEL_CACHE_DIR=/var/cache/sentinel
```

### PHP Configuration

Ensure your `php.ini` has the following settings:

```ini
; Enable PHAR extension
extension=phar

; Increase memory limit for large projects
memory_limit = 512M

; Increase execution time
max_execution_time = 900

; Enable error reporting (optional for production)
display_errors = Off
log_errors = On
error_log = /var/log/php_errors.log
```

## Production Usage

### Basic Analysis

```bash
# Analyze current directory
sentinel analyze .

# Analyze specific directory
sentinel analyze src

# Analyze with custom timeout
sentinel analyze . --timeout=600
```

### Advanced Configuration

```bash
# Analyze with specific coding standards
sentinel analyze src --standard=PSR12

# Ignore specific directories
sentinel analyze . --ignore=vendor,node_modules,tests

# Set minimum lines for duplicate detection
sentinel analyze src --min-lines=5

# Generate HTML report
sentinel analyze src --html-report
```

### Auto-fix Code Style Issues

```bash
# Auto-fix with confirmation
sentinel autofix src --standard=PSR12

# Auto-fix without confirmation (for CI/CD)
sentinel autofix src --standard=PSR12 --force

# Dry-run to see what would be fixed
sentinel autofix src --standard=PSR12 --dry-run
```

## CI/CD Integration

### GitHub Actions

```yaml
name: Code Quality Analysis

on:
  push:
    branches: [ main, develop ]
  pull_request:
    branches: [ main ]

jobs:
  analyze:
    runs-on: ubuntu-latest
    
    steps:
    - uses: actions/checkout@v4
    
    - name: Setup PHP
      uses: shivammathur/setup-php@v2
      with:
        php-version: '8.4'
        extensions: phar
        
    - name: Install WebGrapple Sentinel
      run: |
        curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
        
    - name: Run Analysis
      run: |
        sentinel analyze . --timeout=600 --ignore=vendor,node_modules,tests
        
    - name: Auto-fix Code Style
      run: |
        sentinel autofix src --standard=PSR12 --force
        
    - name: Commit fixes
      run: |
        git config --local user.email "action@github.com"
        git config --local user.name "GitHub Action"
        git add -A
        git commit -m "Auto-fix code style issues" || exit 0
        git push
```

### GitLab CI

```yaml
stages:
  - analyze

code_quality:
  stage: analyze
  image: php:8.4-cli
  before_script:
    - apt-get update && apt-get install -y curl
    - curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
  script:
    - sentinel analyze . --timeout=600 --ignore=vendor,node_modules,tests
    - sentinel autofix src --standard=PSR12 --force
  after_script:
    - git config --local user.email "gitlab@example.com"
    - git config --local user.name "GitLab CI"
    - git add -A
    - git commit -m "Auto-fix code style issues" || exit 0
    - git push origin HEAD:$CI_COMMIT_REF_NAME
```

### Jenkins Pipeline

```groovy
pipeline {
    agent any
    
    environment {
        PHP_VERSION = '8.4'
    }
    
    stages {
        stage('Setup') {
            steps {
                sh '''
                    # Install PHP if not available
                    if ! command -v php &> /dev/null; then
                        sudo apt-get update
                        sudo apt-get install -y php${PHP_VERSION}-cli php${PHP_VERSION}-phar
                    fi
                    
                    # Install WebGrapple Sentinel
                    curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
                '''
            }
        }
        
        stage('Analyze') {
            steps {
                sh '''
                    sentinel analyze . --timeout=600 --ignore=vendor,node_modules,tests
                '''
            }
        }
        
        stage('Auto-fix') {
            steps {
                sh '''
                    sentinel autofix src --standard=PSR12 --force
                '''
            }
        }
        
        stage('Commit') {
            steps {
                sh '''
                    git config --local user.email "jenkins@example.com"
                    git config --local user.name "Jenkins"
                    git add -A
                    git commit -m "Auto-fix code style issues" || exit 0
                    git push origin HEAD:${BRANCH_NAME}
                '''
            }
        }
    }
}
```

## Performance Optimization

### Memory Management

```bash
# For large projects, increase PHP memory limit
php -d memory_limit=1G sentinel analyze .

# Use incremental analysis to speed up subsequent runs
sentinel analyze . --cache-enabled
```

### Caching Strategy

```bash
# Clear cache when needed
sentinel cache clear

# View cache statistics
sentinel cache stats

# Cache is automatically managed for incremental analysis
```

### Parallel Processing

For very large projects, consider running analysis in parallel:

```bash
# Analyze different directories in parallel
sentinel analyze src &
sentinel analyze tests &
sentinel analyze docs &
wait
```

## Monitoring and Logging

### Log Configuration

```bash
# Enable verbose logging
sentinel analyze . -vvv

# Log to file
sentinel analyze . > analysis.log 2>&1
```

### Health Checks

```bash
# Check if WebGrapple Sentinel is working
sentinel --version

# Test analysis on a small directory
sentinel analyze . --timeout=30
```

## Security Considerations

### File Permissions

```bash
# Set appropriate permissions for the PHAR file
chmod 755 /usr/local/bin/sentinel

# Set appropriate permissions for cache directory
chmod 755 /var/cache/sentinel
```

### Network Security

- Ensure HTTPS is used when downloading the PHAR file
- Verify the checksum of downloaded files
- Use a private registry if available

### Access Control

```bash
# Restrict access to WebGrapple Sentinel if needed
chmod 750 /usr/local/bin/sentinel
chown root:developers /usr/local/bin/sentinel
```

## Troubleshooting

### Common Issues

#### PHAR Extension Not Available
```bash
# Check if PHAR extension is loaded
php -m | grep phar

# Enable PHAR extension
echo "extension=phar" >> /etc/php/8.4/cli/php.ini
```

#### Memory Issues
```bash
# Increase memory limit
php -d memory_limit=1G sentinel analyze .

# Check current memory usage
php -i | grep memory_limit
```

#### Timeout Issues
```bash
# Increase timeout
sentinel analyze . --timeout=900

# Check PHP execution time limit
php -i | grep max_execution_time
```

#### Cache Issues
```bash
# Clear cache
sentinel cache clear

# Check cache directory permissions
ls -la /var/cache/sentinel
```

### Performance Tuning

```bash
# Profile analysis performance
time sentinel analyze .

# Monitor memory usage
/usr/bin/time -v sentinel analyze .
```

## Backup and Recovery

### Backup Strategy

```bash
# Backup cache directory
tar -czf sentinel-cache-backup-$(date +%Y%m%d).tar.gz /var/cache/sentinel

# Backup configuration files
cp phpcs.xml /backup/
```

### Recovery Procedures

```bash
# Restore cache from backup
tar -xzf sentinel-cache-backup-20250101.tar.gz -C /

# Reinstall WebGrapple Sentinel if needed
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
```

## Release Process

### Creating a GitHub Release

Before users can download the PHAR file, you need to create a GitHub release:

1. **Build the PHAR file**:
   ```bash
   composer build
   ```

2. **Run the release script**:
   ```bash
   ./scripts/create-release.sh
   ```

3. **Create the GitHub release**:
   - Go to: https://github.com/abdulbaquee/sentinel-ai/releases
   - Click "Edit" on the created tag
   - Copy the release notes from the generated file
   - Upload the `sentinel.phar` file as an attachment
   - Mark as "Latest release"
   - Publish the release

4. **Verify the download URL**:
   ```bash
   curl -I https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar
   ```

### Release URLs

After creating a release, these URLs will be available:

- **Latest release**: `https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar`
- **Specific version**: `https://github.com/abdulbaquee/sentinel-ai/releases/download/v1.0.0/sentinel.phar`

## Support and Maintenance

### Regular Maintenance

```bash
# Update WebGrapple Sentinel
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash

# Clean old cache files
find /var/cache/sentinel -name "*.json" -mtime +30 -delete
```

### Monitoring

- Monitor disk space usage for cache directory
- Check analysis completion times
- Monitor memory usage during analysis
- Review error logs regularly

### Updates

- Subscribe to GitHub releases for updates
- Test new versions in staging environment
- Plan maintenance windows for updates
- Keep backup of current working version

## Conclusion

This production deployment guide covers all aspects of deploying WebGrapple Sentinel in a production environment. Follow these guidelines to ensure a stable, secure, and performant deployment.

For additional support, refer to:
- [Main Documentation](README.md)
- [Global Installation Guide](GLOBAL_INSTALLATION.md)
- [PHAR Configuration Guide](PHP_SETTINGS_PHAR.md)
- [GitHub Issues](https://github.com/abdulbaquee/sentinel-ai/issues)

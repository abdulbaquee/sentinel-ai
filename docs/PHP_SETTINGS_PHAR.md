# PHP Settings for PHAR Execution

This document provides comprehensive guidance on configuring PHP settings to enable PHAR (PHP Archive) file creation and execution, with a focus on security and best practices.

## Table of Contents

- [Overview](#overview)
- [Essential PHAR Settings](#essential-phar-settings)
- [Security Settings](#security-settings)
- [Configuration Examples](#configuration-examples)
- [Troubleshooting](#troubleshooting)
- [Security Best Practices](#security-best-practices)
- [Environment-Specific Configurations](#environment-specific-configurations)

## Overview

PHAR (PHP Archive) files are self-contained PHP applications that can be distributed and executed without requiring Composer or external dependencies. Proper PHP configuration is essential for both building and executing PHAR files securely.

## Essential PHAR Settings

### 1. PHAR Readonly Setting

**Setting:** `phar.readonly`

**Purpose:** Controls whether PHAR files can be created or modified.

**Values:**
- `On` - PHAR files are read-only (secure for production)
- `Off` - PHAR files can be created and modified (required for building)

**Configuration:**
```ini
; For building PHAR files (development)
phar.readonly = Off

; For production environments (security)
phar.readonly = On
```

### 2. PHAR Cache List

**Setting:** `phar.cache_list`

**Purpose:** Specifies a list of PHAR files to cache in memory.

**Configuration:**
```ini
; Empty (default) - no caching
phar.cache_list = 

; Specific PHAR files to cache
phar.cache_list = /path/to/app.phar,/path/to/lib.phar
```

## Security Settings

### 1. Disabled Functions

**Setting:** `disable_functions`

**Purpose:** Prevents execution of specific PHP functions for security.

**Impact on PHAR:** Must not include PHAR-related functions.

**Configuration:**
```ini
; Secure - doesn't block PHAR functionality
disable_functions = 

; Problematic - blocks PHAR execution
disable_functions = phar_open,phar_file_exists,phar_mount

; Alternative - block dangerous functions but allow PHAR
disable_functions = exec,system,passthru,shell_exec,proc_open
```

**PHAR-Related Functions to Avoid Blocking:**
- `phar_open`
- `phar_file_exists`
- `phar_mount`
- `phar_url_stat`
- `phar_dir_opendir`
- `phar_dir_readdir`
- `phar_dir_closedir`
- `phar_dir_rewinddir`

### 2. Disabled Classes

**Setting:** `disable_classes`

**Purpose:** Prevents instantiation of specific PHP classes.

**Impact on PHAR:** Must not include PHAR-related classes.

**Configuration:**
```ini
; Secure - doesn't block PHAR functionality
disable_classes = 

; Problematic - blocks PHAR classes
disable_classes = Phar,PharData,PharFileInfo,PharException
```

**PHAR-Related Classes to Avoid Blocking:**
- `Phar`
- `PharData`
- `PharFileInfo`
- `PharException`

### 3. Open Basedir Restriction

**Setting:** `open_basedir`

**Purpose:** Restricts file access to specified directories.

**Impact on PHAR:** Must allow access to PHAR files and their contents.

**Configuration:**
```ini
; No restrictions (default)
open_basedir = 

; Restrictive but PHAR-friendly
open_basedir = /var/www/html:/tmp:/usr/local/lib/php

; Problematic - blocks PHAR access
open_basedir = /var/www/html
```

### 4. URL Access Settings

**Setting:** `allow_url_fopen`

**Purpose:** Controls whether PHP can open URLs as files.

**Configuration:**
```ini
; Required for PHAR functionality
allow_url_fopen = On
```

**Setting:** `allow_url_include`

**Purpose:** Controls whether PHP can include URLs.

**Configuration:**
```ini
; Security best practice (keep Off)
allow_url_include = Off
```

## Configuration Examples

### Development Environment (Building PHARs)

```ini
; PHAR settings for development
phar.readonly = Off
phar.cache_list = 

; Security settings (permissive for development)
disable_functions = 
disable_classes = 
open_basedir = 
allow_url_fopen = On
allow_url_include = Off

; Additional development settings
display_errors = On
error_reporting = E_ALL
log_errors = On
```

### Production Environment (Executing PHARs)

```ini
; PHAR settings for production
phar.readonly = On
phar.cache_list = 

; Security settings (restrictive but PHAR-friendly)
disable_functions = exec,system,passthru,shell_exec,proc_open,popen,curl_exec,curl_multi_exec,parse_ini_file,show_source
disable_classes = 
open_basedir = /var/www/html:/tmp:/usr/local/lib/php
allow_url_fopen = On
allow_url_include = Off

; Additional production settings
display_errors = Off
error_reporting = E_ERROR | E_WARNING | E_PARSE
log_errors = On
```

### High-Security Environment

```ini
; PHAR settings
phar.readonly = On
phar.cache_list = 

; Strict security settings
disable_functions = \
    exec,system,passthru,shell_exec,proc_open,popen, \ ; // Process execution
    curl_exec,curl_multi_exec, \ ; // Network/HTTP requests
    parse_ini_file,show_source, \ ; // File parsing and source viewing
    file_get_contents,file_put_contents,fopen,fwrite,fread,fgets,fgetc,fscanf,file,readfile, \ ; // File reading/writing
    file_exists,is_readable,is_writable,is_executable,fileatime,filectime,filemtime,fileinode,fileowner,filegroup,fileperms,filesize,filetype,pathinfo,lstat,stat, \ ; // File info
    readlink,link,symlink,unlink,delete,copy,rename,mkdir,rmdir,chmod,chown,chgrp,touch,clearstatcache, \ ; // File system manipulation
    disk_free_space,disk_total_space,diskfreespace,realpath, \ ; // Disk and path functions
    fnmatch,glob,opendir,readdir,closedir,rewinddir,scandir,dir,chdir,getcwd,umask ; // Directory and pattern functions
disable_classes = 
open_basedir = /var/www/html:/tmp
allow_url_fopen = Off
allow_url_include = Off
```

## Troubleshooting

### Common Issues and Solutions

#### 1. "PHAR is disabled" Error

**Problem:** PHAR functionality is completely disabled.

**Solution:** Ensure PHAR extension is enabled:
```ini
extension=phar
```

#### 2. "Cannot create PHAR" Error

**Problem:** Unable to create PHAR files during build.

**Solution:** Set PHAR to writable mode:
```ini
phar.readonly = Off
```

#### 3. "PHAR file not found" Error

**Problem:** PHAR file exists but cannot be executed.

**Solution:** Check file permissions and open_basedir:
```bash
chmod +x your-app.phar
```

#### 4. "Function disabled" Error

**Problem:** PHAR-related functions are disabled.

**Solution:** Remove PHAR functions from disable_functions:
```ini
disable_functions = exec,system  ; Don't include phar_* functions
```

### Diagnostic Commands

Check current PHP settings:
```bash
php -i | grep -E "(phar|allow_url|open_basedir|disable_)"
```

Test PHAR functionality:
```bash
php -r "var_dump(extension_loaded('phar'));"
php -r "var_dump(ini_get('phar.readonly'));"
```

## Security Best Practices

### 1. Principle of Least Privilege

- Only enable necessary functions and classes
- Use restrictive open_basedir when possible
- Keep allow_url_include disabled

### 2. PHAR-Specific Security

- Use phar.readonly = On in production
- Validate PHAR files before execution
- Use HTTPS for PHAR downloads
- Implement proper file permissions

### 3. Environment Separation

- Use different configurations for development and production
- Implement proper change management for PHP settings
- Monitor and log PHAR file access

### 4. Regular Auditing

- Periodically review disabled functions and classes
- Monitor for new security vulnerabilities
- Keep PHP and extensions updated

## Environment-Specific Configurations

### Docker Environment

```dockerfile
# Dockerfile example
FROM php:8.2-cli

# Install PHAR extension
RUN docker-php-ext-install phar

# Configure PHP for PHAR
RUN echo "phar.readonly = Off" >> /usr/local/etc/php/conf.d/phar.ini
RUN echo "allow_url_fopen = On" >> /usr/local/etc/php/conf.d/phar.ini
```

### CI/CD Pipeline

```yaml
# GitHub Actions example
- name: Configure PHP for PHAR building
  run: |
    echo "phar.readonly = Off" >> $GITHUB_ENV
    echo "allow_url_fopen = On" >> $GITHUB_ENV
```

### Shared Hosting

For shared hosting environments where you cannot modify php.ini:

1. Use .htaccess for Apache:
```apache
php_value phar.readonly Off
php_value allow_url_fopen On
```

2. Use .user.ini for PHP-FPM:
```ini
phar.readonly = Off
allow_url_fopen = On
```

## References

- [PHP PHAR Documentation](https://www.php.net/manual/en/book.phar.php)
- [PHP Security Best Practices](https://www.php.net/manual/en/security.php)
- [Humbug Box Documentation](https://github.com/humbug/box)
- [PHP Configuration Directives](https://www.php.net/manual/en/ini.list.php)

## Version Information

- **PHP Version:** 8.2+
- **PHAR Extension:** Built-in (PHP 5.3+)
- **Last Updated:** 2025-01-27
- **Compatible with:** Sentinel AI v1.0+ 
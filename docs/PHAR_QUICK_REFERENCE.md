# PHAR Quick Reference Guide

A quick reference for PHP settings required for PHAR file creation and execution.

## Essential Settings

| Setting | Development | Production | Purpose |
|---------|-------------|------------|---------|
| `phar.readonly` | `Off` | `On` | Allow PHAR creation vs security |
| `allow_url_fopen` | `On` | `On` | Required for PHAR functionality |
| `allow_url_include` | `Off` | `Off` | Security best practice |
| `open_basedir` | (empty) | (restricted) | File access restrictions |
| `disable_functions` | (empty) | (restricted) | Function restrictions |
| `disable_classes` | (empty) | (restricted) | Class restrictions |

## Quick Configuration

### For Building PHARs
```ini
phar.readonly = Off
allow_url_fopen = On
allow_url_include = Off
disable_functions = 
disable_classes = 
open_basedir = 
```

### For Production
```ini
phar.readonly = On
allow_url_fopen = On
allow_url_include = Off
disable_functions = exec,system,passthru,shell_exec,proc_open
disable_classes = 
open_basedir = /var/www/html:/tmp
```

## Common Issues

### ❌ "PHAR is disabled"
```bash
# Check if PHAR extension is loaded
php -r "var_dump(extension_loaded('phar'));"
```

### ❌ "Cannot create PHAR"
```ini
# Set in php.ini
phar.readonly = Off
```

### ❌ "Function disabled"
```ini
# Ensure these functions are NOT in disable_functions
disable_functions = exec,system  # OK
disable_functions = phar_open,phar_file_exists  # BAD
```

### ❌ "PHAR file not found"
```bash
# Check file permissions
chmod +x your-app.phar
```

## Diagnostic Commands

```bash
# Check current PHAR settings
php -i | grep -E "(phar|allow_url|open_basedir|disable_)"

# Test PHAR functionality
php -r "var_dump(extension_loaded('phar'));"
php -r "var_dump(ini_get('phar.readonly'));"

# Check if PHAR can be created
php -r "var_dump(class_exists('Phar'));"
```

## Security Checklist

- [ ] `phar.readonly = On` in production
- [ ] `allow_url_include = Off`
- [ ] `disable_functions` doesn't include `phar_*` functions
- [ ] `disable_classes` doesn't include `Phar*` classes
- [ ] `open_basedir` allows PHAR access
- [ ] File permissions are secure (755 for PHAR files)

## Environment-Specific

### Docker
```dockerfile
RUN echo "phar.readonly = Off" >> /usr/local/etc/php/conf.d/phar.ini
RUN echo "allow_url_fopen = On" >> /usr/local/etc/php/conf.d/phar.ini
```

### Shared Hosting (.htaccess)
```apache
php_value phar.readonly Off
php_value allow_url_fopen On
```

### Shared Hosting (.user.ini)
```ini
phar.readonly = Off
allow_url_fopen = On
```

## PHAR-Related Functions to Preserve

**Functions that must NOT be in `disable_functions`:**
- `phar_open`
- `phar_file_exists`
- `phar_mount`
- `phar_url_stat`
- `phar_dir_opendir`
- `phar_dir_readdir`
- `phar_dir_closedir`
- `phar_dir_rewinddir`

**Classes that must NOT be in `disable_classes`:**
- `Phar`
- `PharData`
- `PharFileInfo`
- `PharException`

## Quick Test

Test if your environment supports PHAR:

```bash
# Create a test PHAR
echo '<?php echo "PHAR works!";' > test.php
php -r "Phar::mapPhar('test.phar'); include 'phar://test.phar/test.php';"
```

Expected output: `PHAR works!`

---

**Note:** For detailed information, see [PHP Settings for PHAR Execution](PHP_SETTINGS_PHAR.md) 
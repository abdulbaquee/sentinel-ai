# Incremental Analysis & Caching

Sentinel AI now supports incremental analysis with intelligent caching to significantly speed up repeated analysis runs. The caching system detects file changes and only re-analyzes modified files, while using cached results for unchanged files.

## Features

### File-Based Caching
- **File Hash Detection**: Uses SHA256 hashes to detect when files have changed
- **Symfony Finder Integration**: Efficiently scans PHP files using Symfony's Finder component
- **Cache Directory**: Stores cache in `./.sentinel/cache/` directory
- **Automatic Invalidation**: Cache is invalidated when files change or rules are modified

### Cache Management
- **Tool-Specific Caching**: Each analysis tool (PHPCS, Psalm, PhpMetrics, PHPCpd) has separate cache
- **Path-Based Caching**: Cache is organized by analysis path
- **Metadata Tracking**: Tracks cache creation time and file relationships
- **Statistics**: Provides cache size and file count information

### Rule Change Detection
- **Configuration Monitoring**: Detects changes in configuration files:
  - `phpcs.xml` / `phpcs.xml.dist`
  - `psalm.xml` / `psalm.xml.dist`
  - `phpunit.xml` / `phpunit.xml.dist`
- **Automatic Invalidation**: Cache is invalidated when any configuration file changes

## Usage

### Basic Analysis with Caching
```bash
# Run analysis with caching enabled (default)
./bin/sentinel analyze src/

# Disable caching for this run
./bin/sentinel analyze src/ --no-cache

# Only use cached results, skip analysis if cache is invalid
./bin/sentinel analyze src/ --cache-only
```

### Cache Management Commands
```bash
# Show cache statistics
./bin/sentinel cache --stats

# Show cache status for a specific path
./bin/sentinel cache --status --path src

# Clear all cache
./bin/sentinel cache --clear

# Clear cache for specific tool
./bin/sentinel cache --clear-tool phpcs
```

## Cache Structure

The cache is stored in `./.sentinel/cache/` with the following structure:

```
.sentinel/cache/
├── metadata.json          # Cache metadata and relationships
├── file_hashes.json       # File hash tracking
├── rules_hash.json        # Configuration file hashes
├── phpcs_<hash>.json      # PHPCS analysis results
├── psalm_<hash>.json      # Psalm analysis results
├── phpmetrics_<hash>.json # PhpMetrics analysis results
└── phpcpd_<hash>.json     # PHPCpd analysis results
```

### Cache File Format
Each cache file contains:
```json
{
    "tool": "phpcs",
    "path": "src",
    "results": {
        "errors": 5,
        "warnings": 10,
        "issues": [...]
    },
    "timestamp": 1640995200,
    "file_hashes": {
        "src/Command/AnalyzeCommand.php": "abc123...",
        "src/Utils/FileCacheManager.php": "def456..."
    },
    "rules_hash": "ghi789..."
}
```

## Performance Benefits

### First Run
- No cache exists, full analysis performed
- Results are cached for future runs

### Subsequent Runs
- **No Changes**: Uses cached results, analysis completes in seconds
- **Partial Changes**: Only changed files are re-analyzed
- **Configuration Changes**: Full re-analysis with new rules

### Typical Performance Improvements
- **No Changes**: 90-95% faster than full analysis
- **Minor Changes**: 50-80% faster depending on change scope
- **Configuration Changes**: Full analysis with automatic cache invalidation

## Configuration

### Cache Directory
The cache directory can be customized by modifying the `CACHE_DIR` constant in `FileCacheManager`:

```php
private const string CACHE_DIR = '.sentinel/cache';
```

### Excluded Directories
The following directories are automatically excluded from file scanning:
- `vendor/`
- `node_modules/`
- `.git/`
- `.sentinel/`

### File Types
Only PHP files (`.php`) are tracked for changes by default.

## Troubleshooting

### Cache Issues
If you experience cache-related issues:

1. **Clear all cache**:
   ```bash
   ./bin/sentinel cache --clear
   ```

2. **Check cache status**:
   ```bash
   ./bin/sentinel cache --status --path src
   ```

3. **Verify cache directory permissions**:
   ```bash
   ls -la .sentinel/cache/
   ```

### Performance Issues
If analysis is slower than expected:

1. **Check cache statistics**:
   ```bash
   ./bin/sentinel cache --stats
   ```

2. **Verify file change detection**:
   ```bash
   ./bin/sentinel cache --status --path src
   ```

3. **Clear and rebuild cache**:
   ```bash
   ./bin/sentinel cache --clear
   ./bin/sentinel analyze src/
   ```

## Integration with Existing Workflows

The caching system is designed to be transparent and doesn't require changes to existing workflows:

- **CI/CD**: Cache is automatically used in CI environments
- **IDE Integration**: Works seamlessly with IDE plugins
- **Scripts**: No changes needed to existing analysis scripts

## Best Practices

1. **Regular Cache Maintenance**: Periodically clear cache to prevent accumulation
2. **Monitor Cache Size**: Use `--stats` to monitor cache growth
3. **Version Control**: Cache directory is automatically excluded from version control
4. **Team Environments**: Each developer maintains their own cache

## Technical Details

### Hash Algorithm
- **File Content**: SHA256 for file content hashing
- **Configuration**: SHA256 for combined configuration files
- **Cache Keys**: MD5-based keys for efficient storage

### File Change Detection
- **Real-time**: Changes are detected on each analysis run
- **Efficient**: Only scans PHP files in specified directories
- **Accurate**: Uses file content hashing, not modification times

### Cache Invalidation Strategy
- **File Changes**: Any PHP file modification invalidates related cache
- **Configuration Changes**: Any configuration file change invalidates all cache
- **Manual Clear**: Cache can be manually cleared via commands

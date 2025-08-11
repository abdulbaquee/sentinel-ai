# Dependency Analysis Guide

## Overview

Sentinel AI's dependency analysis feature provides comprehensive scanning of your project's dependencies to identify security vulnerabilities, outdated packages, license compatibility issues, and dependency conflicts.

## Features

### 🔒 Security Vulnerability Detection
- Integrates with Composer's security audit system
- Checks against known CVE databases
- Identifies packages with security advisories
- Shows severity levels (Critical, High, Medium, Low)

### 📦 Outdated Package Detection
- Identifies packages with newer versions available
- Categorizes updates by type (Major, Minor, Patch)
- Compares current versions with latest releases
- Provides upgrade recommendations

### ⚖️ License Compatibility Analysis
- Scans package licenses for compatibility issues
- Identifies potentially problematic licenses (GPL, AGPL)
- Provides recommendations for commercial use
- Helps ensure license compliance

### ⚠️ Dependency Conflict Detection
- Checks for platform requirement conflicts
- Identifies version incompatibilities
- Validates composer configuration

### 📊 Project Statistics
- Total package count
- Direct vs. transitive dependencies
- Development dependency breakdown
- Vulnerability and outdated package metrics

## Usage

### Basic Analysis
```bash
# Analyze current project
php bin/sentinel dependencies .

# Analyze specific directory
php bin/sentinel dependencies /path/to/project
```

### Filtering Options
```bash
# Show only security issues
php bin/sentinel dependencies . --only-security

# Show only outdated packages
php bin/sentinel dependencies . --only-outdated

# Include development dependencies
php bin/sentinel dependencies . --include-dev
```

### Output Formats
```bash
# Table format (default)
php bin/sentinel dependencies . --format=table

# JSON format for automation
php bin/sentinel dependencies . --format=json
```

### Report Generation
```bash
# Generate HTML report
php bin/sentinel dependencies . --report=dependency-report.html

# With specific path
php bin/sentinel dependencies . --report=/path/to/reports/dependencies.html
```

## Composer Scripts Integration

Sentinel AI adds helpful Composer scripts for dependency management:

```bash
# Security audit
composer security-check

# Check for outdated packages
composer outdated-check

# Combined dependency analysis
composer dependency-analysis
```

## Security Best Practices

### 1. Regular Dependency Audits
- Run dependency analysis regularly (weekly/monthly)
- Integrate into CI/CD pipelines
- Monitor security advisories

### 2. Update Strategy
- **Critical/High Security Issues**: Update immediately
- **Major Version Updates**: Plan and test thoroughly
- **Minor/Patch Updates**: Apply regularly with testing

### 3. License Compliance
- Review license compatibility before adding dependencies
- Document license requirements for legal teams
- Consider alternatives for incompatible licenses

### 4. Dependency Hygiene
- Remove unused dependencies
- Keep composer.lock in version control
- Use `roave/security-advisories` to prevent vulnerable packages

## CI/CD Integration

### GitHub Actions Example
```yaml
name: Dependency Analysis
on: [push, pull_request]

jobs:
  dependencies:
    runs-on: ubuntu-latest
    steps:
      - uses: actions/checkout@v3
      - name: Setup PHP
        uses: shivammathur/setup-php@v2
        with:
          php-version: '8.2'
      
      - name: Install dependencies
        run: composer install
      
      - name: Run dependency analysis
        run: php bin/sentinel dependencies . --format=json > dependency-report.json
      
      - name: Upload report
        uses: actions/upload-artifact@v3
        with:
          name: dependency-report
          path: dependency-report.json
```

### GitLab CI Example
```yaml
dependency_analysis:
  script:
    - composer install
    - php bin/sentinel dependencies . --report=dependency-report.html
  artifacts:
    reports:
      junit: dependency-report.html
    expire_in: 1 week
```

## Configuration

### Project-Level Configuration
Create `.sentinel/dependency-config.json`:

```json
{
  "security": {
    "ignore_advisories": [],
    "severity_threshold": "medium"
  },
  "updates": {
    "ignore_packages": ["legacy/package"],
    "major_update_policy": "manual"
  },
  "licenses": {
    "allowed": ["MIT", "Apache-2.0", "BSD-3-Clause"],
    "forbidden": ["GPL-3.0", "AGPL-3.0"]
  }
}
```

## Automated Monitoring

### Email Notifications
Set up automated email notifications for critical security issues:

```bash
# Create monitoring script
#!/bin/bash
REPORT=$(php bin/sentinel dependencies . --only-security --format=json)
CRITICAL_COUNT=$(echo $REPORT | jq '.security_vulnerabilities | map(select(.severity == "critical")) | length')

if [ "$CRITICAL_COUNT" -gt 0 ]; then
    echo "CRITICAL SECURITY VULNERABILITIES FOUND: $CRITICAL_COUNT" | mail -s "Security Alert" admin@company.com
fi
```

### Slack Integration
```bash
# Slack webhook notification
curl -X POST -H 'Content-type: application/json' \
  --data '{"text":"Dependency analysis found '$CRITICAL_COUNT' critical vulnerabilities"}' \
  $SLACK_WEBHOOK_URL
```

## Troubleshooting

### Common Issues

1. **Composer not found**
   - Ensure Composer is installed and accessible
   - Check PATH environment variable

2. **composer.lock missing**
   - Run `composer install` to generate lock file
   - Ensure lock file is committed to version control

3. **Permission denied for report generation**
   - Check write permissions for report directory
   - Ensure directory exists or can be created

4. **Timeout issues**
   - Increase timeout with `--timeout=600`
   - Check network connectivity for package lookups

### Debug Mode
```bash
# Enable verbose output
php bin/sentinel dependencies . -vvv

# Check individual components
composer audit
composer outdated --direct
```

## Integration with Other Tools

### Psalm Integration
Dependency analysis complements Psalm's static analysis:
```bash
# Run both analyses
php bin/sentinel analyze . && php bin/sentinel dependencies .
```

### PHPCS Integration
Combine code style and dependency analysis:
```bash
# Full project health check
composer cs-check && composer dependency-analysis
```

## Metrics and KPIs

Track these metrics over time:
- Number of dependencies
- Security vulnerability count by severity
- Percentage of outdated packages
- License compliance score
- Time to resolve critical vulnerabilities

## Best Practices Summary

1. **Automate**: Integrate into CI/CD pipelines
2. **Monitor**: Set up alerts for critical issues
3. **Document**: Track decisions and exceptions
4. **Update**: Maintain a regular update schedule
5. **Review**: Periodic dependency audits
6. **Educate**: Train team on dependency security

## Resources

- [Composer Security Audit](https://getcomposer.org/doc/03-cli.md#audit)
- [CVE Database](https://cve.mitre.org/)
- [PHP Security Advisories](https://github.com/FriendsOfPHP/security-advisories)
- [Software License Compatibility](https://choosealicense.com/licenses/)

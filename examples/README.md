# Sentinel AI Examples

This directory contains example files that demonstrate various code quality issues, security vulnerabilities, and architectural problems that Sentinel AI can detect and analyze.

## Files

### `BadCodeExample.php`

A comprehensive example file that intentionally contains numerous issues for testing and demonstration purposes:

**⚠️ WARNING: This file contains security vulnerabilities and should NEVER be used in production!**

#### Security Vulnerabilities Demonstrated:
- SQL Injection
- Cross-Site Scripting (XSS)
- Remote Code Execution (eval)
- Path Traversal
- Hardcoded credentials
- Unsafe file operations
- LDAP Injection
- Weak password hashing
- Information disclosure
- Unsafe deserialization

#### Code Quality Issues Demonstrated:
- God class anti-pattern
- Too many method parameters
- Violation of Single Responsibility Principle
- Deep nesting / high cyclomatic complexity
- Code duplication
- Poor formatting (PSR-12 violations)
- Missing type hints
- Global variables
- Multiple classes per file
- Missing namespaces

#### Architectural Issues Demonstrated:
- Tight coupling
- Dependency injection violations
- Missing abstractions
- Violation of SOLID principles

## Usage

To test Sentinel AI against these examples:

```bash
# Run full analysis
./bin/sentinel analyze examples --security --architecture --custom-rules

# Run specific analysis types
./bin/sentinel analyze examples --security
./bin/sentinel analyze examples --architecture

# Test autofix capabilities (dry run)
./bin/sentinel autofix examples --dry-run
```

## Expected Results

When running Sentinel AI on `BadCodeExample.php`, you should see:

- **Security Issues**: Multiple critical and high-severity security vulnerabilities
- **Code Quality Issues**: PSR-12 violations, complexity issues, type safety problems
- **Architecture Issues**: God class detection, dependency injection violations
- **Duplication**: Multiple instances of duplicated code blocks

This helps demonstrate Sentinel AI's comprehensive analysis capabilities and validates that all detection systems are working correctly.

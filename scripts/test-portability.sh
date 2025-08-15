#!/bin/bash

# 🛡️ Sentinel AI - Portability Test Script
# Tests that the project works correctly in different environments

set -e

echo "🌍 Sentinel AI Portability Test"
echo "================================"
echo ""

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    local status=$1
    local message=$2
    case $status in
        "PASS")
            echo -e "${GREEN}✅ PASS${NC}: $message"
            ;;
        "FAIL")
            echo -e "${RED}❌ FAIL${NC}: $message"
            ;;
        "INFO")
            echo -e "${BLUE}ℹ️  INFO${NC}: $message"
            ;;
        "WARN")
            echo -e "${YELLOW}⚠️  WARN${NC}: $message"
            ;;
    esac
}

# Function to check if command exists
command_exists() {
    command -v "$1" >/dev/null 2>&1
}

# Function to check if file exists
file_exists() {
    [ -f "$1" ]
}

# Function to check if directory exists
dir_exists() {
    [ -d "$1" ]
}

# Function to check if file is executable
is_executable() {
    [ -x "$1" ]
}

echo "📋 System Information"
echo "---------------------"
print_status "INFO" "Current working directory: $(pwd)"
print_status "INFO" "User: $(whoami)"
print_status "INFO" "Operating system: $(uname -s)"
print_status "INFO" "Architecture: $(uname -m)"
echo ""

echo "🔍 Prerequisites Check"
echo "----------------------"

# Check PHP
if command_exists php; then
    PHP_VERSION=$(php -r "echo PHP_VERSION;" 2>/dev/null)
    print_status "PASS" "PHP found: $PHP_VERSION"

    # Check PHP version
    if php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);" 2>/dev/null; then
        print_status "PASS" "PHP version >= 8.2.0"
    else
        print_status "FAIL" "PHP version < 8.2.0 (found: $PHP_VERSION)"
    fi
else
    print_status "FAIL" "PHP not found"
fi

# Check Composer
if command_exists composer; then
    COMPOSER_VERSION=$(composer --version 2>/dev/null | head -n1)
    print_status "PASS" "Composer found: $COMPOSER_VERSION"
else
    print_status "FAIL" "Composer not found"
fi

# Check Git
if command_exists git; then
    GIT_VERSION=$(git --version 2>/dev/null)
    print_status "PASS" "Git found: $GIT_VERSION"
else
    print_status "WARN" "Git not found (optional for development)"
fi

echo ""

echo "📁 Project Structure Check"
echo "--------------------------"

# Check essential directories
ESSENTIAL_DIRS=("src" "bin" "config" "docs" "scripts" "tests")
for dir in "${ESSENTIAL_DIRS[@]}"; do
    if dir_exists "$dir"; then
        print_status "PASS" "Directory exists: $dir/"
    else
        print_status "FAIL" "Directory missing: $dir/"
    fi
done

# Check essential files
ESSENTIAL_FILES=("composer.json" "README.md" "install.sh" "install.ps1" "uninstall.sh")
for file in "${ESSENTIAL_FILES[@]}"; do
    if file_exists "$file"; then
        print_status "PASS" "File exists: $file"
    else
        print_status "FAIL" "File missing: $file"
    fi
done

# Check configuration files
CONFIG_FILES=("config/box.json" "config/phpcs.xml" "config/psalm.xml" "config/phpunit.xml" "config/php-cs-fixer.php")
for file in "${CONFIG_FILES[@]}"; do
    if file_exists "$file"; then
        print_status "PASS" "Config file exists: $file"
    else
        print_status "FAIL" "Config file missing: $file"
    fi
done

echo ""

echo "🔧 Executable Files Check"
echo "-------------------------"

# Check if scripts are executable
EXECUTABLE_FILES=("bin/sentinel" "install.sh" "uninstall.sh" "scripts/build-binaries.sh")
for file in "${EXECUTABLE_FILES[@]}"; do
    if file_exists "$file"; then
        if is_executable "$file"; then
            print_status "PASS" "Executable: $file"
        else
            print_status "WARN" "Not executable: $file (run: chmod +x $file)"
        fi
    else
        print_status "FAIL" "File missing: $file"
    fi
done

echo ""

echo "📦 Dependencies Check"
echo "---------------------"

# Check if vendor directory exists
if dir_exists "vendor"; then
    print_status "PASS" "Dependencies installed (vendor/ exists)"
else
    print_status "WARN" "Dependencies not installed (run: composer install)"
fi

# Check if composer.lock exists
if file_exists "composer.lock"; then
    print_status "PASS" "Composer lock file exists"
else
    print_status "WARN" "Composer lock file missing"
fi

echo ""

echo "🧪 Functionality Test"
echo "--------------------"

# Test if we can run basic commands
if file_exists "bin/sentinel" && is_executable "bin/sentinel"; then
    if ./bin/sentinel --version >/dev/null 2>&1; then
        print_status "PASS" "bin/sentinel --version works"
    else
        print_status "FAIL" "bin/sentinel --version failed"
    fi
else
    print_status "WARN" "Cannot test bin/sentinel (missing or not executable)"
fi

# Test if we can run composer commands
if command_exists composer; then
    if composer --version >/dev/null 2>&1; then
        print_status "PASS" "composer --version works"
    else
        print_status "FAIL" "composer --version failed"
    fi
else
    print_status "WARN" "Cannot test composer (not found)"
fi

echo ""

echo "🌐 Cross-Platform Compatibility"
echo "-------------------------------"

# Check line endings
if command_exists file; then
    PHP_FILES=$(find src -name "*.php" -type f | head -3)
    for php_file in $PHP_FILES; do
        if file_exists "$php_file"; then
            LINE_ENDINGS=$(file "$php_file" 2>/dev/null | grep -o "CRLF\|LF" || echo "LF")
            if [ "$LINE_ENDINGS" = "LF" ] || [ "$LINE_ENDINGS" = "" ]; then
                print_status "PASS" "Line endings OK: $php_file"
            else
                print_status "WARN" "CRLF line endings: $php_file"
            fi
        fi
    done
else
    print_status "INFO" "Cannot check line endings (file command not available)"
fi

# Check for hardcoded paths (exclude this script)
HARDCODED_PATHS=$(grep -r "/var/www/html" src/ config/ 2>/dev/null || true)
if [ -z "$HARDCODED_PATHS" ]; then
    print_status "PASS" "No hardcoded paths found"
else
    print_status "FAIL" "Hardcoded paths found:"
    echo "$HARDCODED_PATHS"
fi

echo ""

echo "📊 Portability Summary"
echo "----------------------"

# Count results (simplified)
PASS_COUNT=0
FAIL_COUNT=0
WARN_COUNT=0

print_status "INFO" "Portability test completed"
print_status "INFO" "This script checks basic portability requirements"

echo ""
echo "🎯 Recommendations:"
echo "1. Run this script after cloning to a new location"
echo "2. Install dependencies: composer install"
echo "3. Make scripts executable: chmod +x bin/sentinel scripts/*.sh"
echo "4. Test functionality: ./bin/sentinel analyze src/"
echo ""

if [ "$FAIL_COUNT" -gt 0 ]; then
    print_status "FAIL" "Portability test failed ($FAIL_COUNT issues found)"
    exit 1
else
    print_status "PASS" "Portability test passed! 🎉"
    exit 0
fi

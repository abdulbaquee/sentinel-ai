#!/bin/bash

# Sentinel AI Environment-based PHAR Build Script
# This script builds the PHAR file with configurable options via environment variables

set -e

# Default configuration
SUPPRESS_WARNINGS=${SUPPRESS_WARNINGS:-true}
VERBOSE=${VERBOSE:-false}
SKIP_TESTS=${SKIP_TESTS:-false}
CLEAN_BUILD=${CLEAN_BUILD:-true}

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Function to print colored output
print_status() {
    echo -e "${BLUE}[INFO]${NC} $1"
}

print_success() {
    echo -e "${GREEN}[SUCCESS]${NC} $1"
}

print_warning() {
    echo -e "${YELLOW}[WARNING]${NC} $1"
}

print_error() {
    echo -e "${RED}[ERROR]${NC} $1"
}

print_config() {
    echo -e "${BLUE}[CONFIG]${NC} $1"
}

# Function to show configuration
show_config() {
    print_status "Build Configuration:"
    print_config "SUPPRESS_WARNINGS: $SUPPRESS_WARNINGS"
    print_config "VERBOSE: $VERBOSE"
    print_config "SKIP_TESTS: $SKIP_TESTS"
    print_config "CLEAN_BUILD: $CLEAN_BUILD"
    echo
}

# Function to check if command exists
command_exists() {
    command -v "$1" >/dev/null 2>&1
}

# Function to check requirements
check_requirements() {
    print_status "Checking build requirements..."
    
    # Check PHP
    if ! command_exists php; then
        print_error "PHP is not installed or not in PATH"
        exit 1
    fi
    
    # Check Composer
    if ! command_exists composer; then
        print_error "Composer is not installed or not in PATH"
        exit 1
    fi
    
    # Check PHP version
    PHP_VERSION=$(php -r "echo PHP_VERSION;")
    print_status "PHP version: $PHP_VERSION"
    
    if ! php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);"; then
        print_error "PHP 8.2 or higher is required. Current version: $PHP_VERSION"
        exit 1
    fi
    
    print_success "Build requirements met"
}

# Function to install dependencies
install_dependencies() {
    print_status "Installing dependencies..."
    
    if [ ! -d "vendor" ]; then
        composer install --optimize-autoloader
    else
        composer install --optimize-autoloader --no-interaction
    fi
    
    print_success "Dependencies installed"
}

# Function to clean previous build
clean_build() {
    if [ "$CLEAN_BUILD" = "true" ]; then
        print_status "Cleaning previous build..."
        
        if [ -f "sentinel.phar" ]; then
            rm -f sentinel.phar
            print_success "Removed previous PHAR file"
        fi
    fi
}

# Function to build PHAR
build_phar() {
    print_status "Building PHAR file..."
    
    # Build command with optional warning suppression
    if [ "$SUPPRESS_WARNINGS" = "true" ]; then
        print_status "Suppressing deprecation warnings..."
        BUILD_CMD="php -d error_reporting=\"E_ALL & ~E_DEPRECATED\" -d phar.readonly=0 vendor/bin/box compile"
    else
        BUILD_CMD="php -d phar.readonly=0 vendor/bin/box compile"
    fi
    
    # Add verbose output if requested
    if [ "$VERBOSE" = "true" ]; then
        BUILD_CMD="$BUILD_CMD --verbose"
    fi
    
    # Execute build
    if [ "$VERBOSE" = "true" ]; then
        eval "$BUILD_CMD"
    else
        eval "$BUILD_CMD" 2>/dev/null || {
            print_error "PHAR build failed"
            exit 1
        }
    fi
    
    if [ ! -f "sentinel.phar" ]; then
        print_error "PHAR build failed - file not created"
        exit 1
    fi
    
    # Get file size
    PHAR_SIZE=$(ls -lh sentinel.phar | awk '{print $5}')
    print_success "PHAR file built successfully (Size: $PHAR_SIZE)"
}

# Function to test PHAR
test_phar() {
    if [ "$SKIP_TESTS" = "true" ]; then
        print_warning "Skipping PHAR tests"
        return
    fi
    
    print_status "Testing PHAR file..."
    
    if ! php sentinel.phar --version >/dev/null 2>&1; then
        print_error "PHAR file test failed"
        exit 1
    fi
    
    VERSION=$(php sentinel.phar --version)
    print_success "PHAR test passed: $VERSION"
}

# Function to set permissions
set_permissions() {
    print_status "Setting executable permissions..."
    chmod +x sentinel.phar
    print_success "Permissions set"
}

# Function to show usage
show_usage() {
    echo "Usage: $0 [OPTIONS]"
    echo
    echo "Environment Variables:"
    echo "  SUPPRESS_WARNINGS=true|false  Suppress deprecation warnings (default: true)"
    echo "  VERBOSE=true|false            Enable verbose output (default: false)"
    echo "  SKIP_TESTS=true|false        Skip PHAR testing (default: false)"
    echo "  CLEAN_BUILD=true|false       Clean previous build (default: true)"
    echo
    echo "Examples:"
    echo "  $0                                    # Build with default settings"
    echo "  VERBOSE=true $0                       # Build with verbose output"
    echo "  SUPPRESS_WARNINGS=false $0            # Build showing all warnings"
    echo "  SKIP_TESTS=true $0                    # Build without testing"
    echo
}

# Main execution
main() {
    # Show usage if help requested
    if [ "$1" = "-h" ] || [ "$1" = "--help" ]; then
        show_usage
        exit 0
    fi
    
    print_status "Starting environment-based PHAR build process..."
    show_config
    
    check_requirements
    install_dependencies
    clean_build
    build_phar
    test_phar
    set_permissions
    
    print_success "PHAR build completed successfully!"
    print_status "You can now use: ./sentinel.phar [command]"
}

# Run main function
main "$@"

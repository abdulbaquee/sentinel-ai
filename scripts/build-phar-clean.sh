#!/bin/bash

# Sentinel AI Clean PHAR Build Script
# This script builds the PHAR file while suppressing deprecation warnings

set -e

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

# Function to build PHAR with suppressed warnings
build_phar_clean() {
    print_status "Building PHAR file (suppressing deprecation warnings)..."
    
    if [ -f "sentinel.phar" ]; then
        print_warning "PHAR file already exists, removing..."
        rm -f sentinel.phar
    fi
    
    # Build PHAR with deprecation warnings suppressed
    php -d error_reporting="E_ALL & ~E_DEPRECATED" \
        -d phar.readonly=0 \
        vendor/bin/box compile 2>/dev/null || {
        print_error "PHAR build failed"
        exit 1
    }
    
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

# Main execution
main() {
    print_status "Starting clean PHAR build process..."
    
    check_requirements
    install_dependencies
    build_phar_clean
    test_phar
    set_permissions
    
    print_success "PHAR build completed successfully!"
    print_status "You can now use: ./sentinel.phar [command]"
}

# Run main function
main "$@"

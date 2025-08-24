#!/bin/bash

# Sentinel AI Native Binary Build Script
# This script creates native-like wrappers around the PHAR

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

# Function to build PHAR
build_phar() {
    print_status "Building PHAR file..."
    
    if [ -f "sentinel.phar" ]; then
        print_warning "PHAR file already exists, removing..."
        rm -f sentinel.phar
    fi
    
    # Suppress deprecation warnings during build
    php -d error_reporting="E_ALL & ~E_DEPRECATED" -d phar.readonly=0 vendor/bin/box compile
    
    if [ ! -f "sentinel.phar" ]; then
        print_error "PHAR build failed"
        exit 1
    fi
    
    print_success "PHAR file built successfully"
}

# Function to create native-like wrapper
create_native_wrapper() {
    print_status "Creating native-like wrapper..."
    
    # Create dist directory if it doesn't exist
    mkdir -p dist
    
    # Create a wrapper script that makes the PHAR feel native
    cat > dist/sentinel << 'EOF'
#!/bin/bash
# Sentinel AI Native-like Wrapper
# This script provides a native binary experience for the PHAR

SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PHAR_FILE="$SCRIPT_DIR/sentinel.phar"

# Check if PHAR exists
if [ ! -f "$PHAR_FILE" ]; then
    echo "Error: Sentinel AI PHAR not found at $PHAR_FILE"
    exit 1
fi

# Check if PHP is available
if ! command -v php >/dev/null 2>&1; then
    echo "Error: PHP is required to run Sentinel AI"
    echo "Please install PHP 8.2 or higher"
    exit 1
fi

        # Check PHP version
        PHP_VERSION=$(php -r "echo PHP_VERSION;" 2>/dev/null)
        if [ $? -ne 0 ] || ! php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);" 2>/dev/null; then
            echo "Error: PHP 8.2 or higher is required. Current version: $PHP_VERSION"
            exit 1
        fi

# Run the PHAR with all arguments
exec php "$PHAR_FILE" "$@"
EOF
    
    # Copy the PHAR file to dist
    cp sentinel.phar dist/
    
    # Make the wrapper executable
    chmod +x dist/sentinel
    
    print_success "Native-like wrapper created"
}

# Function to test binaries
test_binaries() {
    print_status "Testing built binaries..."
    
    if [ -f "dist/sentinel" ] && [ -x "dist/sentinel" ]; then
        print_status "Testing dist/sentinel..."
        if ./dist/sentinel --version >/dev/null 2>&1; then
            print_success "dist/sentinel works correctly"
        else
            print_error "dist/sentinel failed to run"
            exit 1
        fi
    else
        print_error "Native binary not found or not executable"
        exit 1
    fi
    
    print_success "All binaries tested successfully"
}

# Function to show usage
show_usage() {
    echo "Sentinel AI Native Binary Build Script"
    echo ""
    echo "Usage: $0 [OPTIONS]"
    echo ""
    echo "Options:"
    echo "  --help, -h    Show this help message"
    echo "  --phar-only   Build only the PHAR file"
    echo "  --test-only   Test existing binaries"
    echo "  --clean       Clean build artifacts before building"
    echo ""
    echo "This script creates native-like wrappers around the PHAR."
    echo "For production builds, use the GitHub Actions workflow."
}

# Function to clean build artifacts
clean_build() {
    print_status "Cleaning build artifacts..."
    
    if [ -f "sentinel.phar" ]; then
        rm -f sentinel.phar
        print_status "Removed sentinel.phar"
    fi
    
    if [ -d "dist" ]; then
        rm -rf dist
        print_status "Removed dist/ directory"
    fi
    
    print_success "Build artifacts cleaned"
}

# Main build process
main() {
    echo "🚀 Sentinel AI Native Binary Build Script"
    echo "=========================================="
    echo ""
    
    # Parse command line arguments
    PHAR_ONLY=false
    TEST_ONLY=false
    CLEAN_BUILD=false
    
    while [[ $# -gt 0 ]]; do
        case $1 in
            --help|-h)
                show_usage
                exit 0
                ;;
            --phar-only)
                PHAR_ONLY=true
                shift
                ;;
            --test-only)
                TEST_ONLY=true
                shift
                ;;
            --clean)
                CLEAN_BUILD=true
                shift
                ;;
            *)
                print_error "Unknown option: $1"
                show_usage
                exit 1
                ;;
        esac
    done
    
    # Check requirements
    check_requirements
    
    # Clean if requested
    if [ "$CLEAN_BUILD" = true ]; then
        clean_build
    fi
    
    # Test only mode
    if [ "$TEST_ONLY" = true ]; then
        test_binaries
        exit 0
    fi
    
    # Install dependencies
    install_dependencies
    
    # Build PHAR
    build_phar
    
    # Build natives (unless phar-only mode)
    if [ "$PHAR_ONLY" = false ]; then
        create_native_wrapper
        test_binaries
    fi
    
    print_success "Build completed successfully!"
    
    if [ "$PHAR_ONLY" = false ]; then
        echo ""
        print_status "Next steps:"
        echo "  1. Test the binary: $0 --test-only"
        echo "  2. The native-like binary is available at: dist/sentinel"
        echo "  3. For production builds, use GitHub Actions workflow"
        echo ""
        print_status "Note: This creates a native-like wrapper that still requires PHP."
        echo "For true native binaries, use the GitHub Actions workflow."
    fi
}

# Run main function
main "$@"

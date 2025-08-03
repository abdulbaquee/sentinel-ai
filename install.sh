#!/bin/bash

# Sentinel AI Global Installation Script
# This script installs Sentinel AI globally on Unix-like systems (Linux, macOS)

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
SENTINEL_VERSION="1.0.0"
INSTALL_DIR="/usr/local/bin"
SENTINEL_BINARY="sentinel"
GITHUB_REPO="abdulbaquee/sentinel-ai"
PHAR_FILENAME="sentinel.phar"
RELEASE_URL="https://github.com/${GITHUB_REPO}/releases/latest/download/${PHAR_FILENAME}"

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

# Function to check PHP requirements
check_php_requirements() {
    print_status "Checking PHP requirements..."
    
    if ! command_exists php; then
        print_error "PHP is not installed or not in PATH"
        echo "Please install PHP 8.2 or higher and try again."
        exit 1
    fi
    
    PHP_VERSION=$(php -r "echo PHP_VERSION;")
    print_status "PHP version: $PHP_VERSION"
    
    # Check PHP version (8.2+)
    if php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);"; then
        print_error "PHP 8.2 or higher is required. Current version: $PHP_VERSION"
        exit 1
    fi
    
    # Check PHAR extension
    if ! php -r "exit(extension_loaded('phar') ? 0 : 1);"; then
        print_error "PHP PHAR extension is not enabled"
        echo "Please enable the PHAR extension in your php.ini file."
        exit 1
    fi
    
    print_success "PHP requirements met"
}

# Function to check if Sentinel AI is already installed
check_existing_installation() {
    if command_exists $SENTINEL_BINARY; then
        print_warning "Sentinel AI is already installed"
        CURRENT_VERSION=$($SENTINEL_BINARY --version 2>/dev/null || echo "unknown")
        print_status "Current version: $CURRENT_VERSION"
        
        read -p "Do you want to update to the latest version? (y/N): " -n 1 -r
        echo
        if [[ ! $REPLY =~ ^[Yy]$ ]]; then
            print_status "Installation cancelled"
            exit 0
        fi
    fi
}

# Function to validate release URL
validate_release_url() {
    print_status "Validating release URL..."
    
    # Check if the release URL is accessible
    if command_exists curl; then
        HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$RELEASE_URL")
    elif command_exists wget; then
        HTTP_CODE=$(wget --spider -S "$RELEASE_URL" 2>&1 | grep "HTTP/" | tail -1 | awk '{print $2}')
    else
        print_warning "Cannot validate URL without curl or wget. Proceeding with download..."
        return 0
    fi
    
    if [ "$HTTP_CODE" = "200" ]; then
        print_success "Release URL is accessible"
    else
        print_error "Release URL is not accessible (HTTP $HTTP_CODE)"
        print_error "URL: $RELEASE_URL"
        print_error "Please check if the release exists and try again."
        exit 1
    fi
}

# Function to download Sentinel AI
download_sentinel() {
    print_status "Downloading Sentinel AI..."
    
    # Validate release URL first
    validate_release_url
    
    # Create temporary directory
    TEMP_DIR=$(mktemp -d)
    cd "$TEMP_DIR"
    
    # Download the PHAR file
    if command_exists curl; then
        curl -L -o "$PHAR_FILENAME" "$RELEASE_URL"
    elif command_exists wget; then
        wget -O "$PHAR_FILENAME" "$RELEASE_URL"
    else
        print_error "Neither curl nor wget is available. Please install one of them."
        exit 1
    fi
    
    # Check if download was successful
    if [ ! -f "$PHAR_FILENAME" ]; then
        print_error "Failed to download Sentinel AI"
        print_error "Expected file: $PHAR_FILENAME"
        exit 1
    fi
    
    print_success "Download completed"
}

# Function to install Sentinel AI
install_sentinel() {
    print_status "Installing Sentinel AI..."
    
    # Make the PHAR file executable
    chmod +x "$PHAR_FILENAME"
    
    # Test the PHAR file
    print_status "Testing Sentinel AI..."
    if ! php "$PHAR_FILENAME" --version >/dev/null 2>&1; then
        print_error "Failed to test Sentinel AI. The PHAR file might be corrupted."
        exit 1
    fi
    
    # Create installation directory if it doesn't exist
    if [ ! -d "$INSTALL_DIR" ]; then
        print_status "Creating installation directory: $INSTALL_DIR"
        sudo mkdir -p "$INSTALL_DIR"
    fi
    
    # Move to installation directory
    print_status "Installing to: $INSTALL_DIR"
    sudo mv "$PHAR_FILENAME" "$INSTALL_DIR/$SENTINEL_BINARY"
    
    # Verify installation
    if [ -f "$INSTALL_DIR/$SENTINEL_BINARY" ]; then
        print_success "Sentinel AI installed successfully"
    else
        print_error "Installation failed"
        exit 1
    fi
}

# Function to verify installation
verify_installation() {
    print_status "Verifying installation..."
    
    if command_exists $SENTINEL_BINARY; then
        VERSION=$($SENTINEL_BINARY --version 2>/dev/null || echo "unknown")
        print_success "Sentinel AI is now available as '$SENTINEL_BINARY'"
        print_status "Version: $VERSION"
        
        # Test basic functionality
        print_status "Testing basic functionality..."
        if $SENTINEL_BINARY --help >/dev/null 2>&1; then
            print_success "Installation verified successfully"
        else
            print_warning "Installation completed but verification failed"
        fi
    else
        print_error "Installation verification failed"
        exit 1
    fi
}

# Function to show usage information
show_usage_info() {
    echo
    print_status "Usage examples:"
    echo "  $SENTINEL_BINARY --version"
    echo "  $SENTINEL_BINARY --help"
    echo "  $SENTINEL_BINARY analyze src"
    echo "  $SENTINEL_BINARY analyze . --ignore=vendor"
    echo
    print_status "For more information, visit:"
    echo "  https://github.com/$GITHUB_REPO"
    echo
}

# Function to clean up
cleanup() {
    if [ -n "$TEMP_DIR" ] && [ -d "$TEMP_DIR" ]; then
        rm -rf "$TEMP_DIR"
    fi
}

# Main installation process
main() {
    echo "Sentinel AI Global Installation Script"
    echo "======================================"
    echo
    
    # Set up cleanup on exit
    trap cleanup EXIT
    
    # Check if running as root (not required, but warn if needed)
    if [ "$EUID" -eq 0 ]; then
        print_warning "Running as root. This is not recommended for security reasons."
    fi
    
    # Check requirements
    check_php_requirements
    
    # Check existing installation
    check_existing_installation
    
    # Download and install
    download_sentinel
    install_sentinel
    
    # Verify installation
    verify_installation
    
    # Show usage information
    show_usage_info
    
    print_success "Installation completed successfully!"
}

# Handle command line arguments
case "${1:-}" in
    --help|-h)
        echo "Sentinel AI Global Installation Script"
        echo
        echo "Usage: $0 [OPTIONS]"
        echo
        echo "Options:"
        echo "  --help, -h    Show this help message"
        echo "  --version     Show version information"
        echo
        echo "This script installs Sentinel AI globally on your system."
        exit 0
        ;;
    --version)
        echo "Sentinel AI Installation Script v$SENTINEL_VERSION"
        exit 0
        ;;
    "")
        main
        ;;
    *)
        print_error "Unknown option: $1"
        echo "Use --help for usage information"
        exit 1
        ;;
esac 
#!/bin/bash

# Sentinel AI Native Binary Installer
# This script installs Sentinel AI globally on Unix-like systems (Linux, macOS)

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

# Configuration
GITHUB_REPO="abdulbaquee/sentinel-ai"
INSTALL_DIR="/usr/local/bin"
SENTINEL_BINARY="sentinel"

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

# Function to detect OS and architecture
detect_platform() {
    OS=$(uname -s | tr '[:upper:]' '[:lower:]')
    ARCH=$(uname -m)

    case $ARCH in
        x86_64) ARCH="x86_64" ;;
        aarch64|arm64) ARCH="aarch64" ;;
        *) 
            print_error "Unsupported architecture: $ARCH"
            echo "Supported architectures: x86_64, aarch64/arm64"
            exit 1 
            ;;
    esac

    case $OS in
        linux) OS="linux" ;;
        darwin) OS="macos" ;;
        *) 
            print_error "Unsupported OS: $OS"
            echo "Supported operating systems: Linux, macOS"
            exit 1 
            ;;
    esac

    BINARY="sentinel-${OS}-${ARCH}"
    RELEASE_URL="https://github.com/${GITHUB_REPO}/releases/latest/download/${BINARY}"
    
    print_status "Detected platform: ${OS}-${ARCH}"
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
        print_error "Release URL returned HTTP $HTTP_CODE"
        echo "This might indicate that no release is available yet."
        echo "Please check: https://github.com/$GITHUB_REPO/releases"
        exit 1
    fi
}

# Function to download Sentinel AI
download_sentinel() {
    print_status "Downloading Sentinel AI for ${OS}-${ARCH}..."
    
    # Create temporary directory
    TEMP_DIR=$(mktemp -d)
    cd "$TEMP_DIR"
    
    # Download the binary
    if command_exists curl; then
        if ! curl -L -o "$BINARY" "$RELEASE_URL"; then
            print_error "Failed to download Sentinel AI"
            exit 1
        fi
    elif command_exists wget; then
        if ! wget -O "$BINARY" "$RELEASE_URL"; then
            print_error "Failed to download Sentinel AI"
            exit 1
        fi
    else
        print_error "Neither curl nor wget is available. Please install one of them."
        exit 1
    fi
    
    # Make executable
    chmod +x "$BINARY"
    
    # Test the binary
    print_status "Testing Sentinel AI..."
    if ! ./"$BINARY" --version >/dev/null 2>&1; then
        print_error "Failed to test Sentinel AI. The binary might be corrupted."
        exit 1
    fi
    
    print_success "Download completed successfully"
}

# Function to install Sentinel AI
install_sentinel() {
    # Create installation directory if it doesn't exist
    if [ ! -d "$INSTALL_DIR" ]; then
        print_status "Creating installation directory: $INSTALL_DIR"
        sudo mkdir -p "$INSTALL_DIR"
    fi
    
    # Move to installation directory
    print_status "Installing to: $INSTALL_DIR"
    sudo mv "$BINARY" "$INSTALL_DIR/$SENTINEL_BINARY"
    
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
    echo "🚀 Sentinel AI Native Binary Installer"
    echo "======================================"
    echo
    
    # Set up cleanup on exit
    trap cleanup EXIT
    
    # Check if running as root (not required, but warn if needed)
    if [ "$EUID" -eq 0 ]; then
        print_warning "Running as root. This is not recommended for security reasons."
    fi
    
    # Detect platform
    detect_platform
    
    # Check existing installation
    check_existing_installation
    
    # Validate release URL
    validate_release_url
    
    # Download and install
    download_sentinel
    install_sentinel
    
    # Verify installation
    verify_installation
    
    # Show usage information
    show_usage_info
}

# Run main function
main "$@" 
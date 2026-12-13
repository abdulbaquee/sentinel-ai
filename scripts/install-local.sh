#!/bin/bash

# 🛡️ WebGrapple Sentinel - Local Installation Script
# Installs WebGrapple Sentinel locally for the current user

set -e

echo "🚀 WebGrapple Sentinel Local Installer"
echo "==============================="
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
        "SUCCESS")
            echo -e "${GREEN}✅ SUCCESS${NC}: $message"
            ;;
        "ERROR")
            echo -e "${RED}❌ ERROR${NC}: $message"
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

# Get the directory where this script is located
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
PROJECT_ROOT="$(dirname "$SCRIPT_DIR")"

print_status "INFO" "Script directory: $SCRIPT_DIR"
print_status "INFO" "Project root: $PROJECT_ROOT"

# Check if we're in the right directory
if ! file_exists "$PROJECT_ROOT/composer.json"; then
    print_status "ERROR" "composer.json not found. Please run this script from the WebGrapple Sentinel project directory."
    exit 1
fi

# Check PHP
if ! command_exists php; then
    print_status "ERROR" "PHP is not installed. Please install PHP 8.2 or higher."
    exit 1
fi

PHP_VERSION=$(php -r "echo PHP_VERSION;" 2>/dev/null)
if php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);" 2>/dev/null; then
    print_status "SUCCESS" "PHP version: $PHP_VERSION"
else
    print_status "ERROR" "PHP version < 8.2.0 (found: $PHP_VERSION)"
    exit 1
fi

# Check Composer
if ! command_exists composer; then
    print_status "ERROR" "Composer is not installed. Please install Composer first."
    exit 1
fi

print_status "SUCCESS" "Composer found: $(composer --version | head -n1)"

# Determine installation directory
if [ "$EUID" -eq 0 ]; then
    # Root installation
    INSTALL_DIR="/usr/local/bin"
    print_status "WARN" "Installing system-wide (requires root privileges)"
else
    # User installation
    INSTALL_DIR="$HOME/.local/bin"
    print_status "INFO" "Installing for current user: $INSTALL_DIR"
fi

# Create installation directory if it doesn't exist
if ! dir_exists "$INSTALL_DIR"; then
    print_status "INFO" "Creating installation directory: $INSTALL_DIR"
    mkdir -p "$INSTALL_DIR"
fi

# Build the project if needed
print_status "INFO" "Building WebGrapple Sentinel..."

# Check if dist/sentinel exists
if ! file_exists "$PROJECT_ROOT/dist/sentinel"; then
    print_status "INFO" "Building native-like wrapper..."
    cd "$PROJECT_ROOT"
    ./scripts/build-binaries.sh
fi

# Copy the binary and PHAR to installation directory
print_status "INFO" "Installing WebGrapple Sentinel to: $INSTALL_DIR"
cp "$PROJECT_ROOT/dist/sentinel" "$INSTALL_DIR/sentinel"
cp "$PROJECT_ROOT/sentinel.phar" "$INSTALL_DIR/sentinel.phar"
chmod +x "$INSTALL_DIR/sentinel"

# Add to PATH if not already there
if [[ ":$PATH:" != *":$INSTALL_DIR:"* ]]; then
    print_status "INFO" "Adding $INSTALL_DIR to PATH..."

    if [ "$EUID" -eq 0 ]; then
        # System-wide installation
        echo "export PATH=\"$INSTALL_DIR:\$PATH\"" >> /etc/environment
        print_status "INFO" "Added to system PATH. Please restart your terminal or run: source /etc/environment"
    else
        # User installation
        SHELL_CONFIG=""
        if [ -f "$HOME/.bashrc" ]; then
            SHELL_CONFIG="$HOME/.bashrc"
        elif [ -f "$HOME/.zshrc" ]; then
            SHELL_CONFIG="$HOME/.zshrc"
        elif [ -f "$HOME/.profile" ]; then
            SHELL_CONFIG="$HOME/.profile"
        fi

        if [ -n "$SHELL_CONFIG" ]; then
            echo "export PATH=\"$INSTALL_DIR:\$PATH\"" >> "$SHELL_CONFIG"
            print_status "INFO" "Added to $SHELL_CONFIG. Please restart your terminal or run: source $SHELL_CONFIG"
        else
            print_status "WARN" "Could not find shell configuration file. Please manually add $INSTALL_DIR to your PATH"
        fi
    fi
else
    print_status "SUCCESS" "$INSTALL_DIR is already in PATH"
fi

# Test the installation
print_status "INFO" "Testing installation..."
if command_exists sentinel; then
    SENTINEL_VERSION=$(sentinel --version 2>/dev/null || echo "Unknown")
    print_status "SUCCESS" "WebGrapple Sentinel installed successfully: $SENTINEL_VERSION"
else
    print_status "WARN" "WebGrapple Sentinel installed but not in PATH. Please restart your terminal or add $INSTALL_DIR to PATH"
fi

echo ""
print_status "SUCCESS" "Installation completed!"
echo ""
echo "🎯 Usage Examples:"
echo "  sentinel analyze /path/to/project/"
echo "  sentinel autofix /path/to/project/ --force"
echo "  sentinel --help"
echo ""
echo "📁 Installation location: $INSTALL_DIR/sentinel"
echo "🔧 To uninstall, run: rm $INSTALL_DIR/sentinel $INSTALL_DIR/sentinel.phar"
echo ""

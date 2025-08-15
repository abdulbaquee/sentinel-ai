# Sentinel AI Native Binary Installer for Windows
# This script installs Sentinel AI globally on Windows systems

param(
    [switch]$Help,
    [switch]$Version
)

# Configuration
$GITHUB_REPO = "abdulbaquee/sentinel-ai"
$INSTALL_DIR = "C:\Program Files\Sentinel AI"
$SENTINEL_BINARY = "sentinel.exe"

# Function to print colored output
function Write-Status {
    param([string]$Message)
    Write-Host "[INFO] $Message" -ForegroundColor Blue
}

function Write-Success {
    param([string]$Message)
    Write-Host "[SUCCESS] $Message" -ForegroundColor Green
}

function Write-Warning {
    param([string]$Message)
    Write-Host "[WARNING] $Message" -ForegroundColor Yellow
}

function Write-Error {
    param([string]$Message)
    Write-Host "[ERROR] $Message" -ForegroundColor Red
}

# Function to check if command exists
function Test-Command {
    param([string]$Command)
    try {
        Get-Command $Command -ErrorAction Stop | Out-Null
        return $true
    }
    catch {
        return $false
    }
}

# Function to detect platform
function Get-Platform {
    $arch = $env:PROCESSOR_ARCHITECTURE.ToLower()
    
    switch ($arch) {
        "amd64" { return "x86_64" }
        "arm64" { return "aarch64" }
        default {
            Write-Error "Unsupported architecture: $arch"
            Write-Host "Supported architectures: AMD64, ARM64"
            exit 1
        }
    }
}

# Function to check if Sentinel AI is already installed
function Test-ExistingInstallation {
    if (Test-Command $SENTINEL_BINARY) {
        Write-Warning "Sentinel AI is already installed"
        try {
            $currentVersion = & $SENTINEL_BINARY --version 2>$null
            Write-Status "Current version: $currentVersion"
        }
        catch {
            Write-Status "Current version: unknown"
        }
        
        $response = Read-Host "Do you want to update to the latest version? (y/N)"
        if ($response -notmatch "^[Yy]$") {
            Write-Status "Installation cancelled"
            exit 0
        }
    }
}

# Function to validate release URL
function Test-ReleaseUrl {
    param([string]$Url)
    
    Write-Status "Validating release URL..."
    
    try {
        $response = Invoke-WebRequest -Uri $Url -Method Head -UseBasicParsing
        if ($response.StatusCode -eq 200) {
            Write-Success "Release URL is accessible"
        }
        else {
            Write-Error "Release URL returned HTTP $($response.StatusCode)"
            Write-Host "This might indicate that no release is available yet."
            Write-Host "Please check: https://github.com/$GITHUB_REPO/releases"
            exit 1
        }
    }
    catch {
        Write-Warning "Cannot validate URL. Proceeding with download..."
    }
}

# Function to download Sentinel AI
function Download-Sentinel {
    param([string]$Url, [string]$OutputPath)
    
    Write-Status "Downloading Sentinel AI for Windows..."
    
    try {
        # Create temporary directory
        $tempDir = New-TemporaryFile | ForEach-Object { Remove-Item $_; New-Item -ItemType Directory -Path $_ }
        Set-Location $tempDir.FullName
        
        # Download the binary
        Invoke-WebRequest -Uri $Url -OutFile $SENTINEL_BINARY -UseBasicParsing
        
        # Test the binary
        Write-Status "Testing Sentinel AI..."
        $testResult = & ".\$SENTINEL_BINARY" --version 2>$null
        if ($LASTEXITCODE -ne 0) {
            Write-Error "Failed to test Sentinel AI. The binary might be corrupted."
            exit 1
        }
        
        Write-Success "Download completed successfully"
        return $tempDir.FullName
    }
    catch {
        Write-Error "Failed to download Sentinel AI: $($_.Exception.Message)"
        exit 1
    }
}

# Function to install Sentinel AI
function Install-Sentinel {
    param([string]$TempDir)
    
    # Create installation directory if it doesn't exist
    if (-not (Test-Path $INSTALL_DIR)) {
        Write-Status "Creating installation directory: $INSTALL_DIR"
        New-Item -ItemType Directory -Path $INSTALL_DIR -Force | Out-Null
    }
    
    # Move to installation directory
    Write-Status "Installing to: $INSTALL_DIR"
    Move-Item -Path "$TempDir\$SENTINEL_BINARY" -Destination "$INSTALL_DIR\$SENTINEL_BINARY" -Force
    
    # Add to PATH
    $currentPath = [Environment]::GetEnvironmentVariable("PATH", "Machine")
    if ($currentPath -notlike "*$INSTALL_DIR*") {
        Write-Status "Adding to system PATH..."
        $newPath = "$currentPath;$INSTALL_DIR"
        [Environment]::SetEnvironmentVariable("PATH", $newPath, "Machine")
        $env:PATH = "$env:PATH;$INSTALL_DIR"
    }
    
    # Verify installation
    if (Test-Path "$INSTALL_DIR\$SENTINEL_BINARY") {
        Write-Success "Sentinel AI installed successfully"
    }
    else {
        Write-Error "Installation failed"
        exit 1
    }
}

# Function to verify installation
function Test-Installation {
    Write-Status "Verifying installation..."
    
    if (Test-Command $SENTINEL_BINARY) {
        try {
            $version = & $SENTINEL_BINARY --version 2>$null
            Write-Success "Sentinel AI is now available as '$SENTINEL_BINARY'"
            Write-Status "Version: $version"
            
            # Test basic functionality
            Write-Status "Testing basic functionality..."
            $helpResult = & $SENTINEL_BINARY --help 2>$null
            if ($LASTEXITCODE -eq 0) {
                Write-Success "Installation verified successfully"
            }
            else {
                Write-Warning "Installation completed but verification failed"
            }
        }
        catch {
            Write-Error "Installation verification failed"
            exit 1
        }
    }
    else {
        Write-Error "Installation verification failed"
        exit 1
    }
}

# Function to show usage information
function Show-UsageInfo {
    Write-Host ""
    Write-Status "Usage examples:"
    Write-Host "  $SENTINEL_BINARY --version"
    Write-Host "  $SENTINEL_BINARY --help"
    Write-Host "  $SENTINEL_BINARY analyze src"
    Write-Host "  $SENTINEL_BINARY analyze . --ignore=vendor"
    Write-Host ""
    Write-Status "For more information, visit:"
    Write-Host "  https://github.com/$GITHUB_REPO"
    Write-Host ""
}

# Function to clean up
function Remove-TempFiles {
    param([string]$TempDir)
    if ($TempDir -and (Test-Path $TempDir)) {
        Remove-Item -Path $TempDir -Recurse -Force
    }
}

# Main installation process
function Main {
    Write-Host "🚀 Sentinel AI Native Binary Installer for Windows"
    Write-Host "=================================================="
    Write-Host ""
    
    # Check if running as Administrator
    if (-not ([Security.Principal.WindowsPrincipal] [Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole] "Administrator")) {
        Write-Warning "This script requires Administrator privileges to install globally."
        Write-Host "Please run PowerShell as Administrator and try again."
        exit 1
    }
    
    # Detect platform
    $arch = Get-Platform
    $binary = "sentinel-windows-$arch"
    $releaseUrl = "https://github.com/$GITHUB_REPO/releases/latest/download/$binary"
    
    Write-Status "Detected platform: windows-$arch"
    
    # Check existing installation
    Test-ExistingInstallation
    
    # Validate release URL
    Test-ReleaseUrl -Url $releaseUrl
    
    # Download and install
    $tempDir = Download-Sentinel -Url $releaseUrl
    try {
        Install-Sentinel -TempDir $tempDir
        
        # Verify installation
        Test-Installation
        
        # Show usage information
        Show-UsageInfo
    }
    finally {
        # Clean up
        Remove-TempFiles -TempDir $tempDir
    }
}

# Handle command line arguments
if ($Help) {
    Write-Host "Sentinel AI Native Binary Installer for Windows"
    Write-Host ""
    Write-Host "Usage: .\install.ps1 [OPTIONS]"
    Write-Host ""
    Write-Host "Options:"
    Write-Host "  -Help     Show this help message"
    Write-Host "  -Version  Show version information"
    Write-Host ""
    Write-Host "This script installs Sentinel AI globally on your Windows system."
    Write-Host "Requires Administrator privileges."
    exit 0
}

if ($Version) {
    Write-Host "Sentinel AI Windows Installer v1.0.3"
    exit 0
}

# Run main function
Main 
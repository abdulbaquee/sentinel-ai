# Sentinel AI Global Installation Script for Windows
# This script installs Sentinel AI globally on Windows systems

param(
    [switch]$Help,
    [switch]$Version,
    [string]$InstallPath = "C:\tools"
)

# Configuration
$SENTINEL_VERSION = "1.0.0"
$SENTINEL_BINARY = "sentinel"
$GITHUB_REPO = "abdulbaquee/sentinel-ai"
$PHAR_FILENAME = "sentinel.phar"
$RELEASE_URL = "https://github.com/$GITHUB_REPO/releases/latest/download/$PHAR_FILENAME"

# Function to write colored output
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

# Function to check PHP requirements
function Test-PhpRequirements {
    Write-Status "Checking PHP requirements..."
    
    if (-not (Test-Command "php")) {
        Write-Error "PHP is not installed or not in PATH"
        Write-Host "Please install PHP 8.2 or higher and try again."
        exit 1
    }
    
    $phpVersion = php -r "echo PHP_VERSION;"
    Write-Status "PHP version: $phpVersion"
    
    # Check PHP version (8.2+)
    $versionCheck = php -r "exit(version_compare(PHP_VERSION, '8.2.0', '<') ? 1 : 0);"
    if ($LASTEXITCODE -ne 0) {
        Write-Error "PHP 8.2 or higher is required. Current version: $phpVersion"
        exit 1
    }
    
    # Check PHAR extension
    $pharCheck = php -r "exit(extension_loaded('phar') ? 0 : 1);"
    if ($LASTEXITCODE -ne 0) {
        Write-Error "PHP PHAR extension is not enabled"
        Write-Host "Please enable the PHAR extension in your php.ini file."
        exit 1
    }
    
    Write-Success "PHP requirements met"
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
    Write-Status "Validating release URL..."
    
    try {
        $response = Invoke-WebRequest -Uri $RELEASE_URL -Method Head -UseBasicParsing
        if ($response.StatusCode -eq 200) {
            Write-Success "Release URL is accessible"
        }
        else {
            Write-Error "Release URL is not accessible (HTTP $($response.StatusCode))"
            Write-Error "URL: $RELEASE_URL"
            Write-Error "Please check if the release exists and try again."
            exit 1
        }
    }
    catch {
        Write-Error "Release URL is not accessible"
        Write-Error "URL: $RELEASE_URL"
        Write-Error "Please check if the release exists and try again."
        exit 1
    }
}

# Function to download Sentinel AI
function Download-Sentinel {
    Write-Status "Downloading Sentinel AI..."
    
    # Validate release URL first
    Test-ReleaseUrl
    
    # Create temporary directory
    $tempDir = New-TemporaryFile | ForEach-Object { Remove-Item $_; New-Item -ItemType Directory -Path $_ }
    Set-Location $tempDir
    
    try {
        # Download the PHAR file
        Write-Status "Downloading from: $RELEASE_URL"
        Invoke-WebRequest -Uri $RELEASE_URL -OutFile $PHAR_FILENAME -UseBasicParsing
        
        # Check if download was successful
        if (-not (Test-Path $PHAR_FILENAME)) {
            Write-Error "Failed to download Sentinel AI"
            Write-Error "Expected file: $PHAR_FILENAME"
            exit 1
        }
        
        Write-Success "Download completed"
    }
    catch {
        Write-Error "Failed to download Sentinel AI: $($_.Exception.Message)"
        exit 1
    }
}

# Function to install Sentinel AI
function Install-Sentinel {
    Write-Status "Installing Sentinel AI..."
    
    # Test the PHAR file
    Write-Status "Testing Sentinel AI..."
    $testResult = php $PHAR_FILENAME --version 2>$null
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Failed to test Sentinel AI. The PHAR file might be corrupted."
        exit 1
    }
    
    # Create installation directory if it doesn't exist
    if (-not (Test-Path $InstallPath)) {
        Write-Status "Creating installation directory: $InstallPath"
        New-Item -ItemType Directory -Path $InstallPath -Force | Out-Null
    }
    
    # Copy PHAR file to installation directory
    Write-Status "Installing to: $InstallPath"
    Copy-Item $PHAR_FILENAME "$InstallPath\$SENTINEL_BINARY.phar" -Force
    
    # Create batch file wrapper
    $batchContent = @"
@echo off
php "%~dp0$SENTINEL_BINARY.phar" %*
"@
    $batchContent | Out-File -FilePath "$InstallPath\$SENTINEL_BINARY.bat" -Encoding ASCII
    
    # Create PowerShell wrapper
    $psContent = @"
#!/usr/bin/env pwsh
php "`$PSScriptRoot\$SENTINEL_BINARY.phar" `$args
"@
    $psContent | Out-File -FilePath "$InstallPath\$SENTINEL_BINARY.ps1" -Encoding UTF8
    
    # Verify installation
    if (Test-Path "$InstallPath\$SENTINEL_BINARY.phar") {
        Write-Success "Sentinel AI installed successfully"
    }
    else {
        Write-Error "Installation failed"
        exit 1
    }
}

# Function to add to PATH
function Add-ToPath {
    Write-Status "Adding to PATH..."
    
    $currentPath = [Environment]::GetEnvironmentVariable("PATH", [EnvironmentVariableTarget]::User)
    
    if ($currentPath -notlike "*$InstallPath*") {
        $newPath = "$currentPath;$InstallPath"
        [Environment]::SetEnvironmentVariable("PATH", $newPath, [EnvironmentVariableTarget]::User)
        Write-Success "Added $InstallPath to PATH"
        
        # Update current session
        $env:PATH += ";$InstallPath"
    }
    else {
        Write-Status "PATH already contains installation directory"
    }
}

# Function to verify installation
function Test-Installation {
    Write-Status "Verifying installation..."
    
    # Test batch file
    if (Test-Path "$InstallPath\$SENTINEL_BINARY.bat") {
        try {
            $version = & "$InstallPath\$SENTINEL_BINARY.bat" --version 2>$null
            Write-Success "Sentinel AI is now available as '$SENTINEL_BINARY'"
            Write-Status "Version: $version"
            
            # Test basic functionality
            Write-Status "Testing basic functionality..."
            $helpResult = & "$InstallPath\$SENTINEL_BINARY.bat" --help 2>$null
            if ($LASTEXITCODE -eq 0) {
                Write-Success "Installation verified successfully"
            }
            else {
                Write-Warning "Installation completed but verification failed"
            }
        }
        catch {
            Write-Error "Installation verification failed: $($_.Exception.Message)"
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
    Write-Warning "Note: You may need to restart your terminal or PowerShell session for PATH changes to take effect."
}

# Function to clean up
function Cleanup {
    if ($tempDir -and (Test-Path $tempDir)) {
        Remove-Item $tempDir -Recurse -Force -ErrorAction SilentlyContinue
    }
}

# Main installation process
function Main {
    Write-Host "Sentinel AI Global Installation Script for Windows"
    Write-Host "=================================================="
    Write-Host ""
    
    # Check if running as Administrator
    $isAdmin = ([Security.Principal.WindowsPrincipal] [Security.Principal.WindowsIdentity]::GetCurrent()).IsInRole([Security.Principal.WindowsBuiltInRole] "Administrator")
    if ($isAdmin) {
        Write-Warning "Running as Administrator. This is not required for user-level installation."
    }
    
    # Check requirements
    Test-PhpRequirements
    
    # Check existing installation
    Test-ExistingInstallation
    
    # Download and install
    Download-Sentinel
    Install-Sentinel
    
    # Add to PATH
    Add-ToPath
    
    # Verify installation
    Test-Installation
    
    # Show usage information
    Show-UsageInfo
    
    Write-Success "Installation completed successfully!"
}

# Handle command line arguments
if ($Help) {
    Write-Host "Sentinel AI Global Installation Script for Windows"
    Write-Host ""
    Write-Host "Usage: .\install.ps1 [OPTIONS]"
    Write-Host ""
    Write-Host "Options:"
    Write-Host "  -Help         Show this help message"
    Write-Host "  -Version      Show version information"
    Write-Host "  -InstallPath  Custom installation path (default: C:\tools)"
    Write-Host ""
    Write-Host "This script installs Sentinel AI globally on your Windows system."
    exit 0
}

if ($Version) {
    Write-Host "Sentinel AI Installation Script v$SENTINEL_VERSION"
    exit 0
}

# Set up cleanup on exit
try {
    Main
}
finally {
    Cleanup
} 
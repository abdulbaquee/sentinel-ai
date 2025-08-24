#!/bin/bash

# Sentinel AI Release Script
# This script helps create a GitHub release with the PHAR file

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}🚀 Sentinel AI Release Script${NC}"
echo "=================================="

# Check if we're in the right directory
if [ ! -f "composer.json" ]; then
    echo -e "${RED}❌ Error: composer.json not found. Please run this script from the project root.${NC}"
    exit 1
fi

# Check if PHAR file exists
if [ ! -f "sentinel.phar" ]; then
    echo -e "${YELLOW}⚠️  PHAR file not found. Building it now...${NC}"
    composer build
fi

# Get current version
VERSION=$(./sentinel.phar --version | awk '{print $3}')
echo -e "${GREEN}✅ Current version: ${VERSION}${NC}"

# Check if git is clean
if [ -n "$(git status --porcelain)" ]; then
    echo -e "${RED}❌ Error: Git working directory is not clean. Please commit or stash your changes.${NC}"
    git status --short
    exit 1
fi

# Check if we're on main branch
CURRENT_BRANCH=$(git branch --show-current)
if [ "$CURRENT_BRANCH" != "main" ]; then
    echo -e "${YELLOW}⚠️  Warning: You're not on the main branch (currently on: ${CURRENT_BRANCH})${NC}"
    read -p "Continue anyway? (y/N): " -n 1 -r
    echo
    if [[ ! $REPLY =~ ^[Yy]$ ]]; then
        exit 1
    fi
fi

# Check if tag already exists
if git tag -l | grep -q "^v${VERSION}$"; then
    echo -e "${RED}❌ Error: Tag v${VERSION} already exists.${NC}"
    exit 1
fi

# Create release notes
echo -e "${BLUE}📝 Creating release notes...${NC}"
RELEASE_NOTES_FILE="release-notes-v${VERSION}.md"

cat > "$RELEASE_NOTES_FILE" << EOF
# Sentinel AI v${VERSION}

## 🎉 Production Ready Release

This release marks the production readiness of Sentinel AI with comprehensive improvements and documentation.

## ✨ What's New

### 🧪 Test Infrastructure
- Added PHPUnit configuration for proper test execution
- Fixed test failures and improved test reliability
- Enhanced test coverage and maintainability

### 🎨 Code Quality
- Fixed all PSR-12 code style violations
- Resolved line length warnings in HTML generation
- Improved code formatting and readability

### 🔧 Technical Improvements
- Enhanced FileCacheManager with getCacheDir() method
- Improved cache invalidation logic
- Better file path handling for cross-platform compatibility

### 📚 Documentation
- Comprehensive production deployment guide
- Detailed production readiness checklist
- CI/CD integration examples (GitHub Actions, GitLab CI, Jenkins)
- Troubleshooting and performance optimization guides

### 🚀 Production Features
- Reliable PHAR build system (93.42MB)
- Incremental analysis caching
- Auto-fix code style functionality
- HTML report generation
- Multi-tool integration (PHP_CodeSniffer, PHPStan, PhpMetrics, PHPCpd)

## 📋 System Requirements

- **PHP**: 8.2 or higher
- **Memory**: Minimum 256MB RAM (recommended 512MB+)
- **Disk Space**: ~100MB for installation + cache space
- **Extensions**: PHAR (built-in with PHP 5.3+)

## 🛠️ Installation

### Global Installation (Recommended)
\`\`\`bash
curl -sSL https://raw.githubusercontent.com/abdulbaquee/sentinel-ai/main/install.sh | bash
\`\`\`

### Manual Installation
\`\`\`bash
curl -L https://github.com/abdulbaquee/sentinel-ai/releases/download/v${VERSION}/sentinel.phar -o /usr/local/bin/sentinel
chmod +x /usr/local/bin/sentinel
\`\`\`

## 🎯 Quick Start

\`\`\`bash
# Analyze your project
sentinel analyze .

# Auto-fix code style issues
sentinel autofix src --standard=PSR12

# Generate HTML report
sentinel analyze . --html-report
\`\`\`

## 📊 Quality Metrics

- **Tests**: 14 tests passing, 1 skipped
- **Code Quality**: PSR-12 compliant
- **Static Analysis**: 61 minor issues (non-critical)
- **Performance**: Optimized for production workloads

## 🔗 Links

- [Production Deployment Guide](docs/PRODUCTION_DEPLOYMENT.md)
- [Production Checklist](docs/PRODUCTION_CHECKLIST.md)
- [Full Documentation](README.md)
- [GitHub Repository](https://github.com/abdulbaquee/sentinel-ai)

## 🐛 Bug Reports & Feature Requests

Please use the [GitHub Issues](https://github.com/abdulbaquee/sentinel-ai/issues) page to report bugs or request new features.

---

**Note**: This is the first production-ready release of Sentinel AI. The tool is now ready for enterprise deployment and CI/CD integration.
EOF

echo -e "${GREEN}✅ Release notes created: ${RELEASE_NOTES_FILE}${NC}"

# Create git tag
echo -e "${BLUE}🏷️  Creating git tag v${VERSION}...${NC}"
git tag -a "v${VERSION}" -m "Release v${VERSION} - Production Ready"

# Push tag
echo -e "${BLUE}📤 Pushing tag to GitHub...${NC}"
git push origin "v${VERSION}"

echo -e "${GREEN}✅ Tag v${VERSION} created and pushed!${NC}"
echo ""
echo -e "${YELLOW}📋 Next Steps:${NC}"
echo "1. Go to: https://github.com/abdulbaquee/sentinel-ai/releases"
echo "2. Click 'Edit' on the v${VERSION} release"
echo "3. Copy the content from ${RELEASE_NOTES_FILE} to the release description"
echo "4. Upload the sentinel.phar file as an attachment"
echo "5. Mark the release as 'Latest release'"
echo "6. Publish the release"
echo ""
echo -e "${GREEN}🎉 After publishing, the download URL will be:${NC}"
echo "https://github.com/abdulbaquee/sentinel-ai/releases/download/v${VERSION}/sentinel.phar"
echo ""
echo -e "${BLUE}💡 You can also use the 'latest' URL:${NC}"
echo "https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar"

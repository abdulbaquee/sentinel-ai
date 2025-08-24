#!/bin/bash

# Sentinel AI Release Preparation Script
# This script helps prepare a GitHub release

set -e

echo "🚀 Sentinel AI Release Preparation"
echo "=================================="

# Check current version
CURRENT_VERSION=$(php -r "require 'src/Version.php'; echo Sentinel\Version::VERSION;")
echo "📋 Current Version: $CURRENT_VERSION"

# Check if we're on main branch
CURRENT_BRANCH=$(git branch --show-current)
if [ "$CURRENT_BRANCH" != "main" ]; then
    echo "⚠️  Warning: You're currently on branch '$CURRENT_BRANCH'"
    echo "   For releases, you should be on the 'main' branch"
    echo "   Run: git checkout main"
    exit 1
fi

echo "✅ You're on the main branch"

# Check for uncommitted changes
if [ -n "$(git status --porcelain)" ]; then
    echo "⚠️  Warning: You have uncommitted changes"
    echo "   Please commit or stash your changes before creating a release"
    git status --short
    exit 1
fi

echo "✅ No uncommitted changes"

# Check if release notes exist
RELEASE_NOTES_FILE="docs/releases/release-notes-v$CURRENT_VERSION.md"
if [ -f "$RELEASE_NOTES_FILE" ]; then
    echo "✅ Release notes found: $RELEASE_NOTES_FILE"
else
    echo "❌ Release notes not found: $RELEASE_NOTES_FILE"
    echo "   Please create the release notes file"
    exit 1
fi

# Check if CI workflow is ready
if grep -q "v$CURRENT_VERSION" .github/workflows/ci.yml; then
    echo "✅ CI workflow references correct version"
else
    echo "⚠️  Warning: CI workflow may not reference version $CURRENT_VERSION"
fi

echo ""
echo "🎯 Release Preparation Complete!"
echo "================================"
echo ""
echo "Next steps:"
echo "1. Push your changes to main branch:"
echo "   git push origin main"
echo ""
echo "2. Create a release commit with the message:"
echo "   git commit -m 'release: v$CURRENT_VERSION'"
echo ""
echo "3. The GitHub Actions workflow will automatically:"
echo "   - Build PHAR files for all platforms"
echo "   - Create a GitHub release with artifacts"
echo "   - Tag the release as v$CURRENT_VERSION"
echo ""
echo "4. Monitor the CI/CD pipeline at:"
echo "   https://github.com/abdulbaquee/sentinel-ai/actions"
echo ""
echo "5. Once the build succeeds, the release will be available at:"
echo "   https://github.com/abdulbaquee/sentinel-ai/releases"
echo ""
echo "📝 Release Notes Preview:"
echo "========================="
head -20 "$RELEASE_NOTES_FILE"
echo "..."
echo ""
echo "🚀 Ready to release Sentinel AI v$CURRENT_VERSION!"

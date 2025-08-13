#!/bin/bash

# GitHub Release Creation Script
# This script helps create a GitHub release manually

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}🚀 GitHub Release Creation Script${NC}"
echo "====================================="

# Check if we're in the right directory
if [ ! -f "composer.json" ]; then
    echo -e "${RED}❌ Error: composer.json not found. Please run this script from the project root.${NC}"
    exit 1
fi

# Check if PHAR file exists
if [ ! -f "sentinel.phar" ]; then
    echo -e "${RED}❌ Error: sentinel.phar not found. Please run 'composer build' first.${NC}"
    exit 1
fi

# Check if release notes exist
VERSION=$(./sentinel.phar --version | awk '{print $3}')
RELEASE_NOTES_FILE="release-notes-v${VERSION}.md"

if [ ! -f "$RELEASE_NOTES_FILE" ]; then
    echo -e "${RED}❌ Error: Release notes file $RELEASE_NOTES_FILE not found.${NC}"
    exit 1
fi

echo -e "${GREEN}✅ Found PHAR file: $(ls -lh sentinel.phar | awk '{print $5}')${NC}"
echo -e "${GREEN}✅ Found release notes: $RELEASE_NOTES_FILE${NC}"
echo -e "${GREEN}✅ Version: $VERSION${NC}"

echo ""
echo -e "${YELLOW}📋 Manual GitHub Release Steps:${NC}"
echo "====================================="
echo ""
echo "1. ${BLUE}Open GitHub in your browser:${NC}"
echo "   https://github.com/abdulbaquee/sentinel-ai/releases"
echo ""
echo "2. ${BLUE}Click 'Create a new release' or 'Draft a new release'${NC}"
echo ""
echo "3. ${BLUE}Select the tag:${NC}"
echo "   Choose tag: v$VERSION"
echo ""
echo "4. ${BLUE}Set the release title:${NC}"
echo "   Sentinel AI v$VERSION - Production Ready"
echo ""
echo "5. ${BLUE}Copy the release description from:${NC}"
echo "   $RELEASE_NOTES_FILE"
echo ""
echo "6. ${BLUE}Upload the PHAR file:${NC}"
echo "   - Click 'Attach binaries by dropping them here or selecting them'"
echo "   - Select: $(pwd)/sentinel.phar"
echo "   - Set the label as: sentinel.phar"
echo ""
echo "7. ${BLUE}Important settings:${NC}"
echo "   ✅ Check 'Set as the latest release'"
echo "   ✅ Check 'This is a pre-release' (if this is a beta/alpha)"
echo ""
echo "8. ${BLUE}Publish the release${NC}"
echo "   Click 'Publish release'"
echo ""

echo -e "${GREEN}🎉 After publishing, these URLs will work:${NC}"
echo "   Latest: https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar"
echo "   Specific: https://github.com/abdulbaquee/sentinel-ai/releases/download/v$VERSION/sentinel.phar"
echo ""

echo -e "${YELLOW}📋 Quick Copy Commands:${NC}"
echo "====================================="
echo ""
echo "To copy the release notes to clipboard (macOS):"
echo "cat $RELEASE_NOTES_FILE | pbcopy"
echo ""
echo "To verify the release after publishing:"
echo "curl -I https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar"
echo ""

echo -e "${BLUE}💡 Pro Tips:${NC}"
echo "- Make sure the PHAR file is attached as 'sentinel.phar'"
echo "- The release must be published (not draft) for download URLs to work"
echo "- Mark it as 'Latest release' for the /latest/download/ URL to work"
echo "- The file size should be around 93MB (normal for PHAR with dependencies)"
echo ""

echo -e "${GREEN}✅ Ready to create the release!${NC}"
echo "Follow the steps above to create your GitHub release."

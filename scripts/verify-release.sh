#!/bin/bash

# Release Verification Script
# This script helps verify if the GitHub release is working correctly

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}🔍 Release Verification Script${NC}"
echo "=================================="

VERSION="1.0.0"
REPO="abdulbaquee/sentinel-ai"

echo -e "${YELLOW}📋 Checking Release Status...${NC}"
echo ""

# Check if tag exists
echo -e "${BLUE}1. Checking if tag v${VERSION} exists:${NC}"
if git ls-remote --tags origin | grep -q "refs/tags/v${VERSION}"; then
    echo -e "${GREEN}✅ Tag v${VERSION} exists on GitHub${NC}"
else
    echo -e "${RED}❌ Tag v${VERSION} not found on GitHub${NC}"
    echo "   Run: git push origin v${VERSION}"
fi
echo ""

# Check specific release URL
echo -e "${BLUE}2. Testing specific release URL:${NC}"
SPECIFIC_URL="https://github.com/${REPO}/releases/download/v${VERSION}/sentinel.phar"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$SPECIFIC_URL")
if [ "$HTTP_CODE" = "200" ]; then
    echo -e "${GREEN}✅ Specific URL works (HTTP ${HTTP_CODE})${NC}"
    echo "   URL: $SPECIFIC_URL"
else
    echo -e "${RED}❌ Specific URL failed (HTTP ${HTTP_CODE})${NC}"
    echo "   URL: $SPECIFIC_URL"
fi
echo ""

# Check latest release URL
echo -e "${BLUE}3. Testing latest release URL:${NC}"
LATEST_URL="https://github.com/${REPO}/releases/latest/download/sentinel.phar"
HTTP_CODE=$(curl -s -o /dev/null -w "%{http_code}" "$LATEST_URL")
if [ "$HTTP_CODE" = "200" ]; then
    echo -e "${GREEN}✅ Latest URL works (HTTP ${HTTP_CODE})${NC}"
    echo "   URL: $LATEST_URL"
else
    echo -e "${RED}❌ Latest URL failed (HTTP ${HTTP_CODE})${NC}"
    echo "   URL: $LATEST_URL"
fi
echo ""

# Check local PHAR file
echo -e "${BLUE}4. Checking local PHAR file:${NC}"
if [ -f "sentinel.phar" ]; then
    SIZE=$(ls -lh sentinel.phar | awk '{print $5}')
    echo -e "${GREEN}✅ Local PHAR file exists (${SIZE})${NC}"
else
    echo -e "${RED}❌ Local PHAR file not found${NC}"
    echo "   Run: composer build"
fi
echo ""

echo -e "${YELLOW}📋 Troubleshooting Steps:${NC}"
echo "=================================="
echo ""
echo "If URLs are failing (404 errors):"
echo "1. Go to: https://github.com/${REPO}/releases"
echo "2. Check if v${VERSION} release is published (not draft)"
echo "3. Verify sentinel.phar is attached under 'Assets'"
echo "4. Make sure 'Set as the latest release' is checked"
echo "5. Check if the repository is public"
echo ""
echo "If tag doesn't exist:"
echo "1. Run: git push origin v${VERSION}"
echo ""
echo "If PHAR file is missing:"
echo "1. Run: composer build"
echo "2. Re-upload the file to the release"
echo ""

echo -e "${GREEN}✅ Verification complete!${NC}"

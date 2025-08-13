#!/bin/bash

# PHAR Upload Helper Script
# This script helps upload the PHAR file to the GitHub release

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}📤 PHAR Upload Helper Script${NC}"
echo "=================================="

# Check if PHAR file exists
if [ ! -f "sentinel.phar" ]; then
    echo -e "${RED}❌ Error: sentinel.phar not found.${NC}"
    echo "   Run: composer build"
    exit 1
fi

# Get file info
FILE_SIZE=$(ls -lh sentinel.phar | awk '{print $5}')
FILE_PATH=$(pwd)/sentinel.phar

echo -e "${GREEN}✅ PHAR file found: ${FILE_SIZE}${NC}"
echo -e "${GREEN}✅ File path: ${FILE_PATH}${NC}"
echo ""

echo -e "${YELLOW}📋 Manual Upload Steps:${NC}"
echo "=================================="
echo ""
echo "1. ${BLUE}Open GitHub in your browser:${NC}"
echo "   https://github.com/abdulbaquee/sentinel-ai/releases"
echo ""
echo "2. ${BLUE}Find the v1.0.0 release and click 'Edit'${NC}"
echo ""
echo "3. ${BLUE}Scroll down to 'Attach binaries' section${NC}"
echo ""
echo "4. ${BLUE}Upload the PHAR file:${NC}"
echo "   - Drag and drop: ${FILE_PATH}"
echo "   - OR click 'selecting them' and browse to the file"
echo "   - Make sure the label shows as: sentinel.phar"
echo ""
echo "5. ${BLUE}Important settings:${NC}"
echo "   ✅ Check 'Set as the latest release'"
echo "   ✅ Make sure release is published (not draft)"
echo ""
echo "6. ${BLUE}Click 'Update release'${NC}"
echo ""

echo -e "${GREEN}🎉 After uploading, test the URL:${NC}"
echo "curl -I https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar"
echo ""

echo -e "${BLUE}💡 Pro Tips:${NC}"
echo "- The file should show ~93MB in size"
echo "- The label must be exactly 'sentinel.phar'"
echo "- Make sure the release is published (not draft)"
echo "- Private repos work fine for releases, just not for API access"
echo ""

echo -e "${YELLOW}🚨 Common Issues:${NC}"
echo "- If you see 'Draft' instead of 'Published', click 'Publish release'"
echo "- If the file doesn't upload, try dragging and dropping"
echo "- If the label is wrong, you can edit it after upload"
echo ""

echo -e "${GREEN}✅ Ready to upload!${NC}"
echo "Follow the steps above to attach the PHAR file to your release."

#!/bin/bash

# Version Update Script
# This script updates the version across all files

set -e

# Colors for output
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
NC='\033[0m' # No Color

echo -e "${BLUE}🔄 Version Update Script${NC}"
echo "=========================="

# Check if version is provided
if [ $# -eq 0 ]; then
    echo -e "${RED}❌ Error: Please provide a version number${NC}"
    echo "Usage: $0 <version>"
    echo "Example: $0 1.0.2"
    exit 1
fi

NEW_VERSION=$1
CURRENT_VERSION=$(grep "VERSION = '" src/Version.php | cut -d"'" -f2)

echo -e "${YELLOW}📋 Current version: ${CURRENT_VERSION}${NC}"
echo -e "${YELLOW}📋 New version: ${NEW_VERSION}${NC}"
echo ""

# Confirm the update
read -p "Do you want to update from ${CURRENT_VERSION} to ${NEW_VERSION}? (y/N): " -n 1 -r
echo
if [[ ! $REPLY =~ ^[Yy]$ ]]; then
    echo -e "${YELLOW}⚠️  Update cancelled${NC}"
    exit 0
fi

echo -e "${BLUE}🔄 Updating version to ${NEW_VERSION}...${NC}"

# Update Version.php
sed -i.bak "s/VERSION = '${CURRENT_VERSION}'/VERSION = '${NEW_VERSION}'/g" src/Version.php
rm src/Version.php.bak

echo -e "${GREEN}✅ Updated src/Version.php${NC}"

# Build new PHAR
echo -e "${BLUE}🔨 Building new PHAR...${NC}"
composer build

# Verify the version
PHAR_VERSION=$(./sentinel.phar --version | awk '{print $3}')
if [ "$PHAR_VERSION" = "$NEW_VERSION" ]; then
    echo -e "${GREEN}✅ PHAR version verified: ${PHAR_VERSION}${NC}"
else
    echo -e "${RED}❌ Version mismatch! Expected: ${NEW_VERSION}, Got: ${PHAR_VERSION}${NC}"
    exit 1
fi

echo ""
echo -e "${GREEN}🎉 Version updated successfully!${NC}"
echo ""
echo -e "${YELLOW}📋 Next steps:${NC}"
echo "1. Commit the changes:"
echo "   git add ."
echo "   git commit -m \"chore: Bump version to ${NEW_VERSION}\""
echo ""
echo "2. Create a new release:"
echo "   ./scripts/create-release.sh"
echo ""
echo -e "${BLUE}💡 The version is now centralized in src/Version.php${NC}"
echo "   All other files will automatically use this version."

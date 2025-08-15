# 🚀 Quick Release Guide - Fix Download URL Issue

## ❌ **Problem**
The URL `https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar` shows "not found" because there are no GitHub releases created yet.

## ✅ **Solution**

### Step 1: Merge the Feature Branch
First, merge the production readiness changes:

1. **Create Pull Request**: Go to https://github.com/abdulbaquee/sentinel-ai/pull/new/feat/production-readiness
2. **Review**: Let GitHub Copilot review the changes
3. **Merge**: Merge the PR to main branch

### Step 2: Create GitHub Release
After merging, create a proper release:

#### Option A: Use the Release Script (Recommended)
```bash
# Switch to main branch
git checkout main
git pull origin main

# Run the release script
./scripts/create-release.sh
```

#### Option B: Manual Release
1. **Build PHAR**: `composer build`
2. **Create Tag**: `git tag -a v1.0.0 -m "Release v1.0.0 - Production Ready"`
3. **Push Tag**: `git push origin v1.0.0`
4. **Go to GitHub**: https://github.com/abdulbaquee/sentinel-ai/releases
5. **Edit Release**: Click "Edit" on the v1.0.0 tag
6. **Upload PHAR**: Attach `sentinel.phar` file
7. **Mark Latest**: Check "Set as the latest release"
8. **Publish**: Click "Update release"

### Step 3: Verify Download URL
After creating the release, test the URL:
```bash
curl -I https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar
```

## 🎯 **Expected Result**
- ✅ Download URL will work
- ✅ Installation scripts will work
- ✅ Documentation will be accurate
- ✅ Users can download and install Sentinel AI

## 📋 **What the Release Script Does**
- ✅ Checks if PHAR file exists (builds if needed)
- ✅ Gets current version from PHAR
- ✅ Validates git status
- ✅ Creates comprehensive release notes
- ✅ Creates and pushes git tag
- ✅ Provides step-by-step instructions

## 🔗 **After Release**
These URLs will work:
- **Latest**: `https://github.com/abdulbaquee/sentinel-ai/releases/latest/download/sentinel.phar`
- **Specific**: `https://github.com/abdulbaquee/sentinel-ai/releases/download/v1.0.0/sentinel.phar`

## 🚨 **Important Notes**
- The PHAR file must be attached to the GitHub release
- The release must be marked as "Latest release"
- The release must be published (not draft)
- File size: ~93MB (normal for PHAR with dependencies)

---

**Next Steps**: 
1. Merge the feature branch PR
2. Run the release script
3. Create the GitHub release
4. Test the download URL
5. Update any documentation that references the old URL

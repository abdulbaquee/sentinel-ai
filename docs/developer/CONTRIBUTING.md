# Contributing to WebGrapple Sentinel

> Historical material. For v1.0.7, follow the [current maintainer procedure](RELEASE_GUIDE.md) and the [verified PHAR installation guide](../user-guides/GLOBAL_INSTALLATION.md). Commands below are archived and should not be used for the current release.

Thank you for your interest in contributing to WebGrapple Sentinel! We're excited to have you join our community of developers working to create a reliable PHP static analysis and code-quality tool.

## Ways to Contribute

There are many ways you can contribute to WebGrapple Sentinel:

- **Report Bugs** - Help us identify and fix issues
- **Suggest Features** - Propose new functionality or improvements
- **Improve Documentation** - Help make our docs clearer and more comprehensive
- **Fix Issues** - Pick up existing issues and submit fixes
- **Add Tests** - Improve our test coverage
- **Code Improvements** - Refactor code, improve performance, or enhance architecture
- **Localization** - Help translate the tool to other languages

## Getting Started

### Prerequisites

- PHP 8.2 or higher
- Composer
- Git

### Step-by-Step Guide to Contributing

#### 1. Fork the Repository

1. Go to [https://github.com/abdulbaquee/sentinel-ai](https://github.com/abdulbaquee/sentinel-ai)
2. Click the "Fork" button in the top-right corner
3. This creates a copy of the repository under your GitHub account

#### 2. Clone Your Fork

```bash
git clone https://github.com/YOUR_USERNAME/sentinel-ai.git
cd sentinel-ai
```

#### 3. Add the Original Repository as Upstream

```bash
git remote add upstream https://github.com/abdulbaquee/sentinel-ai.git
```

#### 4. Install Dependencies

```bash
composer install
```

#### 5. Create a New Branch

Always create a new branch for your changes:

```bash
git checkout -b feature/your-feature-name
# or for bug fixes:
git checkout -b fix/your-bug-description
```

#### 6. Make Your Changes

- Write your code following our coding standards
- Add tests for new functionality
- Update documentation if needed
- Keep commits small and focused

#### 7. Run Tests

Before submitting your changes, make sure all tests pass:

```bash
./vendor/bin/phpunit
```

#### 8. Commit Your Changes

Use clear, descriptive commit messages:

```bash
git add .
git commit -m "feat: add new security analysis feature"
```

#### 9. Push to Your Fork

```bash
git push origin feature/your-feature-name
```

#### 10. Create a Pull Request

1. Go to your fork on GitHub
2. You should see a prompt to create a Pull Request for your recently pushed branch
3. Click "Compare & pull request"
4. Fill out the Pull Request template with:
   - A clear title describing your changes
   - A detailed description of what you've done
   - Any related issue numbers
   - Screenshots if applicable

## Development Guidelines

### Code Style

- Follow PSR-12 coding standards
- Use meaningful variable and function names
- Add comments for complex logic
- Keep functions small and focused

### Testing

- Write unit tests for new functionality
- Ensure all existing tests pass
- Aim for good test coverage

### Documentation

- Update README.md if you add new features
- Add inline documentation for complex code
- Update any relevant documentation files

## Getting Help

If you need help with your contribution:

- Check existing issues and pull requests
- Join our discussions in GitHub Issues
- Ask questions in the issue tracker

## Code of Conduct

We are committed to providing a welcoming and inclusive environment for all contributors. Please be respectful and constructive in all interactions.

## Thank You!

Your contributions help make WebGrapple Sentinel better for everyone. Thank you for taking the time to contribute!

---

*This contributing guide is inspired by the open-source community. Feel free to suggest improvements to this document.* 
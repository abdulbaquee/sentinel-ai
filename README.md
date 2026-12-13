# Sentinel AI

**Approved future public product name:** WebGrapple Sentinel. The CLI command remains `sentinel`, the distribution remains `sentinel.phar`, and the approved tagline is “See your code. More clearly.” Repository names are unchanged; this checkpoint does not perform a branding refactor.

Sentinel is a PHP command-line tool for static analysis, coding-standard checks, code metrics, duplicate detection, and textual custom rules. Auto-fix uses PHPCBF to apply selected style corrections.

**See your code. More clearly.**

**v1.0.7 is non-publishable pending resolution of unresolved advisories in the bundled PHPStan executable and independent acceptance.** When an approved release becomes available, install the verified PHAR using the [installation guide](docs/user-guides/GLOBAL_INSTALLATION.md). Use the [project integration guide](docs/user-guides/USER_GUIDE.md) for analysis, reports, and auto-fix.

PHP CLI 8.2.x and 8.3.x are the target runtime range. Sentinel uses local analyzers and can execute trusted project configuration. Use an isolated environment for untrusted code.

[Maintainer release procedure](docs/developer/RELEASE_GUIDE.md) · [Release notes](docs/releases/release-notes-v1.0.7.md) · [Capability inventory](docs/releases/v1.0.7-capability-inventory.md)

Sentinel is distributed under the [MIT license](LICENSE).

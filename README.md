# WebGrapple Sentinel

**See your code. More clearly.**

WebGrapple Sentinel is a PHP static analysis and code-quality toolkit. Sentinel is the short name and `sentinel` is the command-line entry point.

Website: [https://webgrapple.com](https://webgrapple.com)

Sentinel runs PHPStan static analysis, PHP_CodeSniffer coding-standard checks, PHPCBF controlled style corrections, and PhpMetrics complexity metrics. It also provides heuristic duplicate-code detection, framework-specific analysis where verified, and custom textual rules. Results are available in console and local HTML reports, with whole-path analysis caching.

Sentinel uses deterministic local analyzers. It does not include artificial-intelligence, machine-learning or AI-powered analysis.

## Release status

**v1.0.7 is not publicly available.** Publication remains blocked by:

- Four unresolved nested PHPStan dependency advisories.
- Weak SHA-1 integrity in the nested PHPStan archive.
- Pending nested third-party attribution review.
- Pending security-patched PHP runtime acceptance.
- Pending verification of newly packaged frameworks and platforms.
- No clean committed release build.
- Missing explicit owner publication approval.

Do not advertise or rely on a v1.0.7 download. When an approved release becomes available, install the verified PHAR using the [installation guide](docs/user-guides/GLOBAL_INSTALLATION.md). Use the [project integration guide](docs/user-guides/USER_GUIDE.md) for analysis, reports, and auto-fix.

## Requirements

PHP CLI 8.2.x and 8.3.x are the target runtime range. Normal PHAR usage does not require Composer, Box, private repository access or administrator privileges. Sentinel uses local analyzers and can execute trusted project configuration. Use an isolated environment for untrusted code.

[Maintainer release procedure](docs/developer/RELEASE_GUIDE.md) · [Release notes](docs/releases/release-notes-v1.0.7.md) · [Capability inventory](docs/releases/v1.0.7-capability-inventory.md)

WebGrapple Sentinel is distributed under the [MIT license](LICENSE).

# WebGrapple Sentinel v1.0.7

- **Product:** WebGrapple Sentinel (short name: Sentinel)
- **Tagline:** See your code. More clearly.
- **Website:** [https://webgrapple.com](https://webgrapple.com)
- **Version:** 1.0.7, unreleased

The CLI command remains `sentinel`, the distribution filename remains `sentinel.phar`, and the existing GitHub repository names are unchanged.

**Status:** v1.0.7 is not publicly available and must not be offered for download. Publication is blocked until all of the following are resolved:

- Four unresolved nested PHPStan dependency advisories.
- Weak SHA-1 integrity in the nested PHPStan archive.
- Nested third-party attribution review.
- Security-patched PHP runtime acceptance.
- New packaged framework and platform verification.
- A clean committed release build.
- Explicit owner publication approval.

Sentinel offers PHPStan static analysis, PHP_CodeSniffer diagnostics, PHPCBF style fixes, PhpMetrics, heuristic duplicate detection, and textual custom rules. Architecture analysis is experimental. Security scanning is unavailable. Sentinel does not include artificial-intelligence, machine-learning or AI-powered analysis.

The bundled PHPStan 1.12.34 executable contains `react/http` 1.10.0 and `symfony/process` 5.4.40 with unresolved security advisories. The release gate fails closed until an upstream PHPStan artifact with a clean nested dependency inventory is available. PHPStan 2.4.0 currently remains affected through bundled Guzzle packages and also requires a separate framework-extension migration decision. The nested inventory currently identifies 61 shipped packages; 38 contain embedded notice files and 23 permissive-licensed packages have no package-local notice in the upstream archive, so nested notice compliance remains an owner/licensing review gate.

This release targets PHP CLI 8.2.x and 8.3.x. See the [installation guide](../user-guides/GLOBAL_INSTALLATION.md) for extensions, versioned assets, and verification. Open generated reports manually. Auto-fix previews use PHPCS and a selected sniff can apply multiple changes when writing fixes.

An approved release will use a PHAR, release notes, the MIT license, and a SHA-256 manifest. The PHAR includes readable PHP source. Framework support depends on project prerequisites and independent acceptance.

The application package uses the locked production Composer dependencies. Box and PHPUnit are used during builds and tests.

## Remediation highlights

- Auto-fix discovery, PHPCS preview and PHPCBF writes share one documented exclusion root and normalization. Non-Composer projects and single-file, nested-directory and path-with-spaces cases are covered by regressions. Literal leading dots are preserved, including `.generated/*` and `./.generated/*`, in both analysis and auto-fix.
- Report HTML and stylesheet writes reject symbolic links, linked intermediate directories and hard-linked destinations. Writes use atomic replacement and failures exit nonzero.
- Timeouts accept whole seconds only, from 1 to 3600, and are validated before analyzers or writes run.
- Auto-fix reports changed and uncertain final states after ordinary success, partial failure, timeout, output-limit or execution exception. Failed writes do not report success. Output-limit shutdown and pipe cleanup are idempotent.
- Laravel selection uses installed or locked version metadata. Larastan 2.11 covers Laravel 9.52.20+, 10.48.28+ and 11.41.3+ below 12 when the target vendor is installed; otherwise Sentinel reports an explicit standard-PHPStan fallback.
- Extracted framework autoload loading retains the originally validated canonical package root and mapped directory. Later directory replacement, class-file symlinks, linked intermediates, escaped mappings and out-of-tree files are rejected.
- Candidate integrity and publication eligibility are distinct release gates. Publication additionally verifies the private build record, approved commit, locks, test evidence, schema-valid nested audit evidence, evidence freshness and artifact digests. It also requires a fresh nested audit of the exact staged executable bytes.
- Nested advisory JSON types are preserved, so null or object-shaped advisory lists are rejected rather than treated as empty. Optional Packagist fields may be null or omitted where verified by the live contract: `cve` and `severity` accept null or omission, severity strings use the documented vocabulary, and advisories are still evaluated without optional metadata. Evidence timestamps use strict absolute UTC values and signatures require approved algorithm-specific digest lengths and consistent strength classification. Build-record verification reuses the stored timestamp.

## Runtime lifecycle

PHP 8.2 security support ends on 31 December 2026; PHP 8.3 security support ends on 31 December 2027. New installations should prefer the newest supported PHP CLI that passes this release's acceptance checks. Static analysis support for Laravel projects is limited to bundled Larastan 2.x, whose declared Illuminate constraints are Laravel 9.52.20+, 10.48.28+ or 11.41.3+ below 12 and whose framework-specific analysis requires `laravel/framework` to be installed in the analyzed project. Laravel 11 and its bundled Illuminate 11 components reached upstream security end of life on 12 March 2026. Treat Laravel 11 analysis as a documented limitation; moving to Larastan 3, PHPStan 2 and Illuminate 12 is a separate owner decision and is not part of this release.

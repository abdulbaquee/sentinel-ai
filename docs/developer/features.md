# WebGrapple Sentinel features

**See your code. More clearly.**

WebGrapple Sentinel is a PHP static analysis and code-quality toolkit. It uses local, deterministic analyzers. It does not include artificial-intelligence, machine-learning or AI-powered analysis.

This document describes only capabilities evidenced in the current source and release documentation. Publication status is governed by the [v1.0.7 release notes](../releases/release-notes-v1.0.7.md).

## Implemented analysis

| Capability | Status | Notes |
| --- | --- | --- |
| PHPStan static analysis | Implemented | Uses the bundled PHPStan executable and project or generated configuration. |
| PHP_CodeSniffer checks | Implemented | Reports coding-standard diagnostics, including PSR-12. |
| PHPCBF style corrections | Implemented | Scoped writes after a PHPCS preview; a selected sniff may apply multiple changes. |
| PhpMetrics complexity metrics | Implemented | Reports complexity and method counts when the tool completes. |
| Duplicate-code detection | Implemented | Heuristic local matching; not a clone-detection guarantee. |
| Custom textual rules | Implemented | Matches text in PHP source with workload limits. A match can occur in comments or strings. |
| Console reports | Implemented | Summaries and findings are printed during analysis. |
| HTML reports | Implemented | Written locally and opened manually; linked report destinations are rejected. |
| Whole-path analysis caching | Implemented | Cache entries are snapshots of the whole analyzed target. |

## Framework-specific analysis

Framework extension files are bundled for Laravel, Symfony, CodeIgniter, CakePHP, Laminas, and Yii 2. Framework analysis requires the analyzed project's own installed dependencies and any required bootstrap files. Coverage depends on project prerequisites and is pending independent verification.

Laravel-specific analysis requires `laravel/framework` in the target vendor directory and uses installed or locked version metadata. Bundled Larastan 2.11 covers Laravel 9.52.20+, 10.48.28+, and 11.41.3+ below 12. Other cases report an explicit standard-PHPStan fallback. Laravel 11 reached upstream security end of life on 12 March 2026, so treat it as a documented limitation.

## Experimental and unavailable capabilities

- Architecture analysis is experimental directory-level heuristic analysis.
- Security scanning is unavailable in this release.
- There is no AI, machine-learning, or generative analysis.

## Reports and output

Console output identifies the analyzer and available findings. HTML reports are generated locally under the report directory, and an additional copy can be requested with `--html-report`. Open the generated file manually. A completed scan can exit 0 even when it contains findings. Tool or report failures and incomplete scans exit 1. Invalid selectors or timeout values exit 2.

## Safety and trust boundary

PHPStan configuration, framework bootstrap files, Composer autoloaders, and PHP_CodeSniffer standards and plugins can execute project-controlled PHP during analysis or preview. Sentinel is not a sandbox. Analyze trusted projects only, and use appropriate isolation for untrusted code. Report writes reject symbolic links, linked intermediate directories, and hard-linked destinations, but these filesystem checks are best-effort and not race-free against an active attacker.

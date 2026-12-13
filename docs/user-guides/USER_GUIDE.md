# Use WebGrapple Sentinel in an existing PHP project

**See your code. More clearly.**

WebGrapple Sentinel (short name: Sentinel) is a PHP static analysis and code-quality toolkit. It uses local analyzers and does not include artificial-intelligence, machine-learning or AI-powered analysis. Website: [https://webgrapple.com](https://webgrapple.com)

After [verifying the release PHAR](GLOBAL_INSTALLATION.md), open a shell at the root of a trusted project. Replace `/path/to/tools/sentinel.phar` with the path to your verified PHAR. Choose a PHP file and source directory that exist in your application. Running the PHAR does not require Composer, Box, private repository access or administrator privileges. The analyzed project may or may not use Composer; framework-specific analysis may require that project's own installed dependencies.

```sh
php /path/to/tools/sentinel.phar analyze src/Example.php --no-cache
php /path/to/tools/sentinel.phar analyze src --ignore='src/generated/*' --no-cache
```

The `--ignore` example excludes matching paths from the coding-standard check. Relative patterns are resolved from one documented root: the nearest directory containing `composer.json`; otherwise the current working directory when the target is inside it; otherwise the analyzed directory (or the single file's directory). PHPCS analysis, discovery, preview and writes use the same normalization. Literal leading dots in hidden directory names are preserved: `.generated/*` and `./.generated/*` both exclude a `.generated` directory in analysis and auto-fix. Analyzer scope still depends on the analyzer and its configuration. Console output identifies the tool and shows available findings with filenames, lines, and messages. Open the generated HTML file manually using the printed path. Use `--html-report=/path/to/report.html` to request a second copy and keep its companion `report.css` beside it. The compatibility option `--no-open` remains accepted. Report destinations that traverse symbolic links or hard-linked destination files are rejected. `--timeout` accepts whole seconds from 1 to 3600; invalid values fail before analysis or writes.

| Tool | Result |
| --- | --- |
| PHPStan | PHP static-analysis findings |
| PHP_CodeSniffer | Coding-standard diagnostics |
| PhpMetrics | Code complexity and method counts where supported |
| Duplicate detection | Heuristic matches for duplicated source |
| Custom rules | Text matches from the project ruleset |
| Architecture | Experimental heuristic analysis for directories |
| Security | Unavailable in this release |

Use exit 0 to mean the requested analysis completed. A completed scan may contain findings. Exit 1 indicates that a tool or report failed or that analysis was incomplete. Symfony Console can also reject invalid command usage before analysis begins. With `--cache-only`, missing entries make the result incomplete. Optional custom rules, architecture, and security cannot be requested in cache-only mode. `--no-cache` disables Sentinel analyzer cache access. Analyzer-specific storage may still be used. Cache reuse is bypassed for custom PHPCS standards, PHPStan project configuration, framework-specific PHPStan runs, and PHPStan runs with an installed project vendor directory.

## Preview and apply style fixes

```sh
php /path/to/tools/sentinel.phar autofix src --dry-run --risk-level=low --ignore='src/generated/*'
php /path/to/tools/sentinel.phar autofix src --risk-level=low --ignore='src/generated/*'
git diff
```

Auto-fix accepts a file or directory and uses bundled coding standards such as PSR12. Select one of `--risk-level=low|medium|high`, `--categories`, `--interactive`, or `--show-categories`. Categories include formatting, brackets_braces, naming, and structure. A selected sniff can apply several corrections across eligible files. `--dry-run` invokes PHPCS only. `--force` bypasses confirmations. Exit 0 covers a completed preview, successful selected fixes, no eligible changes, or a declined operation. Exit 1 includes failed discovery, partial fixes, output-limit failures and tool failure. Invalid selectors, standards or timeout values exit 2. If PHP_CodeSniffer exceeds its output limit after partial writes, Sentinel reports the changed files and returns a controlled failure instead of a fatal shutdown. Review the Git diff after applying fixes and run your project tests. After a failed write, inspect any partial changes before retrying.

## Project configuration and trust

For ordinary packaged analysis, keep your application's Composer dependencies as they are. Framework integrations may require a matching application framework version, bootstrap files, and project dependencies already installed. Laravel-specific analysis requires `laravel/framework` to be installed in the analyzed project and is limited to the Larastan 2.x range 9.52.20+, 10.48.28+ or 11.41.3+ below 12; otherwise Sentinel reports standard PHPStan fallback. Review any reported fallback or analyzer error. PHPStan configuration, framework bootstrap files, Composer autoloaders, and PHP_CodeSniffer standards and plugins can execute project-controlled PHP during analysis or a preview. Sentinel is not a sandbox. Avoid exposing sensitive credentials when analyzing untrusted projects and use appropriate isolation.

## Custom rule example

Create `.sentinel/custom-rules.json` at the project root.

```json
{
  "review-debug-marker": {
    "type": "regex",
    "pattern": "/TODO_DEBUG/",
    "severity": "warning",
    "message": "Remove the temporary debug marker before review."
  }
}
```

```sh
php /path/to/tools/sentinel.phar analyze src/Example.php --custom-rules --no-cache
php /path/to/tools/sentinel.phar analyze src --custom-rules --no-cache
```

A PHP comment containing `TODO_DEBUG` produces a finding. The same text can match in strings because rules use textual matching. Invalid rules or workload limit exhaustion fail the scan. Use `--help` with `analyze`, `autofix`, `cache`, or `custom-rules` for the installed version's options.

## Troubleshooting

| Symptom | Recovery |
| --- | --- |
| PHP version or extension error | Switch to a supported PHP CLI, enable the named extension, then rerun the version check. |
| Checksum failure | Stop and download the matching versioned assets again. |
| Invalid analysis path | Run from the project root and check the file exists and is readable. Quote paths with spaces. |
| Analyzer failure | Read the named analyzer's diagnostic, correct its trusted configuration or prerequisites, and rerun. |
| Report write failure | Use a writable project or report directory and rerun. |
| Invalid custom rules | Correct the named JSON file or rule and retry. |
| Cache error or miss | Run a fresh scan with `--no-cache`. Recheck the project cache permissions before enabling caching. |
| Partial auto-fix | Review `git diff`, address the remaining violation or restore only the changes you choose, then preview again. |

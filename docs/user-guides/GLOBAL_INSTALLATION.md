# Install WebGrapple Sentinel v1.0.7

> **Publication status:** v1.0.7 is not publicly available. Publication is blocked by unresolved advisories in Sentinel's bundled PHPStan executable dependency graph, weak SHA-1 integrity in the nested PHPStan archive, pending nested third-party attribution review, pending security-patched PHP runtime acceptance, pending framework and platform verification, the absence of a clean committed release build, and missing owner publication approval. No v1.0.7 candidate is approved for installation. These instructions apply only after the owner publishes a manifest-verified release.

Use the verified PHAR from the official versioned release in the [WebGrapple Sentinel releases repository](https://github.com/abdulbaquee/sentinel-ai-releases). Repository names are unchanged. These steps apply once the approved v1.0.7 release is published. Stop if that version is absent, if any asset is missing, or if the assets come from different release pages.

1. Run `php -v` and confirm CLI PHP 8.2.x or 8.3.x. Run `php -m` and check for DOM, filter, iconv, intl, json, PDO, Phar, session, SimpleXML, tokenizer, and XMLWriter. Run `php -r 'exit(function_exists("proc_open") ? 0 : 1);'` and check for exit 0. If anything is missing, install or enable it through the supported PHP distribution and repeat the checks. PHP 8.2 security support ends on 31 December 2026; PHP 8.3 security support ends on 31 December 2027. Prefer the newest supported PHP CLI that passes these checks.
2. Open the v1.0.7 release page from the releases repository. Download `sentinel.phar`, `SHA256SUMS`, `LICENSE`, and `RELEASE-NOTES.md` into one directory you control.
3. Verify each SHA-256 against the corresponding line in `SHA256SUMS`. In a shell with PHP CLI, run the following from the download directory.

```sh
php -r 'foreach (["sentinel.phar", "LICENSE", "RELEASE-NOTES.md"] as $file) { $hash = hash_file("sha256", $file); if ($hash === false) { exit(1); } echo $hash, "  ", $file, PHP_EOL; }'
```

The output must contain three lines, each with 64 lowercase hexadecimal characters followed by the expected filename. Every digest must match its manifest entry. Stop if there is any mismatch, unexpected entry, duplicate entry, absent file, or read error. Discard that download and retrieve the complete matching asset set from the official versioned release. SHA-256 proves equality with the obtained manifest. It does not authenticate the publisher. A substituted artifact and substituted manifest can agree.

4. Move the verified PHAR to a persistent directory you control, such as a `tools` directory in your home directory. Keep the manifest and license for reference. Check the packaged version.

```sh
php /path/to/tools/sentinel.phar --version
```

Expect `WebGrapple Sentinel 1.0.7`. Stop if the command fails or reports another version. Running the PHAR does not require Composer, Box, private repository access or administrator privileges. Proceed to the [project integration guide](USER_GUIDE.md) for a first scan.

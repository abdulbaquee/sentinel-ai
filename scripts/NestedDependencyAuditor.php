<?php

declare(strict_types=1);

namespace Sentinel\Release;

use Composer\Semver\Semver;
use DateTimeImmutable;
use Phar;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

/**
 * Audits dependencies bundled inside an executable archive.
 *
 * The nested archive is opened as a PHAR only. Its stub is never executed and
 * installed.php is parsed as text, never included or unserialized.
 */
final class NestedDependencyAuditor
{
    public const SCHEMA = 'sentinel-nested-audit-v2';
    public const MAX_EVIDENCE_AGE_SECONDS = 86400;
    public const MAX_FUTURE_SKEW_SECONDS = 300;
    public const UTC_FORMAT = 'Y-m-d\TH:i:s\Z';
    public const SIGNATURE_DIGEST_LENGTHS = [
        'SHA-256' => 64,
        'SHA-512' => 128,
    ];
    public const ADVISORY_ENDPOINT = 'https://packagist.org/api/security-advisories/';

    /**
     * @param callable(list<string>): string $fetchAdvisories
     * @return array<string, mixed>
     */
    public function audit(string $outerPath, callable $fetchAdvisories): array
    {
        if (is_link($outerPath) || !is_file($outerPath)) {
            throw new RuntimeException('Outer PHAR must be a regular file.');
        }
        $outerHash = hash_file('sha256', $outerPath);
        if ($outerHash === false) {
            throw new RuntimeException('Unable to hash the outer PHAR.');
        }

        $outer = new Phar($outerPath);
        $nestedEntry = 'vendor/phpstan/phpstan/phpstan.phar';
        if (!isset($outer[$nestedEntry]) || !$outer[$nestedEntry]->isFile()) {
            throw new RuntimeException('Bundled PHPStan executable is missing.');
        }

        $tempDir = sys_get_temp_dir() . '/sentinel-nested-audit-' . bin2hex(random_bytes(12));
        if (!mkdir($tempDir, 0700)) {
            throw new RuntimeException('Unable to create a private audit directory.');
        }
        $nestedPath = $tempDir . '/phpstan.phar';

        try {
            $content = $outer[$nestedEntry]->getContent();
            if (file_put_contents($nestedPath, $content) !== strlen($content)) {
                throw new RuntimeException('Unable to extract the nested executable for inspection.');
            }
            unset($content);

            $nestedHash = hash_file('sha256', $nestedPath);
            if ($nestedHash === false) {
                throw new RuntimeException('Unable to hash the nested executable.');
            }

            $nested = new Phar($nestedPath);
            $signature = $nested->getSignature();
            if (!is_array($signature) || !isset($signature['hash_type'], $signature['hash'])) {
                throw new RuntimeException('Nested executable has no readable integrity signature.');
            }
            $strongSignature = in_array($signature['hash_type'], ['SHA-256', 'SHA-512'], true);

            $packages = $this->inventory($nested);
            $firstPackage = reset($packages);
            $metadataOnlyCount = is_array($firstPackage) ? (int) ($firstPackage['metadata_only_count'] ?? 0) : 0;
            $advisories = $this->resolveAdvisories($packages, $fetchAdvisories($this->packageNames($packages)));

            $noticePresent = [];
            $noticeMissing = [];
            foreach ($packages as $package => $details) {
                if ($details['notice']) {
                    $noticePresent[] = $package;
                } else {
                    $noticeMissing[] = $package;
                }
            }

            return [
                'schema' => self::SCHEMA,
                'outer_artifact_sha256' => $outerHash,
                'nested_artifact' => $nestedEntry,
                'nested_artifact_sha256' => $nestedHash,
                'nested_signature' => [
                    'hash_type' => $signature['hash_type'],
                    'hash' => $signature['hash'],
                    'strong' => $strongSignature,
                ],
                'packages' => array_map(static fn (array $details): string => $details['version'], $packages),
                'package_count' => count($packages),
                'metadata_only_count' => $metadataOnlyCount,
                'unversioned_non_executable' => $this->unversionedNonExecutable($packages),
                'notice_present' => $noticePresent,
                'notice_missing' => $noticeMissing,
                'unresolved_advisories' => $advisories,
                'audit_source' => self::ADVISORY_ENDPOINT,
                'audited_at_utc' => gmdate(self::UTC_FORMAT),
                'audit_result' => $advisories === [] ? 'pass' : 'fail',
            ];
        } finally {
            $this->removeDirectory($tempDir);
        }
    }

    /**
     * @param array<string, mixed> $evidence
     */
    public static function validateEvidence(
        array $evidence,
        ?string $expectedOuterHash = null,
        bool $requireFresh = true,
        ?int $now = null
    ): void {
        if (($evidence['schema'] ?? null) !== self::SCHEMA) {
            throw new RuntimeException('Nested audit evidence schema is missing or unsupported.');
        }
        foreach (['outer_artifact_sha256', 'nested_artifact_sha256'] as $key) {
            if (!self::isHash($evidence[$key] ?? null)) {
                throw new RuntimeException('Nested audit evidence has an invalid artifact digest.');
            }
        }
        if ($expectedOuterHash !== null && !hash_equals($expectedOuterHash, $evidence['outer_artifact_sha256'])) {
            throw new RuntimeException('Nested audit evidence is bound to a different executable digest.');
        }
        if (($evidence['nested_artifact'] ?? null) !== 'vendor/phpstan/phpstan/phpstan.phar') {
            throw new RuntimeException('Nested audit evidence identifies the wrong archive.');
        }

        $signature = $evidence['nested_signature'] ?? null;
        if (
            !is_array($signature)
            || !is_string($signature['hash_type'] ?? null)
            || !is_string($signature['hash'] ?? null)
            || !is_bool($signature['strong'] ?? null)
        ) {
            throw new RuntimeException('Nested audit evidence has incomplete signature information.');
        }
        $hashType = $signature['hash_type'];
        if ($hashType === 'SHA-1') {
            throw new RuntimeException('Nested archive integrity uses a weak signature algorithm.');
        }
        $expectedLength = self::SIGNATURE_DIGEST_LENGTHS[$hashType] ?? null;
        if ($expectedLength === null) {
            throw new RuntimeException('Nested archive integrity algorithm is not approved.');
        }
        if (preg_match('/^[a-fA-F0-9]{' . $expectedLength . '}$/D', $signature['hash']) !== 1) {
            throw new RuntimeException('Nested archive signature digest has an invalid format or length.');
        }
        if ($signature['strong'] !== true) {
            throw new RuntimeException('Nested archive strength classification contradicts its algorithm.');
        }

        $packages = $evidence['packages'] ?? null;
        if (!is_array($packages) || $packages === []) {
            throw new RuntimeException('Nested audit evidence has no package inventory.');
        }
        foreach ($packages as $package => $version) {
            if (!is_string($package) || preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~', $package) !== 1) {
                throw new RuntimeException('Nested audit evidence contains an invalid package name.');
            }
            if (!is_string($version) || $version === '') {
                throw new RuntimeException('Nested audit evidence contains an invalid package version.');
            }
        }
        if (($evidence['package_count'] ?? null) !== count($packages)) {
            throw new RuntimeException('Nested audit package count is inconsistent.');
        }
        if (!is_int($evidence['metadata_only_count'] ?? null) || $evidence['metadata_only_count'] < 0) {
            throw new RuntimeException('Nested audit metadata-only count is invalid.');
        }

        foreach (['unversioned_non_executable', 'notice_present', 'notice_missing'] as $key) {
            if (!is_array($evidence[$key] ?? null) || !array_is_list($evidence[$key])) {
                throw new RuntimeException('Nested audit evidence has an invalid ' . $key . ' list.');
            }
            foreach ($evidence[$key] as $entry) {
                if (!is_string($entry)) {
                    throw new RuntimeException('Nested audit evidence has a non-string ' . $key . ' entry.');
                }
            }
        }
        if (!is_array($evidence['unresolved_advisories'] ?? null) || !array_is_list($evidence['unresolved_advisories'])) {
            throw new RuntimeException('Nested audit evidence has an invalid advisory list.');
        }

        $noticePresent = $evidence['notice_present'];
        $noticeMissing = $evidence['notice_missing'];
        if (array_intersect($noticePresent, $noticeMissing) !== []) {
            throw new RuntimeException('Nested notice evidence contains contradictory entries.');
        }
        $noticeNames = array_merge($noticePresent, $noticeMissing);
        sort($noticeNames);
        $packageNames = array_keys($packages);
        sort($packageNames);
        if ($noticeNames !== $packageNames) {
            throw new RuntimeException('Nested notice evidence does not cover the package inventory.');
        }
        foreach ($evidence['unversioned_non_executable'] as $package) {
            if (!isset($packages[$package])) {
                throw new RuntimeException('Nested unversioned evidence names an uninventoried package.');
            }
        }

        $advisoryPackages = [];
        foreach ($evidence['unresolved_advisories'] as $advisory) {
            if (
                !is_array($advisory)
                || !is_string($advisory['package'] ?? null)
                || !is_string($advisory['version'] ?? null)
                || !is_string($advisory['affected_versions'] ?? null)
                || !is_string($advisory['advisory'] ?? null)
                || !is_string($advisory['link'] ?? null)
            ) {
                throw new RuntimeException('Nested audit evidence contains an incomplete advisory entry.');
            }
            if (!isset($packages[$advisory['package']])) {
                throw new RuntimeException('Nested advisory refers to an uninventoried package.');
            }
            $advisoryPackages[$advisory['package']] = true;
        }

        $expectedResult = $evidence['unresolved_advisories'] === [] ? 'pass' : 'fail';
        if (($evidence['audit_result'] ?? null) !== $expectedResult) {
            throw new RuntimeException('Nested audit result contradicts its advisory list.');
        }
        if ($evidence['unresolved_advisories'] !== []) {
            throw new RuntimeException('Nested audit evidence contains unresolved advisories.');
        }
        if (($evidence['audit_source'] ?? null) !== self::ADVISORY_ENDPOINT) {
            throw new RuntimeException('Nested audit source is not the authoritative advisory endpoint.');
        }

        $timestamp = $evidence['audited_at_utc'] ?? null;
        if (!is_string($timestamp)) {
            throw new RuntimeException('Nested audit timestamp is missing.');
        }
        self::validateUtcTimestamp($timestamp, $requireFresh, $now);
    }

    /**
     * Validate the canonical absolute UTC timestamp used by build evidence.
     */
    public static function validateUtcTimestamp(string $timestamp, bool $requireFresh = true, ?int $now = null): int
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/D', $timestamp) !== 1) {
            throw new RuntimeException('Timestamp must use the absolute UTC YYYY-MM-DDTHH:MM:SSZ format.');
        }

        $parsed = DateTimeImmutable::createFromFormat(
            '!' . self::UTC_FORMAT,
            $timestamp,
            new \DateTimeZone('UTC')
        );
        $errors = DateTimeImmutable::getLastErrors();
        if (
            $parsed === false
            || (is_array($errors) && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))
            || $parsed->format(self::UTC_FORMAT) !== $timestamp
        ) {
            throw new RuntimeException('Timestamp is not a valid absolute UTC calendar value.');
        }

        $now ??= time();
        $age = $now - $parsed->getTimestamp();
        if ($age < -self::MAX_FUTURE_SKEW_SECONDS) {
            throw new RuntimeException('Timestamp is in the future.');
        }
        if ($requireFresh && $age > self::MAX_EVIDENCE_AGE_SECONDS) {
            throw new RuntimeException('Timestamp is stale.');
        }

        return $parsed->getTimestamp();
    }

    /**
     * @param array<string, array{version: string, notice: bool, executable: bool}> $packages
     */
    private function resolveAdvisories(array $packages, string $raw): array
    {
        try {
            $data = json_decode($raw, false, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException $error) {
            throw new RuntimeException('Advisory response is not valid JSON; nested audit fails closed.');
        }
        if (
            !$data instanceof \stdClass
            || !property_exists($data, 'advisories')
            || !$data->advisories instanceof \stdClass
        ) {
            throw new RuntimeException(
                'Advisory response envelope is invalid or its advisories value is not an object; '
                . 'nested audit fails closed.'
            );
        }

        $this->ensureSemver();
        $unresolved = [];

        foreach (get_object_vars($data->advisories) as $package => $advisories) {
            if (!isset($packages[$package])) {
                throw new RuntimeException('Advisory response contains an uninventoried package.');
            }
            if (!is_array($advisories)) {
                throw new RuntimeException('Advisory response contains a null, object-shaped or malformed advisory list.');
            }
            foreach ($advisories as $advisory) {
                if (!$advisory instanceof \stdClass) {
                    throw new RuntimeException('Advisory response contains a malformed advisory entry.');
                }
                $advisoryId = $advisory->advisoryId ?? null;
                $affectedVersions = $advisory->affectedVersions ?? null;
                if (
                    !is_string($advisoryId)
                    || $advisoryId === ''
                    || !is_string($affectedVersions)
                    || $affectedVersions === ''
                ) {
                    throw new RuntimeException('Advisory response contains a malformed advisory entry.');
                }
                foreach (['title', 'link', 'remoteId', 'packageName', 'source', 'reportedAt', 'composerRepository'] as $optional) {
                    if (property_exists($advisory, $optional) && !is_string($advisory->{$optional})) {
                        throw new RuntimeException('Advisory response contains a malformed optional string field.');
                    }
                }
                if (property_exists($advisory, 'cve') && $advisory->cve !== null && !is_string($advisory->cve)) {
                    throw new RuntimeException('Advisory response contains an invalid CVE field type.');
                }
                if (property_exists($advisory, 'severity') && $advisory->severity !== null) {
                    if (!is_string($advisory->severity)) {
                        throw new RuntimeException('Advisory response contains an invalid severity field type.');
                    }
                    if (!in_array($advisory->severity, ['low', 'medium', 'high', 'critical', 'unknown'], true)) {
                        throw new RuntimeException('Advisory response contains an unrecognized severity value.');
                    }
                }
                if (property_exists($advisory, 'sources')) {
                    if (!is_array($advisory->sources)) {
                        throw new RuntimeException('Advisory response contains an invalid sources field.');
                    }
                    foreach ($advisory->sources as $source) {
                        if (
                            !$source instanceof \stdClass
                            || !is_string($source->name ?? null)
                            || (property_exists($source, 'remoteId') && !is_string($source->remoteId))
                        ) {
                            throw new RuntimeException('Advisory response contains a malformed source entry.');
                        }
                    }
                }

                $version = $packages[$package]['version'];
                if (str_starts_with($version, 'dev-')) {
                    throw new RuntimeException(
                        'Advisory exists for an immutable development dependency that cannot be range-evaluated: '
                        . $package
                    );
                }
                try {
                    $affected = Semver::satisfies($version, $affectedVersions);
                } catch (Throwable $error) {
                    throw new RuntimeException('Unable to evaluate an advisory range: ' . $error->getMessage());
                }
                if ($affected) {
                    $unresolved[] = [
                        'package' => $package,
                        'version' => $version,
                        'advisory' => $advisoryId,
                        'cve' => (string) ($advisory->cve ?? ''),
                        'title' => (string) ($advisory->title ?? ''),
                        'affected_versions' => $affectedVersions,
                        'link' => (string) ($advisory->link ?? ''),
                    ];
                }
            }
        }

        return $unresolved;
    }

    /**
     * @return array<string, array{version: string, notice: bool, executable: bool, metadata_only_count: int}>
     */
    private function inventory(Phar $nested): array
    {
        if (!isset($nested['vendor/composer/installed.php'])) {
            throw new RuntimeException('Nested dependency metadata is missing.');
        }
        $installedSource = $nested['vendor/composer/installed.php']->getContent();
        preg_match_all(
            "/'([^']+)' => array\\(\\s*'pretty_version' => '([^']+)',\\s*'version' => '([^']+)',\\s*'reference' => '([^']+)'.*?'dev_requirement' => (?:true|false),/s",
            $installedSource,
            $matches,
            PREG_SET_ORDER
        );

        $metadata = [];
        foreach ($matches as $match) {
            $name = $match[1];
            if (preg_match('~^[a-z0-9_.-]+/[a-z0-9_.-]+$~', $name) !== 1) {
                continue;
            }
            $version = ltrim($match[2], 'v');
            if (preg_match('/^\d+(?:\.\d+){0,3}/', $version) !== 1 && !str_starts_with($version, 'dev-')) {
                continue;
            }
            if (str_starts_with($version, 'dev-')) {
                if (preg_match('/^[a-f0-9]{40}$/', $match[4]) !== 1) {
                    continue;
                }
                $version .= '@' . $match[4];
            }
            $metadata[$name] = $version;
        }
        if ($metadata === []) {
            throw new RuntimeException('Unable to establish the nested dependency inventory.');
        }

        $packages = [];
        $unknown = [];
        $root = 'phar://' . realpath($nested->getPath()) . '/';
        foreach (new RecursiveIteratorIterator($nested) as $entry) {
            $path = substr($entry->getPathname(), strlen($root));
            if (preg_match('~^vendor/([^/]+)/([^/]+)/~', $path, $dirMatch) !== 1) {
                continue;
            }
            $package = $dirMatch[1] . '/' . $dirMatch[2];
            if (!isset($metadata[$package])) {
                $unknown[$package] = true;
                continue;
            }
            $packages[$package] ??= [
                'version' => $metadata[$package],
                'notice' => false,
                'executable' => false,
            ];
            if (str_ends_with(strtolower($path), '.php')) {
                $packages[$package]['executable'] = true;
            }
            if (preg_match('/^(?:licen[cs]e|copying|copyright|notice)(?:[._ -].*)?$/i', basename($path))) {
                $packages[$package]['notice'] = true;
            }
        }
        if ($unknown !== []) {
            throw new RuntimeException('Unidentified executable dependencies: ' . implode(', ', array_keys($unknown)));
        }
        if ($packages === []) {
            throw new RuntimeException('No shipped nested dependencies were identified.');
        }
        ksort($packages);

        $metadataOnly = count(array_diff_key($metadata, $packages));
        foreach ($packages as &$details) {
            $details['metadata_only_count'] = $metadataOnly;
        }
        unset($details);

        return $packages;
    }

    /**
     * @param array<string, array{version: string, notice: bool, executable: bool}> $packages
     * @return list<string>
     */
    private function packageNames(array $packages): array
    {
        return array_keys($packages);
    }

    /**
     * @param array<string, array{version: string, notice: bool, executable: bool}> $packages
     * @return list<string>
     */
    private function unversionedNonExecutable(array $packages): array
    {
        $names = [];
        foreach ($packages as $package => $details) {
            if (str_starts_with($details['version'], 'dev-') && !$details['executable']) {
                $names[] = $package;
            }
        }
        return $names;
    }

    private function ensureSemver(): void
    {
        if (class_exists(Semver::class)) {
            return;
        }
        $base = dirname(__DIR__) . '/tools/box/vendor/composer/semver/src';
        if (!is_dir($base)) {
            throw new RuntimeException('Composer semver support is unavailable.');
        }
        spl_autoload_register(static function (string $class) use ($base): void {
            $prefix = 'Composer\\Semver\\';
            if (!str_starts_with($class, $prefix)) {
                return;
            }
            $file = $base . '/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require_once $file;
            }
        });
        if (!class_exists(Semver::class)) {
            throw new RuntimeException('Composer semver support is unavailable.');
        }
    }

    private static function isHash(mixed $value): bool
    {
        return is_string($value) && preg_match('/^[a-f0-9]{64}$/', $value) === 1;
    }

    private function removeDirectory(string $directory): void
    {
        if (is_link($directory) || !is_dir($directory)) {
            if (is_link($directory)) {
                @unlink($directory);
            }
            return;
        }
        foreach (array_diff(scandir($directory) ?: [], ['.', '..']) as $entry) {
            $path = $directory . '/' . $entry;
            if (is_link($path) || is_file($path)) {
                @unlink($path);
            } elseif (is_dir($path)) {
                $this->removeDirectory($path);
            }
        }
        @rmdir($directory);
    }
}

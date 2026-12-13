<?php

namespace Tests\Utils;

use PHPUnit\Framework\TestCase;
use Sentinel\Utils\FileCacheManager;

class FileCacheManagerTest extends TestCase
{
    private string $testProjectRoot;
    private FileCacheManager $cacheManager;

    protected function setUp(): void
    {
        $this->testProjectRoot = sys_get_temp_dir() . '/sentinel-test-' . uniqid();
        mkdir($this->testProjectRoot, 0755, true);
        
        // Create a test PHP file
        $testFile = $this->testProjectRoot . '/src/test.php';
        mkdir(dirname($testFile), 0755, true);
        file_put_contents($testFile, '<?php echo "test";');
        
        $this->cacheManager = new FileCacheManager($this->testProjectRoot);
    }

    protected function tearDown(): void
    {
        // Clean up test directory
        $this->removeDirectory($this->testProjectRoot);
    }

    public function testCacheDirectoryCreation(): void
    {
        $this->assertDirectoryExists($this->cacheManager->getCacheDir());
        $this->assertTrue($this->cacheManager->isCacheEnabled());
    }

    public function testStoreAndRetrieveResults(): void
    {
        $tool = 'phpcs';
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];

        $this->cacheManager->storeResults($tool, $path, $results);
        
        $cachedResults = $this->cacheManager->getCachedResults($tool, $path);
        
        $this->assertNotNull($cachedResults);
        $this->assertEquals($results, $cachedResults['results']);
        $this->assertEquals($tool, $cachedResults['tool']);
        $this->assertEquals($path, $cachedResults['path']);
    }

    public function testCacheInvalidationOnFileChange(): void
    {
        $tool = 'phpcs';
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];

        $this->cacheManager->storeResults($tool, $path, $results);
        
        // Initially cache should be valid
        $this->assertTrue($this->cacheManager->isCacheValid($tool, $path));
        
        // Modify the test file
        file_put_contents($this->testProjectRoot . '/src/test.php', '<?php echo "modified";');
        
        // Cache should now be invalid
        $this->assertFalse($this->cacheManager->isCacheValid($tool, $path));
    }

    public function testGetChangedFiles(): void
    {
        
        $path = 'src';
        
        // Store initial cache
        $this->cacheManager->storeResults('phpcs', $path, ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []]);
        
        // Get changed files (should be empty initially)
        $changedFiles = $this->cacheManager->getChangedFiles($path);
        $this->assertEmpty($changedFiles);
        
        // Modify the test file
        file_put_contents($this->testProjectRoot . '/src/test.php', '<?php echo "modified";');
        
        // Get changed files (should now include the modified file)
        $changedFiles = $this->cacheManager->getChangedFiles($path);
        $this->assertContains('src/test.php', $changedFiles);
    }

    public function testClearCache(): void
    {
        $tool = 'phpcs';
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];

        $this->cacheManager->storeResults($tool, $path, $results);
        
        // Verify cache exists
        $this->assertNotNull($this->cacheManager->getCachedResults($tool, $path));
        
        // Clear cache
        $this->cacheManager->clearCache();
        
        // Verify cache is cleared
        $this->assertNull($this->cacheManager->getCachedResults($tool, $path));
    }

    public function testGetCacheStats(): void
    {
        $tool = 'phpcs';
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];

        $this->cacheManager->storeResults($tool, $path, $results);
        
        $stats = $this->cacheManager->getCacheStats();
        
        $this->assertArrayHasKey('total_cache_files', $stats);
        $this->assertArrayHasKey('total_cache_size', $stats);
        $this->assertArrayHasKey('cache_directory', $stats);
        $this->assertGreaterThan(0, $stats['total_cache_files']);
        $this->assertGreaterThan(0, $stats['total_cache_size']);
    }

    public function testCacheInvalidationOnCodingStandardChange(): void
    {
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];

        $this->cacheManager->storeResults('phpcs', $path, $results, ['standard' => 'PSR12']);

        $this->assertNotNull(
            $this->cacheManager->getCachedResults('phpcs', $path, ['standard' => 'PSR12'])
        );
        $this->assertNull(
            $this->cacheManager->getCachedResults('phpcs', $path, ['standard' => 'Squiz'])
        );
    }

    public function testFrameworkSelectionBypassesCache(): void
    {
        $path = 'src';
        $results = ['status' => 'success', 'issues' => 0, 'issueDetails' => []];

        $this->cacheManager->storeResults('phpstan', $path, $results, ['framework' => 'laravel']);

        $this->assertNull(
            $this->cacheManager->getCachedResults('phpstan', $path, ['framework' => 'laravel'])
        );
        $this->assertNull(
            $this->cacheManager->getCachedResults('phpstan', $path, ['framework' => 'symfony'])
        );
    }

    public function testCacheInvalidationOnConfigurationChange(): void
    {
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];
        $configFile = $this->testProjectRoot . '/config/phpcs.xml';
        mkdir(dirname($configFile), 0755, true);
        file_put_contents($configFile, '<ruleset><rule ref="PSR12"/></ruleset>');

        $this->cacheManager->storeResults('phpcs', $path, $results, ['standard' => 'PSR12']);
        $this->assertTrue($this->cacheManager->isCacheValid('phpcs', $path, ['standard' => 'PSR12']));

        file_put_contents($configFile, '<ruleset><rule ref="PSR1"/></ruleset>');

        $this->assertFalse($this->cacheManager->isCacheValid('phpcs', $path, ['standard' => 'PSR12']));
    }

    public function testCacheInvalidationOnDependencyLockChange(): void
    {
        $path = 'src';
        $results = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];
        $lockFile = $this->testProjectRoot . '/composer.lock';
        file_put_contents($lockFile, '{"packages":[]}');

        $this->cacheManager->storeResults('phpcs', $path, $results, ['standard' => 'PSR12']);
        $this->assertTrue($this->cacheManager->isCacheValid('phpcs', $path, ['standard' => 'PSR12']));

        file_put_contents($lockFile, '{"packages":[{"name":"example/package"}]}');

        $this->assertFalse($this->cacheManager->isCacheValid('phpcs', $path, ['standard' => 'PSR12']));
    }

    public function testFailedAnalyzerResultIsNeverServedFromCache(): void
    {
        $path = 'src';
        $failed = [
            'status' => 'failure',
            'errors' => 0,
            'warnings' => 0,
            'issues' => [],
            'error' => 'tool failed',
        ];

        $this->cacheManager->storeResults('phpcs', $path, $failed, ['standard' => 'PSR12']);

        $this->assertFalse($this->cacheManager->isCacheValid('phpcs', $path, ['standard' => 'PSR12']));
        $this->assertNull($this->cacheManager->getCachedResults('phpcs', $path, ['standard' => 'PSR12']));
    }

    public function testCustomStandardsAndProjectPhpStanIncludesBypassCache(): void
    {
        $root = $this->testProjectRoot;
        file_put_contents($root . '/composer.json', '{}');
        file_put_contents($root . '/phpstan.neon', "includes:\n    - shared.neon\n");
        file_put_contents($root . '/shared.neon', "parameters:\n    level: 6\n");
        file_put_contents($root . '/ruleset.xml', '<ruleset name="fixture"><rule ref="PSR12"/></ruleset>');
        $style = ['status' => 'success', 'errors' => 0, 'warnings' => 0, 'issues' => []];
        $static = ['status' => 'success', 'issues' => 0, 'issueDetails' => []];
        $options = ['standard' => $root . '/ruleset.xml'];
        $this->cacheManager->storeResults('phpcs', 'src', $style, $options);
        $this->cacheManager->storeResults('phpstan', 'src', $static);
        self::assertNull($this->cacheManager->getCachedResults('phpcs', 'src', $options));
        self::assertNull($this->cacheManager->getCachedResults('phpstan', 'src'));
    }

    public function testMalformedCachedEntryIsRejected(): void
    {
        $this->cacheManager->storeResults('phpcs', 'src', [
            'status' => 'success',
            'errors' => 0,
            'warnings' => 0,
            'issues' => [],
        ]);

        $files = glob($this->cacheManager->getCacheDir() . '/v3-phpcs_*.json') ?: [];
        $this->assertCount(1, $files);
        file_put_contents($files[0], '{"cache_version":3,"tool":"phpcs"');

        $this->assertNull($this->cacheManager->getCachedResults('phpcs', 'src'));
        $this->assertFalse($this->cacheManager->isCacheValid('phpcs', 'src'));
    }

    public function testCacheWritesAreAtomicAndPrivate(): void
    {
        $this->cacheManager->storeResults('phpcs', 'src', [
            'status' => 'success',
            'errors' => 0,
            'warnings' => 0,
            'issues' => [],
        ]);

        $files = glob($this->cacheManager->getCacheDir() . '/v3-*.json') ?: [];
        $this->assertNotEmpty($files);
        foreach ($files as $file) {
            $this->assertSame(0600, fileperms($file) & 0777, 'Cache entries must be private.');
        }
        $this->assertSame(
            [],
            glob($this->cacheManager->getCacheDir() . '/.sentinel-write-*') ?: [],
            'Atomic writes must not leave staging files behind.'
        );
    }

    private function removeDirectory(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        
        $files = array_diff(scandir($dir), ['.', '..']);
        foreach ($files as $file) {
            $path = $dir . '/' . $file;
            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                unlink($path);
            }
        }
        
        rmdir($dir);
    }
}

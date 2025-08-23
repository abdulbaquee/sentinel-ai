<?php

declare(strict_types=1);

namespace Sentinel\Support;

use Symfony\Component\Finder\Finder;

class FileFinder
{
    private string $rootPath;

    /**
     * @param string $rootPath The absolute path to the project's root.
     */
    public function __construct(string $rootPath)
    {
        $this->rootPath = $rootPath;
    }

    /**
     * Finds all relevant PHP files for analysis.
     *
     * @return \IteratorAggregate<string, \SplFileInfo>
     */
    public function findPhpFiles(): \IteratorAggregate
    {
        $finder = new Finder();

        $finder
            ->files()
            ->in($this->rootPath)
            ->name('*.php')
            // This is the crucial part that fixes the performance bug
            ->exclude([
                'vendor',
                'var',
                'node_modules',
                'public/build',
                'storage', // Common in Laravel
                'cache',
                'tmp',
                'temp',
                'build',
                'dist',
                'coverage',
                '.phpunit.cache',
                '.git'
            ])
            ->ignoreVCS(true)
            ->ignoreDotFiles(true);

        return $finder;
    }

    /**
     * Gets an array of file paths for tools that need a list of files.
     *
     * @return array<string>
     */
    public function getPhpFilePaths(): array
    {
        $finder = $this->findPhpFiles();
        return array_keys(iterator_to_array($finder->getIterator()));
    }

    /**
     * Gets the count of PHP files found.
     *
     * @return int
     */
    public function getPhpFileCount(): int
    {
        $finder = $this->findPhpFiles();
        return iterator_count($finder->getIterator());
    }
}

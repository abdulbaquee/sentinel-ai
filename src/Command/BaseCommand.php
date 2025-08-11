<?php

namespace Sentinel\Command;

use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;
use Sentinel\Utils\CommonCommandOptionsTrait;
use Sentinel\Utils\JsonUtilsTrait;
use Sentinel\Utils\ProjectRootTrait;
use Sentinel\Utils\InputOptionsTrait;
use Sentinel\Utils\Container;
use Sentinel\Utils\ServiceProvider;

abstract class BaseCommand extends Command
{
    use CommonCommandOptionsTrait;
    use JsonUtilsTrait;
    use ProjectRootTrait;
    use InputOptionsTrait;

    protected Container $container;

    public function __construct(?Container $container = null)
    {
        parent::__construct();
        $this->projectRoot = $this->findProjectRoot();
        
        // Use provided container or create a new one
        $this->container = $container ?? ServiceProvider::getConfiguredContainer($this->projectRoot);
    }

    /**
     * Get a service from the container
     */
    protected function getService(string $serviceId): mixed
    {
        return $this->container->get($serviceId);
    }

    /**
     * Configure common options for all commands
     */
    protected function configureCommonOptions(): void
    {
        $this->addArgument('path', InputArgument::REQUIRED, 'The path to the directory or file to process.');
        $this->addCommonAnalysisOptions();
    }

    /**
     * Validate the input path and return the real path
     */
    protected function validatePath(InputInterface $input, SymfonyStyle $io): string|false
    {
        /** @var string $path */
        $path = $input->getArgument('path');
        $realpath = realpath($path);

        if ($realpath === false) {
            $io->error("The path '{$path}' does not exist or is not accessible.");
            return false;
        }

        return $realpath;
    }

    /**
     * Get common options from input
     */
    protected function getCommonOptions(InputInterface $input): array
    {
        return $this->extractCommonOptions($input);
    }

    /**
     * Display common configuration information
     */
    protected function displayConfiguration(SymfonyStyle $io, string $realpath, array $options, string $mode = ''): void
    {
        $io->comment('Configuration:');
        /** @var string $standard */
        $standard = $options['standard'];
        $io->text('  Standard: ' . $standard);
        $io->text('  Path: ' . $realpath);
        if ($options['ignore'] !== null) {
            /** @var string $ignore */
            $ignore = $options['ignore'];
            $io->text('  Ignore: ' . $ignore);
        }
        /** @var int $timeout */
        $timeout = $options['timeout'];
        $io->text('  Timeout: ' . $timeout . ' seconds');
        if ($mode !== '') {
            $io->text('  Mode: ' . $mode);
        }
    }
}

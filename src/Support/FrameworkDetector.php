<?php

declare(strict_types=1);

namespace Sentinel\Support;

class FrameworkDetector
{
    /**
     * Detects the framework of a given project directory.
     *
     * @param string $projectPath The root path of the project to analyze.
     * @return string|null The name of the framework ('laravel', 'symfony', etc.) or null if none detected.
     */
    public function detect(string $projectPath): ?string
    {
        $projectPath = rtrim($projectPath, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

        // Laravel
        if (is_file($projectPath . 'artisan') && is_dir($projectPath . 'bootstrap')) {
            return 'laravel';
        }

        // Symfony
        if (is_file($projectPath . 'bin/console') && is_dir($projectPath . 'config')) {
            return 'symfony';
        }

        // CodeIgniter 4
        if (is_file($projectPath . 'spark')) {
            return 'codeigniter';
        }

        // CakePHP
        if (is_file($projectPath . 'bin/cake') && is_dir($projectPath . 'config')) {
            return 'cakephp';
        }
        
        // Laminas
        if (is_file($projectPath . 'public/index.php') && is_dir($projectPath . 'config/autoload')) {
             if (strpos(file_get_contents($projectPath . 'composer.json'), 'laminas/laminas-mvc') !== false) {
                return 'laminas';
             }
        }

        // Yii 2
        if (is_file($projectPath . 'yii')) {
            return 'yii';
        }

        return null;
    }
}

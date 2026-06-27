<?php

/**
 * PHPUnit bootstrap.
 *
 * Loads the Composer autoloader, which provides both the plugin classes
 * (PSR-4 `WordPress\NvidiaAiProvider\`) and the PHP AI Client SDK (dev dependency).
 *
 * @package WordPress\NvidiaAiProvider
 */

declare(strict_types=1);

$autoload = dirname(__DIR__) . '/vendor/autoload.php';

if (!file_exists($autoload)) {
    fwrite(STDERR, "Composer dependencies are not installed. Run `composer install` first.\n");
    exit(1);
}

require $autoload;

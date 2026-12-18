<?php

declare(strict_types=1);

/**
 * Shared bootstrap for every entry point (web, worker, console).
 *
 * Usage:
 *   $config = require __DIR__ . '/bootstrap.php';
 *
 * @return \OptimAI\Support\Config
 */

use OptimAI\Support\Config;
use OptimAI\Support\Env;
use OptimAI\Support\ErrorHandler;

$root = __DIR__;

$autoload = $root . '/vendor/autoload.php';
if (!is_file($autoload)) {
    $message = "Composer dependencies are not installed. Run 'composer install' in {$root}.\n";
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $message);
    } else {
        http_response_code(500);
        header('Content-Type: text/plain; charset=utf-8');
        echo $message;
    }
    exit(1);
}

require $autoload;

Env::load($root);
date_default_timezone_set('UTC');

$config = Config::fromEnvironment();
ErrorHandler::register($config);

return $config;

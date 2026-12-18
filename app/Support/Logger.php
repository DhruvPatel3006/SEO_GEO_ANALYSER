<?php

declare(strict_types=1);

namespace OptimAI\Support;

use Monolog\Formatter\JsonFormatter;
use Monolog\Handler\StreamHandler;
use Monolog\Level;
use Monolog\Logger as MonologLogger;
use Psr\Log\LoggerInterface;

/**
 * Builds the process-wide Monolog logger with structured JSON output.
 */
final class Logger
{
    private const LEVELS = [
        'debug'     => Level::Debug,
        'info'      => Level::Info,
        'notice'    => Level::Notice,
        'warning'   => Level::Warning,
        'error'     => Level::Error,
        'critical'  => Level::Critical,
        'alert'     => Level::Alert,
        'emergency' => Level::Emergency,
    ];

    public static function make(Config $config): LoggerInterface
    {
        $path = $config->string('log.path');
        $dir = dirname($path);
        if (!is_dir($dir) && !mkdir($dir, 0770, true) && !is_dir($dir)) {
            throw new \RuntimeException("Cannot create log directory: {$dir}");
        }

        $level = self::LEVELS[strtolower($config->string('log.level'))] ?? Level::Info;
        $handler = new StreamHandler($path, $level);
        $handler->setFormatter(new JsonFormatter());

        $logger = new MonologLogger('optimai');
        $logger->pushHandler($handler);

        return $logger;
    }
}

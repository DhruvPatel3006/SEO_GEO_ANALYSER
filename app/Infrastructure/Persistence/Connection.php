<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Persistence;

use OptimAI\Support\Config;
use PDO;

/**
 * PDO factory configured for strict, exception-based MySQL access.
 */
final class Connection
{
    private static ?PDO $instance = null;

    public static function fromConfig(Config $config): PDO
    {
        return self::$instance ??= self::create($config);
    }

    public static function create(Config $config): PDO
    {
        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config->string('db.host'),
            $config->int('db.port'),
            $config->string('db.name'),
            $config->string('db.charset'),
        );

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];
        // rowCount() must report matched rows for lease/heartbeat updates that
        // may set the same value twice within one second.
        if (defined('PDO::MYSQL_ATTR_FOUND_ROWS')) {
            $options[PDO::MYSQL_ATTR_FOUND_ROWS] = true;
        }

        return new PDO($dsn, $config->string('db.user'), $config->string('db.pass'), $options);
    }

    public static function reset(): void
    {
        self::$instance = null;
    }
}

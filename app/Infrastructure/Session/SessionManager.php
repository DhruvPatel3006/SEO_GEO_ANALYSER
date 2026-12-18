<?php

declare(strict_types=1);

namespace OptimAI\Infrastructure\Session;

use OptimAI\Support\Config;
use PDO;
use RuntimeException;

/**
 * Configures and starts the application session once per process.
 */
final class SessionManager
{
    public static function start(Config $config, PDO $db): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        session_set_save_handler(new DatabaseSessionHandler($db), true);
        session_name($config->string('session.name'));

        $secure = str_starts_with(strtolower($config->string('app.url')), 'https://');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.gc_maxlifetime', (string) $config->int('session.absolute_seconds'));

        if (!session_start()) {
            throw new RuntimeException('Failed to start the session.');
        }
    }
}

<?php
declare(strict_types=1);

// OptimAI database configuration.
// Credentials come from the environment (.env); the fallbacks are local-only.

$optimaiRoot = dirname(__DIR__);
if (is_file($optimaiRoot . '/vendor/autoload.php')) {
    require_once $optimaiRoot . '/vendor/autoload.php';
    \OptimAI\Support\Env::load($optimaiRoot);
}

if (!defined('DB_HOST')) {
    define('DB_HOST', \OptimAI\Support\Env::string('DB_HOST', '127.0.0.1'));
    define('DB_PORT', \OptimAI\Support\Env::int('DB_PORT', 3306));
    define('DB_NAME', \OptimAI\Support\Env::string('DB_NAME', 'seo_geo_db'));
    define('DB_USER', \OptimAI\Support\Env::string('DB_USER', 'root'));
    define('DB_PASS', \OptimAI\Support\Env::string('DB_PASS', ''));
    define('DB_CHARSET', 'utf8mb4');
}

/**
 * Get PDO database connection (singleton).
 * @return PDO
 */
function getDB(): PDO
{
    static $pdo = null;

    if ($pdo === null) {
        $port = defined('DB_PORT') ? DB_PORT : 3306;
        $dsn = 'mysql:host=' . DB_HOST
            . ';port=' . $port
            . ';dbname=' . DB_NAME
            . ';charset=' . DB_CHARSET;

        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }

    return $pdo;
}

<?php

declare(strict_types=1);

use OptimAI\Http\HttpException;
use OptimAI\Http\Router;
use OptimAI\Http\SecurityHeaders;
use OptimAI\Support\RequestId;

// Dev-only: when used as the PHP built-in server router, let real files
// (assets, legacy pages) be served exactly as before.
if (PHP_SAPI === 'cli-server') {
    $requested = __DIR__ . (parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/');
    if (is_file($requested)) {
        return false;
    }
}

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

// Legacy UI pages are still served by their own files during the strangler
// migration; the root keeps its historical redirect. This runs before the
// bootstrap so the legacy UI also works without Composer dependencies.
if ($path === '/') {
    header('Location: /dashboard.php');
    exit;
}

$config = require __DIR__ . '/../bootstrap.php';

RequestId::adopt($_SERVER['HTTP_X_REQUEST_ID'] ?? null);
header('X-Request-Id: ' . RequestId::get());
SecurityHeaders::apply($config->isProduction());

$router = new Router();
$registerRoutes = require __DIR__ . '/../routes/api.php';
$registerRoutes($router, $config);

try {
    $response = $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $path);
} catch (HttpException $e) {
    $response = \OptimAI\Http\JsonResponse::error($e->errorCode, $e->getMessage(), $e->status, $e->fields);
}
$response->send();

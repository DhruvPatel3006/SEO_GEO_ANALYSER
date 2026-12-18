<?php

declare(strict_types=1);

use OptimAI\Domain\Auth\AuthService;
use OptimAI\Domain\Auth\PasswordHasher;
use OptimAI\Http\AuthGuard;
use OptimAI\Http\Controllers\AuditController;
use OptimAI\Http\Controllers\AuthController;
use OptimAI\Http\Controllers\JobController;
use OptimAI\Http\Csrf;
use OptimAI\Http\JsonResponse;
use OptimAI\Http\Request;
use OptimAI\Http\Router;
use OptimAI\Infrastructure\Persistence\Connection;
use OptimAI\Infrastructure\Persistence\CrawlJobRepository;
use OptimAI\Infrastructure\Persistence\UserRepository;
use OptimAI\Infrastructure\Persistence\WebsiteRepository;
use OptimAI\Infrastructure\Queue\MysqlQueue;
use OptimAI\Infrastructure\Session\SessionManager;
use OptimAI\Support\Config;

/**
 * API route registration. Every route is added here; no endpoint is defined
 * implicitly by a file name.
 *
 * @var callable(Router, Config): void
 */
return static function (Router $router, Config $config): void {
    $db = Connection::fromConfig($config);
    $users = new UserRepository($db);
    $guard = new AuthGuard($users);
    $csrf = new Csrf();
    $authController = new AuthController(
        new AuthService($users, new PasswordHasher(), $config->bool('app.allow_registration')),
        $csrf
    );
    $queue = new MysqlQueue($db);
    $auditController = new AuditController($queue, new WebsiteRepository($db));
    $jobController = new JobController($queue, new CrawlJobRepository($db));

    // Sessions start lazily (health stays session-free); CSRF is enforced for
    // every non-GET route before its handler runs.
    $router->before(static function (string $method, string $path) use ($config, $db, $csrf): void {
        if ($path === '/api/health') {
            return;
        }
        SessionManager::start($config, $db);
        if (!in_array($method, ['GET', 'HEAD'], true)) {
            $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? null;
            $csrf->validate(is_string($token) ? $token : null);
        }
    });

    $router->get('/api/health', static fn (): JsonResponse => JsonResponse::ok([
        'status' => 'ok',
        'app'    => $config->string('app.name'),
        'env'    => $config->string('app.env'),
        'time'   => gmdate('c'),
    ]));

    $router->get('/api/csrf', static fn (): JsonResponse => JsonResponse::ok([
        'csrf_token' => $csrf->token(),
    ]));

    $router->post('/api/auth/register', static fn (): JsonResponse => $authController->register(Request::capture()));
    $router->post('/api/auth/login', static fn (): JsonResponse => $authController->login(Request::capture()));
    $router->post('/api/auth/logout', static fn (): JsonResponse => $authController->logout());

    $router->get('/api/me', static fn (): JsonResponse => JsonResponse::ok(
        AuthService::publicUser($guard->requireUser())
    ));

    $router->post('/api/audits', static fn (): JsonResponse => $auditController->start(
        Request::capture(),
        $guard->requireUser()
    ));

    $router->get('/api/jobs/{id:\d+}', static fn (array $vars): JsonResponse => $jobController->show(
        (int) $vars['id'],
        $guard->requireUser()
    ));

    $router->post('/api/jobs/{id:\d+}/cancel', static fn (array $vars): JsonResponse => $jobController->cancel(
        (int) $vars['id'],
        $guard->requireUser()
    ));
};

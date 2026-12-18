<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Http\JsonResponse;
use OptimAI\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterHookTest extends TestCase
{
    public function testBeforeRunsForMatchedRoute(): void
    {
        $router = new Router();
        $seen = [];
        $router->before(static function (string $method, string $path) use (&$seen): void {
            $seen[] = [$method, $path];
        });
        $router->get('/api/x', static fn (): JsonResponse => JsonResponse::ok(['ok' => true]));

        $response = $router->dispatch('GET', '/api/x');

        self::assertSame([['GET', '/api/x']], $seen);
        self::assertSame(200, $response->status);
    }

    public function testBeforeDoesNotRunWhenNoRouteMatches(): void
    {
        $router = new Router();
        $called = false;
        $router->before(static function () use (&$called): void {
            $called = true;
        });

        $router->dispatch('GET', '/missing');

        self::assertFalse($called);
    }
}

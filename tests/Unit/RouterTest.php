<?php

declare(strict_types=1);

namespace OptimAI\Tests\Unit;

use OptimAI\Http\JsonResponse;
use OptimAI\Http\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    public function testDispatchesMatchingRoute(): void
    {
        $router = new Router();
        $router->get('/api/items/{id}', static fn (array $vars): JsonResponse => JsonResponse::ok(['id' => $vars['id']]));

        $response = $router->dispatch('GET', '/api/items/42');

        self::assertSame(200, $response->status);
        self::assertSame(['id' => '42'], $response->payload['data']);
        self::assertNull($response->payload['error']);
        self::assertArrayHasKey('request_id', $response->payload['meta']);
    }

    public function testUnknownPathReturns404(): void
    {
        $router = new Router();

        $response = $router->dispatch('GET', '/api/missing');

        self::assertSame(404, $response->status);
        self::assertSame('NOT_FOUND', $response->payload['error']['code']);
    }

    public function testWrongMethodReturns405WithAllowHeader(): void
    {
        $router = new Router();
        $router->post('/api/items', static fn (): JsonResponse => JsonResponse::ok(null, 201));

        $response = $router->dispatch('GET', '/api/items');

        self::assertSame(405, $response->status);
        self::assertSame('POST', $response->headers['Allow']);
    }
}

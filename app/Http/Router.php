<?php

declare(strict_types=1);

namespace OptimAI\Http;

use FastRoute\Dispatcher;
use FastRoute\RouteCollector;

use function FastRoute\simpleDispatcher;

/**
 * Thin wrapper around nikic/fast-route that returns JsonResponse objects.
 * Handlers receive the matched route variables and return a JsonResponse.
 */
final class Router
{
    /** @var list<array{0: string, 1: string, 2: callable}> */
    private array $routes = [];

    private ?Dispatcher $dispatcher = null;

    /** @var (callable(string, string): void)|null */
    private $before = null;

    public function before(callable $hook): void
    {
        $this->before = $hook;
    }

    /** @param callable(array<string, string>): JsonResponse $handler */
    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    /** @param callable(array<string, string>): JsonResponse $handler */
    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    /** @param callable(array<string, string>): JsonResponse $handler */
    public function put(string $path, callable $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    /** @param callable(array<string, string>): JsonResponse $handler */
    public function patch(string $path, callable $handler): void
    {
        $this->add('PATCH', $path, $handler);
    }

    /** @param callable(array<string, string>): JsonResponse $handler */
    public function delete(string $path, callable $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function dispatch(string $method, string $path): JsonResponse
    {
        $info = $this->dispatcher()->dispatch($method, $path);

        return match ($info[0]) {
            Dispatcher::FOUND => $this->handleFound($method, $path, $info[1], $info[2]),
            Dispatcher::METHOD_NOT_ALLOWED => new JsonResponse(
                [
                    'data'  => null,
                    'error' => ['code' => 'METHOD_NOT_ALLOWED', 'message' => 'Method not allowed for this endpoint.'],
                    'meta'  => ['request_id' => \OptimAI\Support\RequestId::get()],
                ],
                405,
                ['Allow' => implode(', ', $info[1])],
            ),
            default => JsonResponse::error('NOT_FOUND', 'Endpoint not found.', 404),
        };
    }

    /**
     * @param callable(array<string, string>): JsonResponse $handler
     * @param array<string, string> $vars
     */
    private function handleFound(string $method, string $path, callable $handler, array $vars): JsonResponse
    {
        if ($this->before !== null) {
            ($this->before)($method, $path);
        }

        return $handler($vars);
    }

    /** @param callable(array<string, string>): JsonResponse $handler */
    private function add(string $method, string $path, callable $handler): void
    {
        $this->routes[] = [$method, $path, $handler];
        $this->dispatcher = null;
    }

    private function dispatcher(): Dispatcher
    {
        return $this->dispatcher ??= simpleDispatcher(function (RouteCollector $collector): void {
            foreach ($this->routes as [$method, $path, $handler]) {
                $collector->addRoute($method, $path, $handler);
            }
        });
    }
}

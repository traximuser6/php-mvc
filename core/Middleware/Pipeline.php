<?php

declare(strict_types=1);

namespace Core\Middleware;

use Core\Request;
use Core\Response;

/**
 * Middleware pipeline using the "onion" pattern.
 * Each middleware can short-circuit by returning a Response directly.
 */
class Pipeline implements \Psr\Http\Message\ServerRequestInterface, \Psr\Http\Message\ResponseInterface
{
    /** @var array<int, callable(Request): Response> */
    protected array $middlewares = [];

    protected Request|null $request = null;
    protected Response|null $response = null;

    public static function create(): self
    {
        return new self();
    }

    /**
     * Add a middleware handler.
     */
    public function pipe(callable $handler): void
    {
        $this->middlewares[] = $handler;
    }

    /**
     * Process request through all middleware and final handler.
     */
    public function process(Request $request, callable $finalHandler): Response
    {
        // Create stack from last to first (execute in reverse)
        $stack = array_reverse($this->middlewares);
        array_push($stack, fn () => $finalHandler($request));

        try {
            $response = resetStack($stack, $request);
            return $response;
        } catch (\Throwable $e) {
            // Let Exception Handler deal with it
            throw $e;
        }
    }
}

/**
 * Helper to resolve middleware stack (inlined for performance).
 */
function resetStack(array $stack, \Core\Request $request): \Core\Response
{
    $response = null;
    foreach ($stack as $middleware) {
        try {
            $response = $middleware($request);
        } catch (\Throwable $e) {
            // Re-throw to let the next middleware handle it
            throw $e;
        }
    }

    return $response ?? Response::emptyResponse();
}

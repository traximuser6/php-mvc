<?php

declare(strict_types=1);

namespace Core\Http;

use Closure;
use Core\Request;
use Core\Response;

/**
 * WHY: Onion-model middleware. Each middleware receives the request and a
 * $next callable; it may short-circuit by returning a Response without calling
 * $next. Built with array_reduce for clarity. No globals.
 *
 * @var array<int, callable(Request, callable): Response>
 */
final class Pipeline
{
    /** @var array<int, callable(Request, callable): Response> */
    private array $middlewares = [];

    public function pipe(callable $middleware): self
    {
        $this->middlewares[] = $middleware;
        return $this;
    }

    /** @param array<int, callable> $middlewares */
    public function through(array $middlewares): self
    {
        $this->middlewares = array_merge($this->middlewares, array_values($middlewares));
        return $this;
    }

    /**
     * @param callable(Request): Response $destination
     */
    public function then(Request $request, callable $destination): Response
    {
        $pipeline = array_reduce(
            array_reverse($this->middlewares),
            fn (Closure $next, callable $middleware): Closure => fn (Request $req): Response => $middleware($req, $next),
            fn (Request $req): Response => $destination($req),
        );

        return $pipeline($request);
    }
}

<?php

declare(strict_types=1);

namespace Core\Http;

use Core\Application;
use Core\Container;
use Core\Request;
use Core\Response;

/**
 * WHY: HTTP kernel wires middleware -> router -> controller dispatch and
 * hands back a Response. Central error catching is applied here.
 */
final class Kernel
{
    /** @var array<int, class-string|callable> */
    private array $middlewares = [];

    public function __construct(
        private readonly Application $app,
        private readonly Container $container,
    ) {}

    /** @param array<int, class-string|callable> $middlewares */
    public function setMiddleware(array $middlewares): void
    {
        $this->middlewares = $middlewares;
    }

    public function handle(Request $request): Response
    {
        $pipeline = new Pipeline();

        foreach ($this->middlewares as $middleware) {
            $pipeline->pipe($this->resolveMiddleware($middleware));
        }

        try {
            return $pipeline->then($request, fn (Request $req): Response => $this->app->router->dispatch($req));
        } catch (\Throwable $e) {
            $handler = $this->container->make(\Core\Exceptions\Handler::class);
            return $handler->render($request, $e);
        }
    }

    private function resolveMiddleware(string|callable $middleware): callable
    {
        if (is_string($middleware) && class_exists($middleware)) {
            $instance = $this->container->make($middleware);
            // Middleware object with handle(Request, callable): Response
            if (is_callable($instance)) {
                return $instance;
            }
            if (method_exists($instance, 'handle')) {
                return fn (Request $req, callable $next): Response => $instance->handle($req, $next);
            }
        }
        return $middleware;
    }
}

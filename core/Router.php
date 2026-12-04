<?php

declare(strict_types=1);

namespace Core;

use Core\Exceptions\HttpException;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;

/**
 * WHY: Maps HTTP method + URI to a handler (closure or Controller@method),
 * supports dynamic {param} segments, named routes, route groups, and
 * middleware. Dispatch autowires controller constructors and method params.
 */
class Router
{
    /** @var array<int, array<string, mixed>> */
    private array $routes = [];

    /** @var array<string, string> */
    private array $named = [];

    /** @var array<int, string> */
    private array $groupPrefix = [];

    /** @var array<int, array<int, callable|class-string>> */
    private array $groupMiddleware = [];

    public function __construct(private ?Container $container = null) {}

    public function setContainer(Container $container): void
    {
        $this->container = $container;
    }

    // ---- Registration -------------------------------------------------

    public function get(string $uri, mixed $action, ?string $name = null): self
    {
        return $this->add('GET', $uri, $action, $name);
    }

    public function post(string $uri, mixed $action, ?string $name = null): self
    {
        return $this->add('POST', $uri, $action, $name);
    }

    public function put(string $uri, mixed $action, ?string $name = null): self
    {
        return $this->add('PUT', $uri, $action, $name);
    }

    public function patch(string $uri, mixed $action, ?string $name = null): self
    {
        return $this->add('PATCH', $uri, $action, $name);
    }

    public function delete(string $uri, mixed $action, ?string $name = null): self
    {
        return $this->add('DELETE', $uri, $action, $name);
    }

    public function match(array $methods, string $uri, mixed $action, ?string $name = null): self
    {
        foreach ($methods as $method) {
            $this->add(strtoupper($method), $uri, $action, $name);
        }
        return $this;
    }

    public function any(string $uri, mixed $action, ?string $name = null): self
    {
        return $this->match(['GET', 'POST', 'PUT', 'PATCH', 'DELETE'], $uri, $action, $name);
    }

    private function add(string $method, string $uri, mixed $action, ?string $name): self
    {
        $prefix = implode('', $this->groupPrefix);
        $fullUri = $prefix . '/' . ltrim($uri, '/');
        $fullUri = $fullUri === '' ? '/' : $fullUri;

        $middleware = [];
        foreach ($this->groupMiddleware as $group) {
            $middleware = array_merge($middleware, $group);
        }

        $this->routes[] = [
            'method' => $method,
            'uri' => $fullUri,
            'action' => $action,
            'name' => $name,
            'middleware' => $middleware,
        ];

        if ($name !== null) {
            $this->named[$name] = $fullUri;
        }

        return $this;
    }

    /**
     * @param array<string, mixed> $attributes prefix + middleware
     * @param callable $callback fn(Router $router): void
     */
    public function group(array $attributes, callable $callback): void
    {
        $this->groupPrefix[] = rtrim((string) ($attributes['prefix'] ?? ''), '/');
        $this->groupMiddleware[] = $attributes['middleware'] ?? [];

        $callback($this);

        array_pop($this->groupPrefix);
        array_pop($this->groupMiddleware);
    }

    // ---- URL generation ----------------------------------------------

    public function route(string $name, array $params = []): string
    {
        if (! isset($this->named[$name])) {
            throw new \RuntimeException("Route [{$name}] not defined.");
        }

        $uri = $this->named[$name];
        foreach ($params as $key => $value) {
            $uri = str_replace('{' . $key . '}', rawurlencode((string) $value), $uri);
        }
        // remove any leftover optional segments
        $uri = preg_replace('/\{[^}]+\}/', '', $uri) ?? $uri;
        return $uri === '' ? '/' : $uri;
    }

    /** @return array<string, string> */
    public function namedRoutes(): array
    {
        return $this->named;
    }

    // ---- Dispatch -----------------------------------------------------

    public function dispatch(Request $request): Response
    {
        $match = $this->matchRequest($request);

        if ($match === null) {
            // 405 vs 404: if URI matches but method doesn't, signal 405.
            if ($this->uriMatchesAnyMethod($request->getUri())) {
                throw new HttpException(405, 'Method Not Allowed');
            }
            throw HttpException::notFound('No route matches ' . $request->getMethod() . ' ' . $request->getUri());
        }

        $handler = $this->wrapHandler($match['action']);

        $pipeline = new \Core\Http\Pipeline();
        foreach ($match['middleware'] as $mw) {
            $pipeline->pipe($this->resolveMiddleware($mw));
        }

        return $pipeline->then(
            $request->setAttribute('route', $match),
            fn (Request $req): Response => $handler($req, $match['params'])
        );
    }

    /** @return array<string, mixed>|null */
    private function matchRequest(Request $request): ?array
    {
        $method = $request->getMethod();
        $uri = $request->getUri();
        $uri = $uri === '' ? '/' : $uri;

        // HEAD falls back to GET handlers.
        $methods = $method === 'HEAD' ? ['HEAD', 'GET'] : [$method];

        foreach ($this->routes as $route) {
            if (! in_array($route['method'], $methods, true)) {
                continue;
            }

            $params = $this->matchUri($route['uri'], $uri);
            if ($params !== null) {
                return [
                    'action' => $route['action'],
                    'params' => $params,
                    'middleware' => $route['middleware'],
                    'name' => $route['name'],
                    'uri' => $route['uri'],
                    'method' => $route['method'],
                ];
            }
        }

        return null;
    }

    private function uriMatchesAnyMethod(string $uri): bool
    {
        $uri = $uri === '' ? '/' : $uri;
        foreach ($this->routes as $route) {
            if ($this->matchUri($route['uri'], $uri) !== null) {
                return true;
            }
        }
        return false;
    }

    /** @return array<string, string>|null */
    private function matchUri(string $pattern, string $uri): ?array
    {
        // Convert /users/{id} -> regex with named groups.
        $regex = preg_replace_callback(
            '/\{([A-Za-z_][A-Za-z0-9_]*)(\?)?\}/',
            static fn (array $m): string => '(?P<' . $m[1] . '>[^/]+)',
            $pattern
        );
        $regex = '#^' . $regex . '$#';

        if (preg_match($regex, $uri, $matches) !== 1) {
            return null;
        }

        $params = [];
        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $params[$key] = rawurldecode($value);
            }
        }
        return $params;
    }

    /**
     * @param callable|array|string $action
     * @return callable(Request, array): Response
     */
    private function wrapHandler(mixed $action): callable
    {
        return function (Request $request, array $params) use ($action): Response {
            // Closure / invokable.
            if ($action instanceof \Closure) {
                return $this->normalizeResult(($action)($request, $params), $request);
            }
            if (is_callable($action) && ! is_string($action) && ! is_array($action)) {
                return $this->normalizeResult(($action)($request, $params), $request);
            }

            // 'Controller@method' string.
            if (is_string($action)) {
                if (str_contains($action, '@')) {
                    [$class, $method] = explode('@', $action, 2);
                } else {
                    $class = $action;
                    $method = '__invoke';
                }
                return $this->invokeController($class, $method, $request, $params);
            }

            // [Controller::class, 'method'] array.
            if (is_array($action) && count($action) === 2) {
                [$class, $method] = $action;
                if (is_object($class)) {
                    $instance = $class;
                    return $this->callMethod($instance, (string) $method, $request, $params);
                }
                return $this->invokeController((string) $class, (string) $method, $request, $params);
            }

            throw new \RuntimeException('Invalid route action.');
        };
    }

    private function invokeController(string $class, string $method, Request $request, array $params): Response
    {
        $instance = $this->container?->make($class) ?? new $class();
        return $this->callMethod($instance, $method, $request, $params);
    }

    private function callMethod(object $instance, string $method, Request $request, array $params): Response
    {
        if (! method_exists($instance, $method)) {
            throw HttpException::notFound("Method {$method} not found on controller.");
        }

        $ref = new ReflectionMethod($instance, $method);
        $args = [];

        foreach ($ref->getParameters() as $param) {
            $name = $param->getName();
            $type = $param->getType();

            // Inject the Request object.
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin() && is_a($type->getName(), Request::class, true)) {
                $args[] = $request;
                continue;
            }

            // Inject named route params.
            if (array_key_exists($name, $params)) {
                $value = $params[$name];
                if ($type instanceof ReflectionNamedType && $type->getName() === 'int') {
                    $value = (int) $value;
                } elseif ($type instanceof ReflectionNamedType && $type->getName() === 'float') {
                    $value = (float) $value;
                }
                $args[] = $value;
                continue;
            }

            // Inject container-resolved class dependencies.
            if ($type instanceof ReflectionNamedType && ! $type->isBuiltin()) {
                $args[] = $this->container?->make($type->getName());
                continue;
            }

            if ($param->isDefaultValueAvailable()) {
                $args[] = $param->getDefaultValue();
                continue;
            }

            $args[] = null;
        }

        $result = $ref->invokeArgs($instance, $args);
        return $this->normalizeResult($result, $request);
    }

    private function normalizeResult(mixed $result, Request $request): Response
    {
        if ($result instanceof Response) {
            return $result;
        }
        if (is_array($result)) {
            return Response::json($result);
        }
        if (is_string($result)) {
            return Response::html($result);
        }
        if ($result === null) {
            return Response::noContent();
        }
        return Response::json(['data' => $result]);
    }

    private function resolveMiddleware(string|callable $middleware): callable
    {
        if (is_string($middleware) && class_exists($middleware)) {
            $instance = $this->container?->make($middleware);
            if ($instance !== null && method_exists($instance, 'handle')) {
                return fn (Request $req, callable $next): Response => $instance->handle($req, $next);
            }
            if (is_callable($instance)) {
                return $instance;
            }
        }
        return $middleware;
    }
}

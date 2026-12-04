<?php

declare(strict_types=1);

namespace Core;

use Core\Exceptions\HttpException;
use InvalidArgumentException;

/**
 * Request routing - maps URL paths to handlers (closures or controller methods).
 * Supports method matching, named routes, and dynamic segments like {id}.
 */
class Router
{
    /**
     * Registered routes grouped by HTTP method.
     * Format: [method] => [path => [action, name]]
     */
    protected array $routes = [];

    /**
     * Named route definitions for URL generation.
     */
    protected array $namedRoutes = [];

    public function __construct(protected Request $request) {}

    /**
     * Register a GET route.
     */
    public function get(string $path, mixed $action, ?string $name = null): self
    {
        return $this->addRoute('GET', $path, $action, $name);
    }

    /**
     * Register a POST route.
     */
    public function post(string $path, mixed $action, ?string $name = null): self
    {
        return $this->addRoute('POST', $path, $action, $name);
    }

    /**
     * Register a PUT route.
     */
    public function put(string $path, mixed $action, ?string $name = null): self
    {
        return $this->addRoute('PUT', $path, $action, $name);
    }

    /**
     * Register a PATCH route.
     */
    public function patch(string $path, mixed $action, ?string $name = null): self
    {
        return $this->addRoute('PATCH', $path, $action, $name);
    }

    /**
     * Register a DELETE route.
     */
    public function delete(string $path, mixed $action, ?string $name = null): self
    {
        return $this->addRoute('DELETE', $path, $action, $name);
    }

    /**
     * Register any HTTP method route (flexible).
     */
    public function any(string $path, mixed $action, ?string $name = null): self
    {
        return $this->addRoute('*', $path, $action, $name);
    }

    /**
     * Add a route with the given method, path and action.
     */
    protected function addRoute(string $method, string $path, mixed $action, ?string $name = null): self
    {
        // Convert dynamic segments like {id} to regex patterns
        $pattern = preg_replace_callback('/\{(\w+)\}/', fn (array $matches) => '(?P<' . $matches[1] . '>[^/]*)', $path);

        // Add wildcard catch-all at the end for unmatched routes (404 handler)
        if ($method === '*') {
            $wildcardPath = '/*';
            $pattern = preg_replace('/^\//', '', $pattern);
            if (! isset($this->routes['*'][$wildcardPath])) {
                $this->addRoute('GET', '/*', new HttpException(404, 'Not Found'), null, '404');
                $this->addRoute('POST', '/*', new HttpException(405, 'Method Not Allowed'), null, '405-method-post');
                $this->addRoute('PUT', '/*', new HttpException(405, 'Method Not Allowed'), null, '405-method-put');
                $this->addRoute('PATCH', '/*', new HttpException(405, 'Method Not Allowed'), null, '405-method-patch');
                $this->addRoute('DELETE', '/*', new HttpException(405, 'Method Not Allowed'), null, '405-method-delete');
            }

            // Only add wildcard route if path is not already caught (not a simple *)
            if (! str_ends_with($path, '*')) {
                $routeKey = $method === '*' ? '/' : $pattern;
                if (! isset($this->routes[$method][$routeKey])) {
                    $this->routes[$method][$path] = [
                        'action' => $action,
                        'name' => $name,
                    ];
                    if ($name !== null) {
                        $this->namedRoutes[$name] = $path;
                    }
                }
            }

            return $this;
        }

        // Store route with pattern replacement
        if (! isset($this->routes[$method][$pattern])) {
            $this->routes[$method][$pattern] = [
                'action' => $action,
                'name' => $name,
            ];
            if ($name !== null) {
                $this->namedRoutes[$name] = str_replace('\\', '/', preg_replace('/\{(\w+)\}/', '{$1}', $path));
            }
        }

        return $this;
    }

    /**
     * Resolve the incoming request to a matching route.
     */
    public function resolve(): Response
    {
        $method = strtoupper($this->request->getMethod());
        $uri = $this->request->getUriPath();

        // Build query string for passthrough if present
        $queryString = '';
        if (str_contains($this->request->getContentAsString(), '?')) {
            [$uri, $queryString] = explode('?', $this->request->getContentAsString(), 2);
        }

        // Try to find a matching route
        foreach ($this->routes[$method] ?? [] as $pattern => $route) {
            if (preg_match($pattern, $uri, $matches)) {
                // Extract named parameters
                $params = array_filter($matches, fn ($v) => is_string($v) && ! empty($v), ARRAY_FILTER_USE_VALUE);

                // Execute action
                return $this->dispatch($route['action'], $params, $queryString);
            }
        }

        // Try wildcard route (404 handler)
        foreach ($this->routes['*'] ?? [] as $path => $route) {
            if (preg_match('/^\/*$/', $uri)) {
                return $this->dispatch($route['action'], [], $queryString);
            }
        }

        // No route matched - throw 404 exception
        throw new HttpException(404, 'Not Found');
    }

    /**
     * Dispatch the action handler with params.
     */
    protected function dispatch(mixed $action, array $params, string $queryString = ''): Response
    {
        if ($action instanceof HttpException) {
            return Response::json(['message' => $action->getMessage()], (int) $action->getCode());
        }

        // Handle closure actions
        if ($action instanceof \Closure || is_callable($action)) {
            return ($action)();
        }

        // Handle array: [Class::class, 'method'] or [ControllerName, method]
        if (is_array($action) && count($action) === 2) {
            [$class, $method] = $action;

            // Try string as controller name first (for simplicity)
            if (str_contains($class, '::')) {
                [$class, $method] = explode('::', $class, 2);
            }

            if (! class_exists($class)) {
                // Try to find the class by assuming it's in App\Controllers
                $fullClass = 'App\\Controllers\\' . ucfirst(str_replace('/', '\\', trim($class, '/')));
                if (! class_exists($fullClass)) {
                    throw new HttpException(500, "Controller [$class] not found");
                }
            }

            /** @var callable $controller */
            $controller = [new $class(), $method];

            return ($controller)($params);
        }

        // Try to resolve as controller method via reflection (for #[Route] attribute support)
        if (is_string($action)) {
            [$controllerClass, $methodName] = explode('@', $action, 2) ?: [$action, 'index'];

            if (str_contains($controllerClass, '::')) {
                [$controllerClass, $methodName] = explode('::', $controllerClass, 2);
            }

            // Try to load controller from App\Controllers namespace
            if (! class_exists($controllerClass)) {
                $fullClass = 'App\\Controllers\\' . ucfirst(str_replace('/', '\\', trim($controllerClass, '/')));
                if (class_exists($fullClass)) {
                    $controllerClass = $fullClass;
                }
            }

            if (! class_exists($controllerClass)) {
                throw new HttpException(500, "Controller [$controllerClass] not found");
            }

            /** @var callable|object $controller */
            $controller = new $controllerClass();

            if (method_exists($controller, $methodName)) {
                return $controller->{$methodName}($params);
            }

            // Default to index method
            if (method_exists($controller, 'index')) {
                return $controller->index($params);
            }

            throw new HttpException(404, "Method [$methodName] not found on controller");
        }

        throw new InvalidArgumentException("Cannot handle route action: " . gettype($action));
    }

    /**
     * Generate URL for a named route.
     */
    public function generateUrl(string $name, array $params = []): string
    {
        $pattern = '/^' . str_replace(
            ['{', '}', '\\'],
            ['\\{', '\\}', '\\\\\\{'],
            $this->namedRoutes[$name] ?? ''
        ) . '$/';

        return preg_replace($pattern, $this->namedRoutes[$name], $uri);
    }
}

<?php

declare(strict_types=1);

namespace Core;

/**
 * WHY: Immutable-ish request snapshot. Superglobals ($_GET/$_POST/$_SERVER)
 * are read exactly once in fromGlobals(); nothing else in the app touches them.
 * Provides safe accessors for method, uri, query, body, headers, files, attributes.
 */
class Request
{
    public const GET = 'GET';
    public const POST = 'POST';
    public const PUT = 'PUT';
    public const PATCH = 'PATCH';
    public const DELETE = 'DELETE';
    public const HEAD = 'HEAD';
    public const OPTIONS = 'OPTIONS';

    /** @var array<string, mixed> */
    private array $attributes = [];

    public function __construct(
        public readonly string $method = 'GET',
        public readonly string $uri = '/',
        public readonly array $query = [],
        public readonly array $request = [],
        public readonly array $cookies = [],
        public readonly array $server = [],
        public readonly array $headers = [],
        public readonly array $files = [],
        public readonly string $body = '',
    ) {}

    public static function fromGlobals(): self
    {
        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

        // Honour HTML method spoofing for forms (_method=PUT/PATCH/DELETE).
        if ($method === 'POST' && isset($_POST['_method'])) {
            $spoofed = strtoupper((string) $_POST['_method']);
            if (in_array($spoofed, [self::PUT, self::PATCH, self::DELETE], true)) {
                $method = $spoofed;
            }
        }

        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
        $path = parse_url($requestUri, PHP_URL_PATH);
        $path = is_string($path) && $path !== '' ? $path : '/';

        // Strip script-name prefix when app is in a subdirectory.
        $scriptName = (string) ($_SERVER['SCRIPT_NAME'] ?? '');
        if ($scriptName !== '' && str_starts_with($path, dirname($scriptName))) {
            // keep simple: leave path as-is
        }

        $body = file_get_contents('php://input');
        $body = is_string($body) ? $body : '';

        return new self(
            method: $method,
            uri: $path,
            query: $_GET,
            request: $_POST,
            cookies: $_COOKIE,
            server: $_SERVER,
            headers: self::collectHeaders($_SERVER),
            files: $_FILES,
            body: $body,
        );
    }

    /** @param array<string, mixed> $server */
    private static function collectHeaders(array $server): array
    {
        $headers = [];
        foreach ($server as $key => $value) {
            if (! is_string($key)) {
                continue;
            }
            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace('_', '-', strtolower(substr($key, 5)));
                $headers[$name] = $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = str_replace('_', '-', strtolower($key));
                $headers[$name] = $value;
            }
        }
        return $headers;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getUri(): string
    {
        return $this->uri;
    }

    public function getPath(): string
    {
        return $this->uri;
    }

    public function isMethod(string $method): bool
    {
        return strtoupper($method) === $this->method;
    }

    public function isReadMethod(): bool
    {
        return in_array($this->method, [self::GET, self::HEAD, self::OPTIONS], true);
    }

    public function query(string $key, mixed $default = null): mixed
    {
        return $this->query[$key] ?? $default;
    }

    /** @return array<string, mixed> */
    public function allQuery(): array
    {
        return $this->query;
    }

    public function input(string $key, mixed $default = null): mixed
    {
        if (array_key_exists($key, $this->request)) {
            return $this->request[$key];
        }

        // Fall back to JSON body for APIs.
        $json = $this->json();
        if (is_array($json) && array_key_exists($key, $json)) {
            return $json[$key];
        }

        return $default;
    }

    /** @return array<string, mixed> */
    public function all(): array
    {
        $json = $this->json();
        $json = is_array($json) ? $json : [];
        return $this->request + $json;
    }

    /** Decode JSON body once; returns null on invalid JSON. */
    public function json(): mixed
    {
        $contentType = $this->header('content-type', '');
        $body = trim($this->body);

        if ($body === '') {
            return null;
        }
        if (! str_contains(strtolower((string) $contentType), 'application/json') && $this->request !== []) {
            // form posts are not JSON
            return null;
        }

        try {
            return json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            return null;
        }
    }

    public function header(string $name, mixed $default = null): mixed
    {
        return $this->headers[strtolower($name)] ?? $default;
    }

    /** @return array<string, mixed> */
    public function allHeaders(): array
    {
        return $this->headers;
    }

    public function bearerToken(): ?string
    {
        $auth = (string) $this->header('authorization', '');
        if (stripos($auth, 'Bearer ') === 0) {
            return trim(substr($auth, 7));
        }
        return null;
    }

    public function cookie(string $key, mixed $default = null): mixed
    {
        return $this->cookies[$key] ?? $default;
    }

    public function file(string $key): ?array
    {
        return isset($this->files[$key]) && is_array($this->files[$key]) ? $this->files[$key] : null;
    }

    public function server(string $key, mixed $default = null): mixed
    {
        return $this->server[$key] ?? $default;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function setAttribute(string $key, mixed $value): self
    {
        $this->attributes[$key] = $value;
        return $this;
    }

    /** @return array<string, mixed> */
    public function attributes(): array
    {
        return $this->attributes;
    }

    public function ip(): string
    {
        return (string) ($this->server['REMOTE_ADDR'] ?? '0.0.0.0');
    }
}

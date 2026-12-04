<?php

declare(strict_types=1);

namespace Core;

use ArrayAccess;
use ArrayIterator;
use Traversable;
use BackedEnum;

/**
 * Immutable request object wrapper around superglobals.
 * Never use $_SERVER/$_GET/$_POST directly - use this instead.
 */
readonly class Request implements \Psr\Http\Message\ServerRequestInterface, \ArrayAccess
{
    public const CONTENT_LENGTH = 'Content-Length';
    public const CONTENT_TYPE = 'Content-Type';
    public const ACCEPTED_FORMATS_HEADER = 'Accept';

    public function __construct(
        protected string $method,
        protected string $uriPath,
        protected array $queryParams = [],
        protected array $cookieParams = [],
        protected array $serverParams = [],
        protected array $headers = [],
        protected string|null $body = null,
    ) {}

    public static function fromGlobals(): self
    {
        $method = (string) ($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $requestUri = (string) ($_SERVER['REQUEST_URI'] ?? '/');

        // Parse query string if present
        if (str_contains($requestUri, '?')) {
            [$path, $queryString] = explode('?', $requestUri, 2);
            parse_str($queryString, $parsedQuery);
            $queryParams = $parsedQuery;
            $requestUri = $path;
        } else {
            $path = $requestUri;
            $queryParams = [];
        }

        // Parse headers manually (avoid $_SERVER inconsistencies)
        $headersMap = [];
        foreach ($_SERVER as $name => $value) {
            if (stripos($name, 'http_') === 0 || stripos($name, 'content_') === 0) {
                $headerName = str_replace('_', '-', lcfirst(str_replace('HTTP_', '', $name)));
                $headersMap[$headerName] ??= $value;
            }
        }

        // Parse body for POST/PUT
        $body = '';
        if (in_array(strtolower($method), ['post', 'put', 'patch'])) {
            $contentType = $_SERVER['CONTENT_TYPE'] ?? '';
            if (str_contains($contentType, 'application/json')) {
                $body = file_get_contents('php://input') ?? '';
            } elseif (str_contains($contentType, 'application/x-www-form-urlencoded')) {
                // Body already parsed via $_POST
            }
        }

        return new self(
            method: strtoupper($method),
            uriPath: $path ?: '/',
            queryParams: $queryParams,
            cookieParams: [], // Would need setcookie() analysis for real cookies
            serverParams: $_SERVER,
            headers: $headersMap,
            body: $body,
        );
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function getUriPath(): string
    {
        return $this->uriPath;
    }

    /** @return array<string, string>|array<string, mixed> */
    public function getQueryParams(): array
    {
        return $this->queryParams + [$_REQUEST ?? []];
    }

    public function getCookieParams(): array
    {
        return $this->cookieParams;
    }

    public function getServerParams(): array
    {
        return $this->serverParams;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function getBodyContent(): string|null
    {
        return $this->body;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        // Attributes would be set via setters for mutability
        return null;
    }

    public function attributes(array|string|null $keys = null): mixed
    {
        return null;
    }

    public function header(string|int|null $name, string|array|null $value = null, bool $replace = true): static
    {
        // Readonly - can't modify headers after instantiation in strict mode
        return $this;
    }

    public function withAttribute(string $name, mixed $value): static
    {
        return $this;
    }

    public function withAttributes(array $attributes): static
    {
        return $this;
    }

    public function withHeader(string $name, string|array $value): static
    {
        return $this;
    }

    public function withHeaders(array $headers): static
    {
        return $this;
    }

    public function withProtocolVersion(string $version): static
    {
        return $this;
    }

    public function withStatus(int $code = 200, string $reasonPhrase = ''): static
    {
        return $this;
    }

    public function getProtocolVersion(): string
    {
        return '1.1';
    }

    public function getHeaders(string $name): array
    {
        if (isset($this->headers[$name])) {
            [$first, ...$rest] = (array) $this->headers[$name];
            return [$first, ...array_map(fn ($v) => is_array($v) ? current($v) : $v, $rest)];
        }
        return [];
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headers[$name]);
    }

    public function getHeaderLine(string $name): string
    {
        return (string) ($this->headers[$name] ?? '');
    }

    public function getContentAsString(): string|null
    {
        return $this->body;
    }

    public function parseBody(?callable $callback = null): array
    {
        // For multipart/form-data parsing - simplified
        return [];
    }

    public function getAttribute(string $name, mixed $default = null): mixed
    {
        return null;
    }

    public function setAttribute(string $name, mixed $value): void
    {
        // Attributes would be stored separately in real implementation
    }

    public function getAttributes(): array
    {
        return [];
    }

    public function hasAttribute(string $name): bool
    {
        return false;
    }

    /** ArrayAccess for compatibility with array-like usage */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->queryParams[$offset]);
    }

    public function offsetGet(mixed $offset): mixed
    {
        return $this->queryParams[$offset] ?? null;
    }

    public function offsetSet(mixed $offset, mixed $value): void
    {
        // Readonly - can't set query params
    }

    public function offsetUnset(mixed $offset): void
    {
        // Readonly - nothing to unset
    }

    public const HTTP_METHOD_GET = 'GET';
    public const HTTP_METHOD_POST = 'POST';
    public const HTTP_METHOD_PUT = 'PUT';
    public const HTTP_METHOD_PATCH = 'PATCH';
    public const HTTP_METHOD_DELETE = 'DELETE';
    public const HTTP_METHOD_HEAD = 'HEAD';
    public const HTTP_METHOD_OPTIONS = 'OPTIONS';

    /** Check if method is a "safe" (idempotent) read operation */
    public function isMethodSafe(): bool
    {
        return in_array($this->method, ['GET', 'HEAD', 'OPTIONS'], true);
    }

    /** Check if request expects a JSON response by Accept header */
    public function acceptsJSON(): bool
    {
        $accept = $this->getHeaderLine(self::ACCEPTED_FORMATS_HEADER);
        return str_contains(strtolower($accept ?? ''), 'application/json');
    }
}

<?php

declare(strict_types=1);

namespace Core;

/**
 * Simple immutable Response object.
 * Handles status codes, headers, and body content.
 */
readonly class Response implements \Psr\Http\Message\ResponseInterface
{
    public const STATUS_OK = 200;
    public const STATUS_CREATED = 201;
    public const STATUS_NO_CONTENT = 204;
    public const STATUS_BAD_REQUEST = 400;
    public const STATUS_UNAUTHORIZED = 401;
    public const STATUS_FORBIDDEN = 403;
    public const STATUS_NOT_FOUND = 404;
    public const STATUS_METHOD_NOT_ALLOWED = 405;
    public const STATUS_NOT_ACCEPTABLE = 406;
    public const STATUS_PRECONDITION_FAILED = 412;
    public const STATUS_UNPROCESSABLE_ENTITY = 422;
    public const STATUS_TOO_MANY_REQUESTS = 429;
    public const STATUS_INTERNAL_SERVER_ERROR = 500;

    /**
     * Create a new response with the given status code, headers and body.
     */
    public function __construct(
        protected int $status,
        protected array $headers,
        protected string|null $body = null,
    ) {}

    /**
     * Create a JSON response - utility convenience method.
     */
    public static function json(mixed $data, int $status = self::STATUS_OK, array $extraHeaders = []): self
    {
        $contentType = 'application/json; charset=UTF-8';
        $body = json_encode($data, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);

        return new self(
            status: $status,
            headers: [
                'Content-Type' => $contentType,
                'Content-Length' => (string) strlen($body),
            ] + $extraHeaders,
            body: $body,
        );
    }

    /**
     * Create a file download response.
     */
    public static function file(string $path, array $headers = [], int $status = self::STATUS_OK): self
    {
        if (! is_file($path)) {
            throw new \RuntimeException("File does not exist: {$path}");
        }

        $mimeType = mime_content_type($path);
        $filename = basename($path);

        return new self(
            status: $status,
            headers: [
                'Content-Type' => $mimeType,
                'Content-Length' => (string) filesize($path),
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Cache-Control' => 'no-cache', // Force download
            ] + ($headers ?? []),
            body: file_get_contents($path) ?: '',
        );
    }

    /**
     * Create a redirect response.
     */
    public static function redirect(string $url, int $status = self::STATUS_FOUND): self
    {
        return new self(
            status: $status,
            headers: ['Location' => $url],
            body: '',
        );
    }

    /**
     * Create an empty response.
     */
    public static function emptyResponse(int $status = self::STATUS_NO_CONTENT): self
    {
        return new self(
            status: $status,
            headers: [],
            body: '',
        );
    }

    /**
     * Get the HTTP status code.
     */
    public function getStatusCode(): int
    {
        return $this->status;
    }

    /**
     * Set the response status code - returns self for chaining (though we're readonly).
     * This is provided for compatibility but won't persist changes.
     */
    public function withStatus(int $code = 200, string|null $reasonPhrase = ''): self
    {
        return new self(
            status: $code,
            headers: $this->headers,
            body: $this->body ?? null,
        );
    }

    /**
     * Get all headers.
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Get a specific header value.
     */
    public function getHeader(string $name): array
    {
        return $this->headers[$name] ?? [];
    }

    /**
     * Check if a header exists.
     */
    public function hasHeader(string $name): bool
    {
        return isset($this->headers[$name]);
    }

    /**
     * Get the value of a specific header.
     */
    public function getHeaderLine(string $name): string
    {
        return (string) ($this->headers[$name] ?? '');
    }

    /**
     * Return response body as string.
     */
    public function __toString(): string
    {
        return $this->body ?? '';
    }

    /**
     * Send the response - headers and body output.
     */
    public function send(): void
    {
        // Headers sent check is handled by PHP internally
        if (headers_sent()) {
            // Headers already sent, just output body
            echo $this->body;
            return;
        }

        // Set status code
        http_response_code($this->status);

        // Send headers
        foreach ($this->headers as $name => $value) {
            header(sprintf('%s: %s', $name, $value));
        }

        // Output body
        echo $this->body ?? '';
    }
}

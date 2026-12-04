<?php

declare(strict_types=1);

namespace Core;

/**
 * WHY: Single place to build/send HTTP responses. No output happens anywhere
 * else in the app. Supports HTML, JSON, redirects, and file downloads.
 */
class Response
{
    public const OK = 200;
    public const CREATED = 201;
    public const NO_CONTENT = 204;
    public const BAD_REQUEST = 400;
    public const UNAUTHORIZED = 401;
    public const FORBIDDEN = 403;
    public const NOT_FOUND = 404;
    public const METHOD_NOT_ALLOWED = 405;
    public const UNPROCESSABLE_ENTITY = 422;
    public const TOO_MANY_REQUESTS = 429;
    public const INTERNAL_SERVER_ERROR = 500;

    /** @param array<string, string> $headers */
    public function __construct(
        public string $body = '',
        public int $status = self::OK,
        public array $headers = [],
    ) {}

    /** @param array<string, mixed> $data */
    public static function json(mixed $data, int $status = self::OK, array $headers = []): self
    {
        $encoded = json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($encoded === false) {
            $encoded = json_encode(['error' => 'Unable to encode JSON.']);
        }

        return new self(
            body: (string) $encoded,
            status: $status,
            headers: ['Content-Type' => 'application/json; charset=UTF-8'] + $headers,
        );
    }

    public static function html(string $body, int $status = self::OK, array $headers = []): self
    {
        return new self(
            body: $body,
            status: $status,
            headers: ['Content-Type' => 'text/html; charset=UTF-8'] + $headers,
        );
    }

    public static function redirect(string $url, int $status = 302): self
    {
        return new self(body: '', status: $status, headers: ['Location' => $url]);
    }

    public static function noContent(): self
    {
        return new self(body: '', status: self::NO_CONTENT, headers: []);
    }

    public static function file(string $path, ?string $name = null, array $headers = []): self
    {
        if (! is_file($path)) {
            throw new \RuntimeException("File not found: {$path}");
        }
        $name = $name ?? basename($path);
        $mime = mime_content_type($path) ?: 'application/octet-stream';
        $content = file_get_contents($path);
        return new self(
            body: $content === false ? '' : $content,
            status: self::OK,
            headers: [
                'Content-Type' => $mime,
                'Content-Length' => (string) filesize($path),
                'Content-Disposition' => 'attachment; filename="' . $name . '"',
            ] + $headers,
        );
    }

    public function setStatus(int $status): self
    {
        $this->status = $status;
        return $this;
    }

    public function setHeader(string $name, string $value): self
    {
        $this->headers[$name] = $value;
        return $this;
    }

    public function getStatus(): int
    {
        return $this->status;
    }

    public function getBody(): string
    {
        return $this->body;
    }

    /** @return array<string, string> */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    /**
     * Send status line, headers, and body. Only place output occurs.
     */
    public function send(): void
    {
        if (headers_sent($file, $line)) {
            // Cannot send headers; still emit body.
            echo $this->body;
            return;
        }

        http_response_code($this->status);

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value, true);
        }

        echo $this->body;
    }
}

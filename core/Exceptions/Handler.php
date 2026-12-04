<?php

declare(strict_types=1);

namespace Core\Exceptions;

use Core\Request;
use Core\Response;

/**
 * WHY: Single place converting any Throwable into an HTTP Response.
 * Dev mode shows a WHOOPS-style stack trace; production shows a generic page.
 * Everything is appended to storage/logs/app.log.
 */
final class Handler
{
    public function __construct(
        private readonly bool $debug,
        private readonly string $logPath,
    ) {}

    public function render(Request $request, \Throwable $e): Response
    {
        $status = $this->statusFor($e);
        $this->report($e);

        $wantsJson = $request->header('accept', '') !== ''
            && str_contains(strtolower((string) $request->header('accept', '')), 'application/json');

        if ($wantsJson) {
            return Response::json($this->jsonBody($e, $status), $status);
        }

        return Response::html($this->htmlBody($e, $status), $status);
    }

    public function report(\Throwable $e): void
    {
        try {
            $dir = dirname($this->logPath);
            if (! is_dir($dir)) {
                mkdir($dir, 0777, true);
            }

            $entry = sprintf(
                "[%s] %s: %s in %s:%d\n%s\n%s\n\n",
                date('c'),
                get_class($e),
                $e->getMessage(),
                $e->getFile(),
                $e->getLine(),
                $e->getTraceAsString(),
                str_repeat('-', 60)
            );

            file_put_contents($this->logPath, $entry, FILE_APPEND | LOCK_EX);
        } catch (\Throwable) {
            // Never let logging itself break error handling.
        }
    }

    private function statusFor(\Throwable $e): int
    {
        if ($e instanceof HttpException) {
            return $e->statusCode;
        }
        return Response::INTERNAL_SERVER_ERROR;
    }

    /** @return array<string, mixed> */
    private function jsonBody(\Throwable $e, int $status): array
    {
        $body = [
            'error' => [
                'status' => $status,
                'message' => $status >= 500 && ! $this->debug ? 'Internal Server Error' : $e->getMessage(),
            ],
        ];

        if ($this->debug) {
            $body['error']['exception'] = get_class($e);
            $body['error']['file'] = $e->getFile();
            $body['error']['line'] = $e->getLine();
            $body['error']['trace'] = $e->getTrace();
        }

        return $body;
    }

    private function htmlBody(\Throwable $e, int $status): string
    {
        if (! $this->debug) {
            $title = match ($status) {
                404 => 'Page Not Found',
                403 => 'Forbidden',
                419 => 'Page Expired',
                default => 'Something went wrong',
            };
            $message = $status >= 500 ? 'An unexpected error occurred. Please try again later.' : e($e->getMessage());
            return '<!doctype html><html lang="en"><head><meta charset="utf-8"><title>' . $status . ' ' . e($title) . '</title>'
                . '<style>body{font-family:system-ui,sans-serif;margin:4rem auto;max-width:40rem;padding:0 1rem;color:#222}'
                . 'h1{font-size:3rem;margin:0}code{background:#f4f4f4;padding:.2rem .4rem;border-radius:4px}</style></head>'
                . '<body><h1>' . $status . '</h1><p><strong>' . e($title) . '</strong></p><p>' . $message . '</p></body></html>';
        }

        // WHOOPS-style dev page (no external dependency).
        $class = e(get_class($e));
        $msg = e($e->getMessage());
        $file = e($e->getFile());
        $line = (int) $e->getLine();
        $trace = e($e->getTraceAsString());

        return <<<HTML
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>{$class}</title>
<style>
body{font-family:ui-monospace,Menlo,Consolas,monospace;background:#1a1a1a;color:#eee;margin:0;padding:2rem}
h1{color:#ff6b6b;font-size:1.4rem}
.box{background:#242424;border:1px solid #444;border-radius:8px;padding:1.5rem;margin:1rem 0;overflow:auto}
code{color:#8bd5ca}
.msg{font-size:1.1rem;color:#ffd166}
pre{white-space:pre-wrap;word-break:break-word;margin:0}
small{color:#888}
</style>
</head>
<body>
<h1>{$class}</h1>
<div class="box msg">{$msg}</div>
<div class="box"><code>{$file}:{$line}</code></div>
<div class="box"><small>Stack trace</small><pre>{$trace}</pre></div>
</body>
</html>
HTML;
    }
}

<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use Core\Exceptions\HttpException;
use Core\Request;
use Core\Response;

/**
 * WHY: CSRF protection. Token generated via csrf_token() in forms; verified
 * for all state-changing methods (POST/PUT/PATCH/DELETE). Returns 419 on
 * mismatch. Safe (GET/HEAD/OPTIONS) requests pass through.
 */
final class CsrfMiddleware
{
    private const SAFE_METHODS = ['GET', 'HEAD', 'OPTIONS'];

    public function handle(Request $request, Closure $next): Response
    {
        if (in_array($request->getMethod(), self::SAFE_METHODS, true)) {
            return $next($request);
        }

        \start_secure_session();
        $sessionToken = (string) ($_SESSION['_csrf_token'] ?? '');

        // Token can be sent as a form field or header.
        $submitted = (string) (
            $request->input('_token')
            ?? $request->header('x-csrf-token')
            ?? $request->header('x-xsrf-token')
            ?? ''
        );

        if ($sessionToken === '' || $submitted === '' || ! hash_equals($sessionToken, $submitted)) {
            throw new HttpException(419, 'Page Expired / CSRF token mismatch.');
        }

        return $next($request);
    }
}

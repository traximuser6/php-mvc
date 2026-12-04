<?php

declare(strict_types=1);

namespace App\Middleware;

use Closure;
use Core\Exceptions\HttpException;
use Core\Request;
use Core\Response;

/**
 * WHY: Protect routes. Requires an authenticated user in the session.
 * Demonstrates short-circuiting in the onion pipeline.
 */
final class AuthMiddleware
{
    public function handle(Request $request, Closure $next): Response
    {
        \start_secure_session();

        $userId = $_SESSION['user_id'] ?? null;

        if ($userId === null) {
            throw HttpException::unauthorized('You must be logged in to access this resource.');
        }

        $request->setAttribute('user_id', $userId);

        return $next($request);
    }
}

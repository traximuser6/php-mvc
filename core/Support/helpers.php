<?php

declare(strict_types=1);

use Core\Support\Config;
use Core\Support\Env;
use Core\View;

if (! function_exists('e')) {
    /**
     * Escape output for safe HTML context. Mandatory in templates.
     */
    function e(mixed $value): string
    {
        if ($value === null) {
            return '';
        }
        if (is_bool($value)) {
            return $value ? '1' : '';
        }
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (! function_exists('env')) {
    function env(string $key, mixed $default = null): mixed
    {
        return Env::get($key, $default);
    }
}

if (! function_exists('config')) {
    function config(string $key, mixed $default = null): mixed
    {
        return Config::get($key, $default);
    }
}

if (! function_exists('base_path')) {
    function base_path(string $path = ''): string
    {
        $root = \Core\Application::$rootPath ?: dirname(__DIR__, 2);
        return $root . ($path !== '' ? '/' . ltrim($path, '/') : '');
    }
}

if (! function_exists('session')) {
    /**
     * Minimal session accessor. Starts a secure session on first use.
     */
    function session(string $key, mixed $default = null): mixed
    {
        start_secure_session();
        return $_SESSION[$key] ?? $default;
    }
}

if (! function_exists('start_secure_session')) {
    function start_secure_session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.cookie_httponly', '1');
        ini_set('session.cookie_samesite', 'Lax');
        session_start();
    }
}

if (! function_exists('old')) {
    function old(string $key, mixed $default = null): mixed
    {
        start_secure_session();
        return $_SESSION['_old_input'][$key] ?? $default;
    }
}

if (! function_exists('csrf_token')) {
    function csrf_token(): string
    {
        start_secure_session();
        if (empty($_SESSION['_csrf_token']) || ! is_string($_SESSION['_csrf_token'])) {
            $_SESSION['_csrf_token'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf_token'];
    }
}

if (! function_exists('view')) {
    function view(string $template, array $data = [], string $layout = 'layouts/main'): string
    {
        return (new View())->render($template, $data, $layout);
    }
}

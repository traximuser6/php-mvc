<?php

declare(strict_types=1);

use Core\Router;

/**
 * WHY: Route definitions. $router is injected by Application::loadRoutes().
 * CSRF middleware is global; auth middleware applied per-route/group.
 */

/** @var Router $router */

$router->get('/', [App\Controllers\HomeController::class, 'index'], 'home');

// Users resource
$router->get('/users', [App\Controllers\UserController::class, 'index'], 'users.index');
$router->get('/users/create', [App\Controllers\UserController::class, 'create'], 'users.create');
$router->get('/users/{id}', [App\Controllers\UserController::class, 'show'], 'users.show');
$router->post('/users', [App\Controllers\UserController::class, 'store'], 'users.store');
$router->get('/users/export/all', [App\Controllers\UserController::class, 'export'], 'users.export');

// Auth
$router->post('/login', [App\Controllers\AuthController::class, 'login'], 'login');
$router->post('/logout', [App\Controllers\AuthController::class, 'logout'], 'logout');

// Protected group (AuthMiddleware)
$router->group(['prefix' => '/admin', 'middleware' => [App\Middleware\AuthMiddleware::class]], function (Router $router): void {
    $router->get('/dashboard', [App\Controllers\AuthController::class, 'dashboard'], 'admin.dashboard');
});

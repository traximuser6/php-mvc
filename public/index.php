<?php

declare(strict_types=1);

/**
 * WHY: Single front controller. Every request enters here. Bootstrap
 * autoloading, build the Application, load routes, run migrations on first
 * boot (dev), dispatch, and send the response. No output elsewhere.
 */

$rootPath = dirname(__DIR__);

// Composer autoload, with fallback to built-in PSR-4 autoloader.
if (is_file($rootPath . '/vendor/autoload.php')) {
    require $rootPath . '/vendor/autoload.php';
} else {
    require $rootPath . '/core/autoload.php';
}

use Core\Application;

// .env must be loadable before config files read it.
if (is_file($rootPath . '/.env')) {
    \Core\Support\Env::load($rootPath . '/.env');
}

$app = new Application($rootPath);

// Load route definitions.
$app->loadRoutes($rootPath . '/routes/web.php');

// Run pending migrations automatically on first boot (development only).
$isDev = (string) (\Core\Support\Config::get('app.env', 'development')) !== 'production';
if ($isDev) {
    $app->runMigrations();
}

$app->run();

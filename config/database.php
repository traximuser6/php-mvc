<?php

declare(strict_types=1);

$root = dirname(__DIR__);

return [
    'default' => env('DB_DRIVER', 'sqlite'),

    // SQLite (default, zero setup)
    'driver' => env('DB_DRIVER', 'sqlite'),
    'database' => env('DB_DATABASE', $root . '/storage/database.sqlite'),

    // Relative path resolution for sqlite is handled in Connection.
    'path' => env('DB_DATABASE', 'storage/database.sqlite'),

    // MySQL / PostgreSQL (used when DB_DRIVER=mysql|pgsql)
    'host' => env('DB_HOST', '127.0.0.1'),
    'port' => (int) env('DB_PORT', env('DB_DRIVER', 'sqlite') === 'pgsql' ? 5432 : 3306),
    'username' => env('DB_USERNAME', 'root'),
    'password' => env('DB_PASSWORD', ''),
    'charset' => env('DB_CHARSET', 'utf8mb4'),

    'options' => [],
];

<?php

declare(strict_types=1);

return [
    'name' => env('APP_NAME', 'MiniMVC'),
    'env' => env('APP_ENV', 'development'),
    'debug' => \Core\Support\Env::bool('APP_DEBUG', true),
    'url' => env('APP_URL', 'http://localhost:8000'),
    'timezone' => 'UTC',
];

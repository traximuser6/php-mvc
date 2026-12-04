<?php

declare(strict_types=1);

use Core\Database\Connection;

/**
 * Create users table. Driver-portable. up/down callables.
 */
return [
    'up' => function (Connection $db): void {
        $driver = $db->driver();

        if ($driver === 'sqlite') {
            $db->pdo()->exec('CREATE TABLE IF NOT EXISTS users (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL,
                email TEXT NOT NULL UNIQUE,
                password TEXT NOT NULL,
                created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TEXT
            )');
            return;
        }

        if ($driver === 'mysql') {
            $db->pdo()->exec('CREATE TABLE IF NOT EXISTS users (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL,
                email VARCHAR(255) NOT NULL UNIQUE,
                password VARCHAR(255) NOT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
            return;
        }

        // pgsql
        $db->pdo()->exec('CREATE TABLE IF NOT EXISTS users (
            id SERIAL PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            email VARCHAR(255) NOT NULL UNIQUE,
            password VARCHAR(255) NOT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP NULL
        )');
    },

    'down' => function (Connection $db): void {
        $db->pdo()->exec('DROP TABLE IF EXISTS users');
    },
];

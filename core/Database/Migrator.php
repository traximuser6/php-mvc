<?php

declare(strict_types=1);

namespace Core\Database;

/**
 * WHY: Tiny migration runner. Tracks applied versions in a `migrations` table;
 * runs up()/down() from database/migrations files. Zero external packages.
 */
class Migrator
{
    public function __construct(
        private readonly Connection $connection,
        private readonly string $migrationsPath,
    ) {}

    /** @return array<int, string> list of applied migration names */
    public function migrate(): array
    {
        $this->ensureMigrationsTable();
        $applied = $this->appliedMigrations();

        $files = glob(rtrim($this->migrationsPath, '/') . '/*.php') ?: [];
        sort($files);

        $ran = [];
        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (in_array($name, $applied, true)) {
                continue;
            }

            $migration = require $file;
            if (! is_array($migration) || ! isset($migration['up']) || ! is_callable($migration['up'])) {
                throw new \RuntimeException("Migration {$name} must return ['up'=>callable,'down'=>callable].");
            }

            $migration['up']($this->connection);

            $this->connection->pdo()
                ->prepare('INSERT INTO migrations (name, applied_at) VALUES (?, ?)')
                ->execute([$name, date('Y-m-d H:i:s')]);

            $ran[] = $name;
        }

        return $ran;
    }

    /** @return array<int, string> */
    public function rollback(): array
    {
        $this->ensureMigrationsTable();
        $applied = $this->appliedMigrations();
        $rolledBack = [];

        $files = glob(rtrim($this->migrationsPath, '/') . '/*.php') ?: [];
        // reverse order for down()
        sort($files);
        $files = array_reverse($files);

        foreach ($files as $file) {
            $name = basename($file, '.php');
            if (! in_array($name, $applied, true)) {
                continue;
            }

            $migration = require $file;
            if (isset($migration['down']) && is_callable($migration['down'])) {
                $migration['down']($this->connection);
            }

            $this->connection->pdo()
                ->prepare('DELETE FROM migrations WHERE name = ?')
                ->execute([$name]);

            $rolledBack[] = $name;
            // roll back one batch entry per call
            break;
        }

        return $rolledBack;
    }

    /**
     * Dev-only convenience: run pending migrations silently if table missing.
     */
    public function migrateDev(): void
    {
        $this->ensureMigrationsTable();
        $this->migrate();
    }

    private function ensureMigrationsTable(): void
    {
        $driver = $this->connection->driver();
        $pdo = $this->connection->pdo();

        if ($driver === 'sqlite') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                name TEXT NOT NULL UNIQUE,
                applied_at TEXT NOT NULL
            )');
        } elseif ($driver === 'mysql') {
            $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(255) NOT NULL UNIQUE,
                applied_at DATETIME NOT NULL
            )');
        } else { // pgsql
            $pdo->exec('CREATE TABLE IF NOT EXISTS migrations (
                id SERIAL PRIMARY KEY,
                name VARCHAR(255) NOT NULL UNIQUE,
                applied_at TIMESTAMP NOT NULL
            )');
        }
    }

    /** @return array<int, string> */
    private function appliedMigrations(): array
    {
        try {
            $rows = $this->connection->pdo()->query('SELECT name FROM migrations')->fetchAll(\PDO::FETCH_ASSOC);
        } catch (\Throwable) {
            return [];
        }
        return array_map(static fn (array $r): string => (string) $r['name'], $rows);
    }
}

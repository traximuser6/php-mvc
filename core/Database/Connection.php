<?php

declare(strict_types=1);

namespace Core\Database;

use PDO;
use PDOException;
use RuntimeException;

/**
 * WHY: Lazy PDO factory. One shared PDO per Connection instance; connects on
 * first use. Supports mysql / pgsql / sqlite. All queries elsewhere go through
 * prepared statements. No SQL value interpolation anywhere.
 */
class Connection
{
    private ?PDO $pdo = null;

    public function __construct(
        public readonly string $driver = 'sqlite',
        public readonly string $database = 'storage/database.sqlite',
        public readonly ?string $host = null,
        public readonly int $port = 0,
        public readonly ?string $username = null,
        public readonly ?string $password = null,
        public readonly string $charset = 'utf8mb4',
        /** @var array<int, mixed> */
        public readonly array $options = [],
    ) {}

    public static function fromConfig(array $config): self
    {
        return new self(
            driver: (string) ($config['driver'] ?? 'sqlite'),
            database: (string) ($config['database'] ?? 'storage/database.sqlite'),
            host: isset($config['host']) ? (string) $config['host'] : null,
            port: (int) ($config['port'] ?? 0),
            username: isset($config['username']) ? (string) $config['username'] : null,
            password: isset($config['password']) ? (string) $config['password'] : null,
            charset: (string) ($config['charset'] ?? 'utf8mb4'),
            options: isset($config['options']) && is_array($config['options']) ? $config['options'] : [],
        );
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        try {
            $this->pdo = new PDO($this->dsn(), $this->username ?? null, $this->password ?? null, $this->options + [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
                PDO::ATTR_STRINGIFY_FETCHES => false,
            ]);
        } catch (PDOException $e) {
            throw new RuntimeException('Database connection failed: ' . $e->getMessage(), 0, $e);
        }

        return $this->pdo;
    }

    public function dsn(): string
    {
        return match ($this->driver) {
            'sqlite' => 'sqlite:' . $this->absoluteDatabasePath(),
            'mysql' => sprintf(
                'mysql:host=%s;port=%d;dbname=%s;charset=%s',
                $this->host ?? '127.0.0.1',
                $this->port ?: 3306,
                $this->database,
                $this->charset
            ),
            'pgsql' => sprintf(
                'pgsql:host=%s;port=%d;dbname=%s',
                $this->host ?? '127.0.0.1',
                $this->port ?: 5432,
                $this->database
            ),
            default => throw new RuntimeException("Unsupported DB driver [{$this->driver}]."),
        };
    }

    public function driver(): string
    {
        return $this->driver;
    }

    public function disconnect(): void
    {
        $this->pdo = null;
    }

    /** Quote identifier (table/column) safely for the active driver. */
    public function quoteIdentifier(string $identifier): string
    {
        // Never quote wildcards; only allow simple identifiers + dot table prefix.
        $parts = explode('.', $identifier);
        $quote = $this->driver === 'mysql' ? '`' : '"';

        $quoted = array_map(static function (string $part) use ($quote): string {
            if ($part === '*') {
                return '*';
            }
            return $quote . str_replace($quote, $quote . $quote, $part) . $quote;
        }, $parts);

        return implode('.', $quoted);
    }

    private function absoluteDatabasePath(): string
    {
        $path = $this->database;
        if ($path === ':memory:') {
            return ':memory:';
        }
        if (preg_match('#^[A-Za-z]:[\\\\/]#', $path) === 1 || str_starts_with($path, '/')) {
            return $path; // already absolute
        }
        $root = \Core\Application::$rootPath ?: getcwd();
        $full = rtrim((string) $root, '/\\') . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);

        // Ensure parent directory exists for sqlite.
        $dir = dirname($full);
        if (! is_dir($dir)) {
            @mkdir($dir, 0777, true);
        }
        return $full;
    }
}

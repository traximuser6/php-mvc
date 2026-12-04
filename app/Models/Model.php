<?php

declare(strict_types=1);

namespace App\Models;

use Core\Database\Connection;
use Core\Database\QueryBuilder;

/**
 * WHY: Base active-record. Table name + PK + CRUD on QueryBuilder.
 * Keep QueryBuilder usable standalone too (it is); this is convenience.
 */
abstract class Model
{
    protected string $table = '';
    protected string $primaryKey = 'id';
    protected array $guarded = ['id'];

    public function __construct(
        public readonly ?Connection $connection = null,
    ) {}

    protected function db(): Connection
    {
        return $this->connection ?? \Core\Application::$instance?->container->make(Connection::class)
            ?? throw new \RuntimeException('No database connection available.');
    }

    protected function newQuery(): QueryBuilder
    {
        return (new QueryBuilder($this->db()))->from($this->table);
    }

    /** @return QueryBuilder */
    public static function query(?Connection $connection = null): QueryBuilder
    {
        $instance = new static($connection);
        return $instance->newQuery();
    }

    public static function table(?Connection $connection = null): QueryBuilder
    {
        return static::query($connection);
    }

    /** @return array<string, mixed>|null */
    public static function find(int|string $id, ?Connection $connection = null): ?array
    {
        return static::query($connection)->where(static::primaryKeyOf($connection), '=', $id)->first();
    }

    /** @return array<int, array<string, mixed>> */
    public static function all(?Connection $connection = null): array
    {
        return static::query($connection)->get();
    }

    /** Memory-efficient streaming of all rows. */
    public static function cursor(?Connection $connection = null): \Generator
    {
        return static::query($connection)->cursor();
    }

    /** @param array<string, mixed> $attributes */
    public static function create(array $attributes, ?Connection $connection = null): int|string
    {
        $instance = new static($connection);
        $attributes = $instance->filterAttributes($attributes);
        return $instance->newQuery()->insertAndGetId($attributes);
    }

    /** @param array<string, mixed> $attributes */
    public function update(int|string $id, array $attributes): int
    {
        $attributes = $this->filterAttributes($attributes);
        $attributes['updated_at'] = date('Y-m-d H:i:s');
        return $this->newQuery()->where($this->primaryKey, '=', $id)->update($attributes);
    }

    public function destroy(int|string $id): int
    {
        return $this->newQuery()->where($this->primaryKey, '=', $id)->delete();
    }

    /** @param array<string, mixed> $attributes */
    private function filterAttributes(array $attributes): array
    {
        foreach ($this->guarded as $key) {
            unset($attributes[$key]);
        }
        return $attributes;
    }

    private static function primaryKeyOf(?Connection $connection): string
    {
        return (new static($connection))->primaryKey;
    }
}

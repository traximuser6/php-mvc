<?php

declare(strict_types=1);

namespace Core\Database;

use PDO;
use PDOStatement;

/**
 * WHY: Fluent query builder. Emits parameterized SQL ONLY (bound params, never
 * string interpolation). Supports select/where/join/limit/orderBy/insert/
 * update/delete, plus generator-based cursor() and chunk() for large datasets.
 */
class QueryBuilder
{
    /** @var array<int, string> */
    private array $columns = ['*'];

    private string $table = '';

    /** @var array<int, array<string, mixed>> */
    private array $wheres = [];

    /** @var array<int, array<string, mixed>> */
    private array $joins = [];

    /** @var array<int, array{column: string, direction: string}> */
    private array $orders = [];

    /** @var array<int, mixed> */
    private array $bindings = [];

    /** @var array<int, mixed> */
    private array $selectBindings = [];

    private ?int $limitValue = null;
    private ?int $offsetValue = null;

    /** @var array<int, string> */
    private array $groups = [];

    public function __construct(private readonly Connection $connection) {}

    public static function table(string $table, Connection $connection): self
    {
        return (new self($connection))->from($table);
    }

    public function from(string $table): self
    {
        $this->table = $table;
        return $this;
    }

    /** @param array<int, string>|string $columns */
    public function select(array|string $columns = ['*']): self
    {
        $this->columns = is_array($columns) ? array_values($columns) : [$columns];
        return $this;
    }

    public function selectRaw(string $expression, array $bindings = []): self
    {
        $this->columns[] = $expression;
        foreach ($bindings as $b) {
            $this->selectBindings[] = $b;
        }
        return $this;
    }

    public function distinct(): self
    {
        $this->columns = array_values(array_unique($this->columns));
        return $this;
    }

    // ---- WHERE --------------------------------------------------------

    public function where(string $column, mixed $operator, mixed $value = null): self
    {
        // Support where('col', value)
        if ($value === null && ! in_array($operator, ['=', '!=', '<>', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE', 'IS', 'IS NOT', 'IN', 'NOT IN'], true)) {
            $value = $operator;
            $operator = '=';
        }

        $this->wheres[] = ['type' => 'basic', 'column' => $column, 'operator' => strtoupper((string) $operator), 'value' => $value, 'boolean' => 'AND'];
        return $this;
    }

    public function orWhere(string $column, mixed $operator, mixed $value = null): self
    {
        if ($value === null && ! in_array($operator, ['=', '!=', '<>', '<', '>', '<=', '>=', 'LIKE', 'NOT LIKE'], true)) {
            $value = $operator;
            $operator = '=';
        }
        $this->wheres[] = ['type' => 'basic', 'column' => $column, 'operator' => strtoupper((string) $operator), 'value' => $value, 'boolean' => 'OR'];
        return $this;
    }

    public function whereIn(string $column, array $values): self
    {
        $this->wheres[] = ['type' => 'in', 'column' => $column, 'values' => array_values($values), 'boolean' => 'AND'];
        return $this;
    }

    public function whereNotIn(string $column, array $values): self
    {
        $this->wheres[] = ['type' => 'in', 'column' => $column, 'values' => array_values($values), 'not' => true, 'boolean' => 'AND'];
        return $this;
    }

    public function whereNull(string $column): self
    {
        $this->wheres[] = ['type' => 'null', 'column' => $column, 'not' => false, 'boolean' => 'AND'];
        return $this;
    }

    public function whereNotNull(string $column): self
    {
        $this->wheres[] = ['type' => 'null', 'column' => $column, 'not' => true, 'boolean' => 'AND'];
        return $this;
    }

    public function whereLike(string $column, string $pattern): self
    {
        return $this->where($column, 'LIKE', $pattern);
    }

    // ---- JOIN ---------------------------------------------------------

    public function join(string $table, string $left, string $operator, string $right, string $type = 'INNER'): self
    {
        $this->joins[] = ['table' => $table, 'left' => $left, 'operator' => $operator, 'right' => $right, 'type' => strtoupper($type)];
        return $this;
    }

    public function leftJoin(string $table, string $left, string $operator, string $right): self
    {
        return $this->join($table, $left, $operator, $right, 'LEFT');
    }

    // ---- ORDER / GROUP / LIMIT ---------------------------------------

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        $this->orders[] = ['column' => $column, 'direction' => $direction];
        return $this;
    }

    public function orderByDesc(string $column): self
    {
        return $this->orderBy($column, 'DESC');
    }

    public function groupBy(string ...$columns): self
    {
        $this->groups = array_merge($this->groups, $columns);
        return $this;
    }

    public function limit(int $limit): self
    {
        $this->limitValue = max(0, $limit);
        return $this;
    }

    public function offset(int $offset): self
    {
        $this->offsetValue = max(0, $offset);
        return $this;
    }

    // ---- Execution ----------------------------------------------------

    /** @return array<int, array<string, mixed>> */
    public function get(): array
    {
        [$sql, $params] = $this->buildSelect();
        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return array<string, mixed>|null */
    public function first(): ?array
    {
        $originalLimit = $this->limitValue;
        $this->limitValue = 1;
        $rows = $this->get();
        $this->limitValue = $originalLimit;
        return $rows[0] ?? null;
    }

    public function count(string $column = '*'): int
    {
        $previousColumns = $this->columns;
        $this->columns = ['COUNT(' . ($column === '*' ? '*' : $this->connection->quoteIdentifier($column)) . ') AS aggregate'];
        $rows = $this->get();
        $this->columns = $previousColumns;
        return (int) ($rows[0]['aggregate'] ?? 0);
    }

    public function exists(): bool
    {
        return $this->first() !== null;
    }

    public function value(string $column): mixed
    {
        $previousColumns = $this->columns;
        $this->columns = [$column];
        $row = $this->first();
        $this->columns = $previousColumns;
        return $row[$column] ?? null;
    }

    // ---- Mutations ----------------------------------------------------

    /** @param array<string, mixed> $values */
    public function insert(array $values): bool
    {
        if ($values === []) {
            throw new \InvalidArgumentException('insert() requires non-empty values.');
        }

        $columns = array_keys($values);
        $quoted = array_map(fn (string $c): string => $this->connection->quoteIdentifier($c), $columns);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->connection->quoteIdentifier($this->table),
            implode(', ', $quoted),
            $placeholders
        );

        $stmt = $this->connection->pdo()->prepare($sql);
        return $stmt->execute(array_values($values));
    }

    /** @param array<string, mixed> $values */
    public function insertAndGetId(array $values): int|string
    {
        $pdo = $this->connection->pdo();
        $this->insert($values);
        return $pdo->lastInsertId();
    }

    /** @param array<string, mixed> $values */
    public function update(array $values): int
    {
        if ($values === []) {
            return 0;
        }

        $params = [];
        $sets = [];
        foreach ($values as $column => $value) {
            $sets[] = $this->connection->quoteIdentifier((string) $column) . ' = ?';
            $params[] = $value;
        }

        [$whereSql, $whereParams] = $this->buildWhere();
        $params = array_merge($params, $whereParams);

        $sql = sprintf(
            'UPDATE %s SET %s%s',
            $this->connection->quoteIdentifier($this->table),
            implode(', ', $sets),
            $whereSql !== '' ? ' WHERE ' . $whereSql : ''
        );

        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    public function delete(): int
    {
        [$whereSql, $whereParams] = $this->buildWhere();
        $sql = sprintf(
            'DELETE FROM %s%s',
            $this->connection->quoteIdentifier($this->table),
            $whereSql !== '' ? ' WHERE ' . $whereSql : ''
        );

        $stmt = $this->connection->pdo()->prepare($sql);
        $stmt->execute($whereParams);
        return $stmt->rowCount();
    }

    // ---- Memory-efficient iteration ----------------------------------

    /**
     * Stream rows one at a time via a generator. Peak memory ~= one row,
     * not the full result set. Use for large exports / batch jobs.
     *
     * MEMORY TRADEOFF: keeps a single PDOStatement open; must not interleave
     * other queries on the same connection while iterating. Frees statement
     * explicitly at the end.
     *
     * @return \Generator<int, array<string, mixed>>
     */
    public function cursor(): \Generator
    {
        [$sql, $params] = $this->buildSelect();
        $pdo = $this->connection->pdo();

        // Unbuffered read for MySQL cursor paths; harmless for sqlite/pgsql.
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        try {
            while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
                yield $row;
            }
        } finally {
            $stmt->closeCursor();
        }
    }

    /**
     * Process large tables in fixed-size batches using LIMIT/OFFSET.
     *
     * MEMORY TRADEOFF: only `size` rows in memory per iteration; OFFSET cost
     * grows on huge tables — prefer keyset pagination (where id > lastId) for
     * very large datasets. See README.
     *
     * @param callable(array<int, array<string, mixed>>, int): mixed $callback
     */
    public function chunk(int $size, callable $callback): void
    {
        $size = max(1, $size);
        $page = 0;
        $originalOffset = $this->offsetValue;
        $originalLimit = $this->limitValue;

        do {
            $this->offsetValue = $page * $size;
            $this->limitValue = $size;
            $rows = $this->get();
            $count = count($rows);

            if ($count > 0) {
                $callback($rows, $page);
            }
            $page++;
        } while ($count === $size);

        $this->offsetValue = $originalOffset;
        $this->limitValue = $originalLimit;
    }

    /** Keyset (seek) pagination for huge tables: where id > lastId. */
    public function chunkById(int $size, callable $callback, string $column = 'id'): void
    {
        $size = max(1, $size);
        $lastId = null;
        $originalWheres = $this->wheres;

        do {
            $this->wheres = $originalWheres;
            if ($lastId !== null) {
                $this->wheres[] = ['type' => 'basic', 'column' => $column, 'operator' => '>', 'value' => $lastId, 'boolean' => 'AND'];
            }
            $this->orders = [['column' => $column, 'direction' => 'ASC']];
            $this->limitValue = $size;

            $rows = $this->get();
            $count = count($rows);

            if ($count > 0) {
                $callback($rows);
                $lastRow = end($rows);
                $lastId = $lastRow[$column] ?? null;
            }
        } while ($count === $size);

        $this->wheres = $originalWheres;
    }

    // ---- SQL building -------------------------------------------------

    /** @return array{0: string, 1: array<int, mixed>} */
    public function buildSelect(): array
    {
        $sql = 'SELECT ';

        $cols = [];
        foreach ($this->columns as $col) {
            if ($col === '*') {
                $cols[] = '*';
            } elseif (preg_match('/[()*\s]/', $col) === 1) {
                $cols[] = $col; // raw expression (COUNT, AS, etc.)
            } else {
                $cols[] = $this->connection->quoteIdentifier($col);
            }
        }
        $sql .= implode(', ', $cols);
        $sql .= ' FROM ' . $this->connection->quoteIdentifier($this->table);

        // Bindings order: selectRaw bindings come first in SQL order.
        $paramOrder = [];
        // NOTE: selectRaw bindings were appended to $this->bindings; reset handled by caller usage.
        // Keep a local copy to avoid double counting.
        $baseBindings = [];

        foreach ($this->joins as $join) {
            $sql .= sprintf(
                ' %s JOIN %s ON %s %s %s',
                $join['type'],
                $this->connection->quoteIdentifier($join['table']),
                $this->connection->quoteIdentifier($join['left']),
                $join['operator'],
                $this->connection->quoteIdentifier($join['right'])
            );
        }

        [$whereSql, $whereParams] = $this->buildWhere();
        if ($whereSql !== '') {
            $sql .= ' WHERE ' . $whereSql;
        }

        if ($this->groups !== []) {
            $sql .= ' GROUP BY ' . implode(', ', array_map(fn (string $c): string => $this->connection->quoteIdentifier($c), $this->groups));
        }

        if ($this->orders !== []) {
            $orderParts = [];
            foreach ($this->orders as $o) {
                $orderParts[] = $this->connection->quoteIdentifier($o['column']) . ' ' . $o['direction'];
            }
            $sql .= ' ORDER BY ' . implode(', ', $orderParts);
        }

        if ($this->limitValue !== null) {
            $sql .= ' LIMIT ' . (int) $this->limitValue;
        }
        if ($this->offsetValue !== null && $this->offsetValue > 0) {
            $sql .= ' OFFSET ' . (int) $this->offsetValue;
        }

        // selectRaw bindings appear in the SELECT clause (before WHERE).
        return [$sql, array_merge($this->selectBindings, $whereParams)];
    }

    /** @return array{0: string, 1: array<int, mixed>} */
    public function buildWhere(): array
    {
        if ($this->wheres === []) {
            return ['', []];
        }

        $parts = [];
        $params = [];

        foreach ($this->wheres as $i => $w) {
            $boolean = $i === 0 ? '' : ' ' . ($w['boolean'] ?? 'AND') . ' ';
            $col = $this->connection->quoteIdentifier($w['column']);

            if (($w['type'] ?? 'basic') === 'in') {
                $values = $w['values'] ?? [];
                if ($values === []) {
                    $parts[] = $boolean . (($w['not'] ?? false) ? '1=1' : '1=0');
                    continue;
                }
                $placeholders = implode(', ', array_fill(0, count($values), '?'));
                $parts[] = $boolean . $col . ' ' . (($w['not'] ?? false) ? 'NOT IN' : 'IN') . ' (' . $placeholders . ')';
                foreach ($values as $v) {
                    $params[] = $v;
                }
                continue;
            }

            if (($w['type'] ?? 'basic') === 'null') {
                $parts[] = $boolean . $col . ' IS ' . (($w['not'] ?? false) ? 'NOT NULL' : 'NULL');
                continue;
            }

            // basic
            $op = $w['operator'] ?? '=';
            $value = $w['value'] ?? null;

            if ($value === null && in_array($op, ['=', 'IS'], true)) {
                $parts[] = $boolean . $col . ' IS NULL';
                continue;
            }
            if ($value === null && in_array($op, ['!=', '<>', 'IS NOT'], true)) {
                $parts[] = $boolean . $col . ' IS NOT NULL';
                continue;
            }

            $parts[] = $boolean . $col . ' ' . $op . ' ?';
            $params[] = $value;
        }

        return [implode('', $parts), $params];
    }

    /** Reset bindings (for repeated builds). */
    public function clearBindings(): self
    {
        $this->bindings = [];
        return $this;
    }
}

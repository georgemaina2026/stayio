<?php

declare(strict_types=1);

namespace Stayio\Core;

use PDO;
use RuntimeException;
use Stayio\Core\Exceptions\HttpException;

/**
 * Thin PDO facade. One connection per request.
 */
final class DB
{
    private static ?PDO $pdo = null;
    private static int $transactionDepth = 0;

    public static function connection(): PDO
    {
        if (self::$pdo instanceof PDO) {
            return self::$pdo;
        }

        $config = config('database');

        /*
         * Refuse rather than attempt a passwordless connection.
         *
         * There is no default password in config/database.php on purpose, so an
         * unconfigured host arrives here with an empty one. Left alone, PDO
         * reports "Access denied for user", which reads as wrong credentials
         * and sends whoever is deploying to check the password they set — when
         * the actual problem is that nothing is reading it.
         *
         * HttpException so the message survives with debug off: a
         * misconfiguration nobody can see is the failure mode this whole file
         * is trying to avoid.
         */
        if (($config['password'] ?? '') === '') {
            throw new HttpException(
                'The database password is not configured. Copy '
                . 'api/config/local.example.php to api/config/local.php and set '
                . 'database.password, or set STAYIO_DB_PASS in the environment.',
                500
            );
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['database'],
            $config['charset']
        );

        return self::$pdo = new PDO(
            $dsn,
            $config['username'],
            $config['password'],
            $config['options']
        );
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function select(string $sql, array $bindings = []): array
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($bindings);

        return $statement->fetchAll();
    }

    public static function selectOne(string $sql, array $bindings = []): ?array
    {
        $row = self::select($sql, $bindings)[0] ?? null;

        return $row ?: null;
    }

    /**
     * @return int Rows affected.
     */
    public static function statement(string $sql, array $bindings = []): int
    {
        $statement = self::connection()->prepare($sql);
        $statement->execute($bindings);

        return $statement->rowCount();
    }

    public static function insert(string $table, array $values): int
    {
        $columns      = array_keys($values);
        $placeholders = array_map(static fn (string $c): string => ':' . $c, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $table,
            implode(', ', $columns),
            implode(', ', $placeholders)
        );

        self::statement($sql, $values);

        return (int) self::connection()->lastInsertId();
    }

    public static function update(string $table, array $values, string $where, array $bindings = []): int
    {
        $assignments = [];

        foreach (array_keys($values) as $column) {
            $assignments[] = $column . ' = :set_' . $column;
        }

        $params = [];

        foreach ($values as $column => $value) {
            $params['set_' . $column] = $value;
        }

        return self::statement(
            sprintf('UPDATE %s SET %s WHERE %s', $table, implode(', ', $assignments), $where),
            $params + $bindings
        );
    }

    /**
     * Nestable transaction. Inner calls join the outer one rather than throwing,
     * so a service can be called standalone or inside a larger unit of work.
     */
    public static function transaction(callable $work): mixed
    {
        self::beginTransaction();

        try {
            $result = $work();
            self::commit();

            return $result;
        } catch (\Throwable $e) {
            self::rollBack();

            throw $e;
        }
    }

    public static function beginTransaction(): void
    {
        if (self::$transactionDepth === 0) {
            self::connection()->beginTransaction();
        }

        self::$transactionDepth++;
    }

    public static function commit(): void
    {
        if (self::$transactionDepth === 0) {
            throw new RuntimeException('commit() with no active transaction');
        }

        if (--self::$transactionDepth === 0) {
            self::connection()->commit();
        }
    }

    public static function rollBack(): void
    {
        if (self::$transactionDepth === 0) {
            return;
        }

        self::$transactionDepth = 0;

        if (self::connection()->inTransaction()) {
            self::connection()->rollBack();
        }
    }
}

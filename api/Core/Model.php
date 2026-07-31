<?php

declare(strict_types=1);

namespace Stayio\Core;

use Stayio\Core\Exceptions\HttpException;

/**
 * Minimal table gateway. Deliberately not an ORM: the KDS queries are
 * aggregate-heavy and read better as SQL in the service layer. This exists so
 * the common find/create/update path is not retyped in every service.
 */
abstract class Model
{
    /** Table name. */
    protected static string $table = '';

    /** Columns writable through create()/update(). */
    protected static array $fillable = [];

    public static function table(): string
    {
        return static::$table;
    }

    public static function find(int $id): ?array
    {
        return DB::selectOne(
            sprintf('SELECT * FROM %s WHERE id = ?', static::$table),
            [$id]
        );
    }

    public static function findOrFail(int $id): array
    {
        $row = static::find($id);

        if ($row === null) {
            throw HttpException::notFound(static::label() . ' ' . $id);
        }

        return $row;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function where(string $column, mixed $value): array
    {
        return DB::select(
            sprintf('SELECT * FROM %s WHERE %s = ?', static::$table, $column),
            [$value]
        );
    }

    public static function create(array $values): int
    {
        return DB::insert(static::$table, static::filter($values));
    }

    public static function updateById(int $id, array $values): int
    {
        return DB::update(static::$table, static::filter($values), 'id = :where_id', ['where_id' => $id]);
    }

    /**
     * Drop anything not declared fillable so a stray request field cannot write
     * to a column it has no business touching.
     */
    protected static function filter(array $values): array
    {
        if (static::$fillable === []) {
            return $values;
        }

        return array_intersect_key($values, array_flip(static::$fillable));
    }

    protected static function label(): string
    {
        $parts = explode('\\', static::class);

        return end($parts);
    }
}

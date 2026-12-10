<?php

namespace App\Support;

use Illuminate\Contracts\Database\Query\Builder;

/**
 * "Contains" searches with LIKE that treat % and _ in the term literally,
 * the same on MySQL and SQLite.
 *
 * The escape character is '!', not a backslash: in a MySQL string literal
 * '\' escapes the closing quote, so `ESCAPE '\'` is a syntax error there
 * (while SQLite, which the tests run on, accepts it).
 */
final class Like
{
    public static function contains(Builder $query, string $column, string $term): void
    {
        $query->whereRaw("{$column} LIKE ? ESCAPE '!'", [self::pattern($term)]);
    }

    public static function pattern(string $term): string
    {
        return '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';
    }
}

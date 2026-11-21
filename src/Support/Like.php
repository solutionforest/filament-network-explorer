<?php

declare(strict_types=1);

namespace SolutionForest\FilamentNetworkExplorer\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\Expression;

/**
 * Literal substring / prefix LIKE matching.
 *
 * `!` is the escape character because a backslash needs different quoting on
 * MySQL, Postgres and SQLite, while `ESCAPE '!'` is read the same everywhere.
 */
final class Like
{
    public static function escape(string $term): string
    {
        return str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term);
    }

    public static function contains(string $term): string
    {
        return '%'.self::escape($term).'%';
    }

    public static function prefix(string $term): string
    {
        return self::escape($term).'%';
    }

    /**
     * @template TBuilder of Builder|EloquentBuilder<*>
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function where(Builder|EloquentBuilder $query, string $column, string $pattern, string $boolean = 'and'): Builder|EloquentBuilder
    {
        $query->where($column, 'like', new Expression("? ESCAPE '!'"), $boolean);
        $query->addBinding($pattern, 'where');

        return $query;
    }

    /**
     * @template TBuilder of Builder|EloquentBuilder<*>
     *
     * @param  TBuilder  $query
     * @return TBuilder
     */
    public static function orWhere(Builder|EloquentBuilder $query, string $column, string $pattern): Builder|EloquentBuilder
    {
        return self::where($query, $column, $pattern, 'or');
    }
}

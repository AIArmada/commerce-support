<?php

declare(strict_types=1);

namespace AIArmada\CommerceSupport\Support;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class LikeSearch
{
    /** @return literal-string */
    public static function escapeClause(): string
    {
        return "ESCAPE '\\'";
    }

    public static function escape(string $value): string
    {
        return addcslashes($value, '\\%_');
    }

    public static function contains(string $value): string
    {
        return '%' . self::escape($value) . '%';
    }

    public static function startsWith(string $value): string
    {
        return self::escape($value) . '%';
    }

    public static function endsWith(string $value): string
    {
        return '%' . self::escape($value);
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     * @return EloquentBuilder<*>|QueryBuilder
     */
    public static function whereLike(EloquentBuilder | QueryBuilder $query, string $column, string $pattern, string $boolean = 'and'): EloquentBuilder | QueryBuilder
    {
        $query->whereRaw(new IdentifierExpression('%s ILIKE ? ' . self::escapeClause(), [$column]), [$pattern], $boolean);

        return $query;
    }

    /**
     * @param  EloquentBuilder<*>|QueryBuilder  $query
     * @return EloquentBuilder<*>|QueryBuilder
     */
    public static function orWhereLike(EloquentBuilder | QueryBuilder $query, string $column, string $pattern): EloquentBuilder | QueryBuilder
    {
        return self::whereLike($query, $column, $pattern, 'or');
    }
}

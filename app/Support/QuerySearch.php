<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Builder;

class QuerySearch
{
    /**
     * Apply a case-insensitive LIKE predicate across one or more columns (PostgreSQL/MySQL/SQLite safe).
     *
     * @param  array<int, string>  $columns
     */
    public static function whereLike(Builder $query, array $columns, string $term): Builder
    {
        $pattern = '%'.mb_strtolower(trim($term), 'UTF-8').'%';

        return $query->where(function (Builder $sub) use ($columns, $pattern) {
            foreach ($columns as $index => $column) {
                $method = $index === 0 ? 'whereRaw' : 'orWhereRaw';
                $sub->{$method}("LOWER({$column}) LIKE ?", [$pattern]);
            }
        });
    }

    public static function pattern(string $term): string
    {
        return '%'.mb_strtolower(trim($term), 'UTF-8').'%';
    }
}

<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Database\Query\Expression;
use Illuminate\Support\Facades\DB;

/**
 * Driver-aware SQL idioms.
 *
 * InfoShop runs on MySQL/MariaDB (hosted installs) and on SQLite (the
 * desktop launcher). A few idioms differ between the two; every controller
 * goes through this helper so that both drivers behave the same way:
 * concatenation, case-insensitive search and case-insensitive sorting.
 */
class Sql
{
    /**
     * The collation that makes SQLite sort like MySQL's utf8mb4_unicode_ci.
     *
     * It is registered on the connection by SqliteCollation.
     */
    public const UNICODE_CI = 'UNICODE_CI';

    /**
     * Is the given connection (or the default one) SQLite?
     */
    public static function isSqlite(?Connection $connection = null): bool
    {
        return self::driverName($connection) === 'sqlite';
    }

    /**
     * The driver of the given connection (or the default one).
     */
    public static function driverName(?Connection $connection = null): string
    {
        return ($connection ?? DB::connection())->getDriverName();
    }

    /**
     * Concatenates SQL fragments: `||` on SQLite, CONCAT() on MySQL/MariaDB.
     *
     * The parts are SQL fragments (column names and quoted literals); a
     * plain string is taken as-is, so `Sql::concat("'Sale #'", 'sales.invoice_number')`
     * works on both drivers. A plain `||` would fail on a MySQL without
     * PIPES_AS_CONCAT, and CONCAT() needs SQLite 3.44+.
     */
    public static function concat(string|Expression ...$parts): Expression
    {
        $grammar = DB::connection()->getQueryGrammar();

        $raw = array_map(
            static fn ($part) => $part instanceof Expression ? (string) $part->getValue($grammar) : $part,
            $parts
        );

        if (self::isSqlite()) {
            return new Expression('(' . implode(' || ', $raw) . ')');
        }

        return new Expression('CONCAT(' . implode(', ', $raw) . ')');
    }

    /**
     * A label like " [2026-01-31] - Product name", on both drivers.
     */
    public static function dateLabel(string $dateColumn, string $textColumn): string
    {
        return self::raw(self::concat(
            "' ['",
            self::date($dateColumn),
            "'] - '",
            self::safeColumn($textColumn)
        ));
    }

    /**
     * An expression as plain SQL, for DB::raw() or string building.
     */
    public static function raw(Expression $expression): string
    {
        return (string) $expression->getValue(DB::connection()->getQueryGrammar());
    }

    /**
     * An expression with a select alias, ready for a select list.
     */
    public static function as(Expression $expression, string $alias): Expression
    {
        return new Expression(self::raw($expression) . ' as ' . self::safeColumn($alias));
    }

    /**
     * Adds a case-insensitive "contains" (or "starts with") condition.
     *
     * SQLite only folds ASCII letters in LIKE, while MySQL's utf8mb4_unicode_ci
     * is case- and accent-insensitive. LOWER() on both sides gives the same
     * results on both drivers for the letters mb_strtolower knows.
     */
    public static function whereLike(
        EloquentBuilder|QueryBuilder $query,
        string $column,
        string $term,
        string $boolean = 'and',
        bool $prefix = false,
    ): void {
        $pattern = ($prefix ? '' : '%') . mb_strtolower(trim($term)) . '%';

        $query->whereRaw('LOWER(' . self::safeColumn($column) . ') LIKE ?', [$pattern], $boolean);
    }

    /**
     * Sorts by a text column the way MySQL sorts it: case-insensitively.
     *
     * On SQLite the column is sorted with the UNICODE_CI collation; on
     * MySQL/MariaDB the column collation already does it.
     */
    public static function orderByCi(
        EloquentBuilder|QueryBuilder $query,
        string $column,
        string $direction = 'asc',
    ): void {
        $column = self::safeColumn($column);
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';

        if (self::isSqlite(self::connectionOf($query))) {
            SqliteCollation::register(self::connectionOf($query));
            $query->orderByRaw($column . ' COLLATE ' . self::UNICODE_CI . ' ' . $direction);

            return;
        }

        $query->orderBy($column, $direction);
    }

    /**
     * Formats a date as Y-m-d on both drivers.
     */
    public static function date(string $column): Expression
    {
        $column = self::safeColumn($column);

        if (self::isSqlite()) {
            return new Expression("strftime('%Y-%m-%d', {$column})");
        }

        return new Expression("DATE_FORMAT({$column}, '%Y-%m-%d')");
    }

    /**
     * The connection a query builder runs on.
     */
    protected static function connectionOf(EloquentBuilder|QueryBuilder $query): Connection
    {
        $builder = $query instanceof EloquentBuilder ? $query->getQuery() : $query;

        return $builder->getConnection();
    }

    /**
     * Columns are written by the code, never by the user; this only keeps a
     * typo from turning into SQL.
     */
    protected static function safeColumn(string $column): string
    {
        if (! preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $column)) {
            throw new \InvalidArgumentException("Not a column name: {$column}");
        }

        return $column;
    }
}

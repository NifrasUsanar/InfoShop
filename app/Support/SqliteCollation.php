<?php

namespace App\Support;

use Illuminate\Database\Connection;
use WeakMap;

/**
 * The SQLite side of MySQL's utf8mb4_unicode_ci.
 *
 * SQLite only knows a few collations of its own (BINARY, NOCASE, RTRIM),
 * and none of them folds the case the way MySQL does. InfoShop registers
 * UNICODE_CI on the connection, so a sort by name reads the same on both
 * drivers.
 */
class SqliteCollation
{
    /**
     * The connections whose PDO already carry the collation.
     */
    protected static ?WeakMap $registered = null;

    /**
     * Registers the collation on a SQLite connection.
     *
     * Registering twice is harmless, but the PDO is remembered, so the
     * (comparatively expensive) setup only happens once per connection.
     */
    public static function register(?Connection $connection = null): void
    {
        $connection ??= \Illuminate\Support\Facades\DB::connection();

        if ($connection->getDriverName() !== 'sqlite') {
            return;
        }

        try {
            $pdo = $connection->getPdo();
        } catch (\Throwable $e) {
            // The database file may not exist yet (a fresh install); the
            // collation is registered on the next connection instead.
            return;
        }

        if (! $pdo instanceof \PDO) {
            return;
        }

        self::$registered ??= new WeakMap();

        if (self::$registered->offsetExists($pdo)) {
            return;
        }

        $pdo->sqliteCreateCollation(Sql::UNICODE_CI, [self::class, 'compare']);

        self::$registered[$pdo] = true;
    }

    /**
     * Compares two strings the way MySQL's utf8mb4_unicode_ci does.
     *
     * The intl extension gives the same order as MySQL (case- and
     * accent-insensitive); without it the comparison falls back to a plain
     * case-insensitive one.
     */
    public static function compare(mixed $left, mixed $right): int
    {
        $left = (string) $left;
        $right = (string) $right;

        if (class_exists(\Collator::class)) {
            $collator = new \Collator('root');
            $collator->setStrength(\Collator::PRIMARY);

            return (int) $collator->compare($left, $right);
        }

        return strcmp(mb_strtolower($left), mb_strtolower($right));
    }
}

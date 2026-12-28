<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Driver-aware database backups.
 *
 * MySQL/MariaDB installs keep the long-standing SQL dump (a text file that
 * can be imported with mysql/phpMyAdmin). SQLite is a single file: the
 * backup checkpoints the write-ahead log and copies that file, which is the
 * documented restore path (replace the file while the app is stopped).
 */
class DatabaseBackup
{
    /**
     * The driver of the default connection.
     */
    public static function driver(): string
    {
        return DB::connection()->getDriverName();
    }

    public static function isSqlite(): bool
    {
        return self::driver() === 'sqlite';
    }

    /**
     * The absolute path of the SQLite database file, or null when the
     * connection is not a file-backed SQLite one (e.g. :memory:).
     */
    public static function sqlitePath(): ?string
    {
        $database = (string) DB::connection()->getDatabaseName();

        if ($database === '' || $database === ':memory:' || str_contains($database, 'mode=memory')) {
            return null;
        }

        return realpath($database) ?: $database;
    }

    /**
     * Flushes the write-ahead log into the database file.
     *
     * After this the .sqlite file alone is a complete copy of the data; the
     * -wal/-shm files are only interesting when something else is writing.
     */
    public static function checkpoint(): void
    {
        if (! self::isSqlite()) {
            return;
        }

        try {
            DB::statement('PRAGMA wal_checkpoint(TRUNCATE)');
        } catch (\Throwable $e) {
            // Not fatal: the file is still copied, only the log is not merged.
            \Illuminate\Support\Facades\Log::warning('SQLite checkpoint failed: ' . $e->getMessage());
        }
    }

    /**
     * The files that make up the database right now.
     *
     * @return array<int, string>
     */
    public static function sqliteFiles(): array
    {
        $path = self::sqlitePath();

        if ($path === null) {
            return [];
        }

        return array_values(array_filter([
            $path,
            $path . '-wal',
            $path . '-shm',
        ], static fn (string $file) => is_file($file)));
    }

    /**
     * Copies the SQLite database (after a checkpoint) to `$destination`.
     *
     * @return string the destination path
     */
    public static function copySqliteTo(string $destination): string
    {
        $source = self::sqlitePath();

        if ($source === null || ! is_file($source)) {
            throw new \RuntimeException('The SQLite database file could not be found.');
        }

        self::checkpoint();

        if (! @copy($source, $destination)) {
            throw new \RuntimeException('The SQLite database could not be copied to ' . $destination);
        }

        return $destination;
    }

    /**
     * The names of the tables in the current database.
     *
     * `Schema::getTables()` hands the table list back as plain arrays in
     * Laravel 11 and as objects in Laravel 10 and older, so the name is
     * read from whichever shape arrives - casting to an array covers both.
     * (The rest of the app already reads it this way, see
     * `UpgradeController::getDatabaseTables`.)
     *
     * @return array<int, string>
     */
    public static function tableNames(): array
    {
        $names = [];

        foreach (Schema::getTables() as $table) {
            $name = ((array) $table)['name'] ?? null;

            if (is_string($name) && $name !== '') {
                $names[] = $name;
            }
        }

        return $names;
    }

    /**
     * Builds the SQL dump of a MySQL/MariaDB database.
     *
     * The table list comes from the schema builder (Schema::getTables()), not
     * from `SHOW TABLES`, so the same code also runs on a connection where
     * that statement is not available.
     */
    public static function dumpSql(): string
    {
        if (! in_array(self::driver(), ['mysql', 'mariadb'], true)) {
            throw new \RuntimeException(
                'The SQL dump is only available for MySQL/MariaDB. A SQLite '
                . 'installation backs up the database file instead.'
            );
        }

        $sql = "SET FOREIGN_KEY_CHECKS=0;\n\n";

        foreach (self::tableNames() as $tableName) {
            $sql .= "DROP TABLE IF EXISTS `{$tableName}`;\n";

            $createTable = DB::select('SHOW CREATE TABLE ' . self::quote($tableName));

            $statement = $createTable[0]->{'Create Table'} ?? null;

            if (! is_string($statement) || $statement === '') {
                // A table that cannot be read must not be left out of the
                // dump: an archive that silently misses a table restores
                // into an incomplete database.
                throw new \RuntimeException(
                    'The table `' . $tableName . '` could not be dumped.'
                );
            }

            $sql .= $statement . ";\n\n";

            $rows = DB::table($tableName)->get();

            foreach ($rows as $row) {
                $row = (array) $row;
                $columns = '`' . implode('`,`', array_keys($row)) . '`';
                $values = implode(', ', array_map([self::class, 'quoteValue'], array_values($row)));
                $sql .= "INSERT INTO `{$tableName}` ({$columns}) VALUES ({$values});\n";
            }

            $sql .= "\n\n";
        }

        return $sql . "SET FOREIGN_KEY_CHECKS=1;\n";
    }

    /**
     * A value as an SQL literal.
     */
    public static function quoteValue(mixed $value): string
    {
        if ($value === null) {
            return 'NULL';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        return "'" . addslashes((string) $value) . "'";
    }

    /**
     * Quotes an identifier with backticks.
     */
    protected static function quote(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }
}

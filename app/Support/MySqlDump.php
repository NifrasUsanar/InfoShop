<?php

namespace App\Support;

use Generator;
use PDO;
use PDOException;
use RuntimeException;

/**
 * A MySQL/MariaDB dump written in PHP.
 *
 * Shared hosting usually has no `mysqldump` binary, and `exec()` is often
 * disabled as well, so the dump is built from what the server itself hands
 * out: `SHOW CREATE TABLE` for the structure and a streamed `SELECT` for the
 * rows. The result is a plain .sql file that phpMyAdmin or `mysql < file`
 * imports.
 *
 * The dump can cover the app's own database (the backup archive) or every
 * database the MySQL user is allowed to see (a full move to another host).
 */
class MySqlDump
{
    /**
     * The schemas that belong to the server itself and never to an
     * application.
     */
    public const SYSTEM_DATABASES = ['information_schema', 'performance_schema', 'mysql', 'sys'];

    /**
     * How many rows go into one INSERT statement.
     */
    protected const ROWS_PER_INSERT = 200;

    /**
     * The column types that are written as a bare number.
     */
    protected const NUMERIC_TYPES = '/^(tinyint|smallint|mediumint|int|integer|bigint|decimal|numeric|float|double|real|bit|year)/i';

    /**
     * A connection to the app's MySQL server.
     *
     * A fresh PDO connection is used instead of the framework's one: the
     * dump reads every database of the server, not just the one the app
     * runs on, and it streams its rows so a big table never has to fit in
     * memory.
     */
    public static function connection(): PDO
    {
        $config = config('database.connections.' . config('database.default'));

        if (! is_array($config) || ! in_array($config['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            $config = config('database.connections.mysql');
        }

        if (! is_array($config) || ! in_array($config['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            throw new RuntimeException('The MySQL connection is not configured.');
        }

        $charset = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($config['charset'] ?? 'utf8mb4')) ?: 'utf8mb4';
        $database = (string) ($config['database'] ?? '');

        if (isset($config['unix_socket']) && $config['unix_socket'] !== '') {
            $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=%s', $config['unix_socket'], $database, $charset);
        } else {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $config['host'] ?? '127.0.0.1',
                $config['port'] ?? 3306,
                $database,
                $charset
            );
        }

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        // Unbuffered reads hand the rows over one at a time, so the dump
        // streams instead of building the whole table in memory.
        if (defined('PDO::MYSQL_ATTR_USE_BUFFERED_QUERY')) {
            $options[PDO::MYSQL_ATTR_USE_BUFFERED_QUERY] = false;
        }

        try {
            $pdo = new PDO($dsn, (string) ($config['username'] ?? ''), (string) ($config['password'] ?? ''), $options);
        } catch (PDOException $e) {
            throw new RuntimeException('The database server could not be reached: ' . $e->getMessage(), 0, $e);
        }

        $pdo->exec("SET NAMES '{$charset}'");

        return $pdo;
    }

    /**
     * The name of the database the connection is using.
     */
    public static function currentDatabase(PDO $pdo): string
    {
        $statement = $pdo->query('SELECT DATABASE()');
        $name = (string) $statement->fetchColumn();
        $statement->closeCursor();

        return $name;
    }

    /**
     * The databases the MySQL user is allowed to see.
     *
     * @return array<int, string>
     */
    public static function databases(PDO $pdo, bool $includeSystem = false): array
    {
        $names = [];

        foreach ($pdo->query('SHOW DATABASES')->fetchAll(PDO::FETCH_NUM) as $row) {
            $name = (string) $row[0];

            if ($name === '') {
                continue;
            }

            if (! $includeSystem && in_array(strtolower($name), self::SYSTEM_DATABASES, true)) {
                continue;
            }

            $names[] = $name;
        }

        return $names;
    }

    /**
     * The tables and views of a database, keyed by name.
     *
     * @return array<string, string> name => BASE TABLE | VIEW
     */
    public static function tables(PDO $pdo, string $database): array
    {
        $pdo->exec('USE ' . self::quoteIdentifier($database));

        $tables = [];

        foreach ($pdo->query('SHOW FULL TABLES')->fetchAll(PDO::FETCH_NUM) as $row) {
            $tables[(string) $row[0]] = (string) ($row[1] ?? 'BASE TABLE');
        }

        return $tables;
    }

    /**
     * The whole dump of several databases as a stream of SQL chunks.
     *
     * @param  array<int, string>  $databases
     */
    public static function dump(PDO $pdo, array $databases): Generator
    {
        yield "-- InfoShop database export\n";
        yield '-- Generated: ' . date('Y-m-d H:i:s') . "\n";
        yield '-- Server: ' . self::serverVersion($pdo) . "\n";
        yield '-- Databases: ' . implode(', ', $databases) . "\n\n";
        yield "SET NAMES utf8mb4;\n";
        yield "SET FOREIGN_KEY_CHECKS=0;\n";
        yield "SET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n";
        yield "START TRANSACTION;\n\n";

        foreach ($databases as $database) {
            yield from self::dumpDatabase($pdo, $database);
        }

        yield "COMMIT;\n";
        yield "SET FOREIGN_KEY_CHECKS=1;\n";
    }

    /**
     * The dump of one database.
     *
     * When $withCreate is true the dump can be imported on its own: it
     * creates the database and selects it. The backup archive leaves it out,
     * because its dump is imported into the database that is already there.
     */
    public static function dumpDatabase(PDO $pdo, string $database, bool $withCreate = true): Generator
    {
        $quoted = self::quoteIdentifier($database);

        yield "--\n-- Database: {$database}\n--\n\n";

        if ($withCreate) {
            yield "CREATE DATABASE IF NOT EXISTS {$quoted} DEFAULT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;\n";
            yield "USE {$quoted};\n\n";
        }

        $views = [];

        foreach (self::tables($pdo, $database) as $table => $type) {
            if (strtoupper($type) === 'VIEW') {
                // A view can read from a table that is dumped later, so the
                // views come after the tables.
                $views[] = $table;

                continue;
            }

            yield from self::dumpTable($pdo, $table);
            yield "\n";
        }

        foreach ($views as $view) {
            yield from self::dumpView($pdo, $view);
        }
    }

    /**
     * The structure and the rows of one table.
     */
    public static function dumpTable(PDO $pdo, string $table, bool $withData = true): Generator
    {
        $quoted = self::quoteIdentifier($table);

        $create = $pdo->query('SHOW CREATE TABLE ' . $quoted)->fetch(PDO::FETCH_NUM);
        $statement = $create[1] ?? null;

        if (! is_string($statement) || $statement === '') {
            // A table that cannot be read must not be left out of the dump:
            // an archive that silently misses a table restores into an
            // incomplete database.
            throw new RuntimeException("The table `{$table}` could not be dumped.");
        }

        yield "DROP TABLE IF EXISTS {$quoted};\n";
        yield $statement . ";\n\n";

        if (! $withData) {
            return;
        }

        $numeric = self::numericColumns($pdo, $table);

        $select = $pdo->query('SELECT * FROM ' . $quoted);

        $columns = null;
        $values = [];

        while (($row = $select->fetch(PDO::FETCH_ASSOC)) !== false) {
            if ($columns === null) {
                $columns = array_keys($row);
            }

            $values[] = '(' . implode(', ', array_map(
                static fn ($column) => self::value($row[$column] ?? null, $numeric[$column] ?? false),
                $columns
            )) . ')';

            if (count($values) >= self::ROWS_PER_INSERT) {
                yield self::insertStatement($quoted, $columns, $values);
                $values = [];
            }
        }

        if ($values !== []) {
            yield self::insertStatement($quoted, $columns, $values);
        }
    }

    /**
     * The definition of one view.
     */
    public static function dumpView(PDO $pdo, string $view): Generator
    {
        $quoted = self::quoteIdentifier($view);

        $row = $pdo->query('SHOW CREATE VIEW ' . $quoted)->fetch(PDO::FETCH_NUM);
        $statement = $row[1] ?? null;

        if (! is_string($statement) || $statement === '') {
            return;
        }

        // The definer of the exporting server rarely exists on the target
        // server, so the view belongs to whoever imports the dump.
        $statement = preg_replace('/DEFINER=`[^`]*`@`[^`]*`/', 'DEFINER=CURRENT_USER', $statement) ?? $statement;
        $statement = preg_replace('/^CREATE\s+/', 'CREATE OR REPLACE ', $statement, 1) ?? $statement;

        yield "DROP VIEW IF EXISTS {$quoted};\n";
        yield $statement . ";\n\n";
    }

    /**
     * A value as an SQL literal.
     *
     * The escaping follows what MySQL expects inside a string literal: the
     * backslash itself, the quote, the newline, the carriage return, the NUL
     * byte and Ctrl-Z. `addslashes()` is not enough - it leaves the newline
     * and the Ctrl-Z alone, and both break the import.
     */
    public static function value(mixed $value, bool $numeric = false): string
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

        $string = (string) $value;

        if ($numeric && is_numeric($string)) {
            return $string;
        }

        return "'" . self::escapeString($string) . "'";
    }

    /**
     * A string as the inside of an SQL string literal.
     */
    public static function escapeString(string $value): string
    {
        return str_replace(
            ['\\', "\0", "\n", "\r", "'", '"', "\x1a"],
            ['\\\\', '\\0', '\\n', '\\r', "\\'", '\\"', '\\Z'],
            $value
        );
    }

    /**
     * An identifier in backticks.
     */
    public static function quoteIdentifier(string $identifier): string
    {
        return '`' . str_replace('`', '``', $identifier) . '`';
    }

    /**
     * The columns of a table that hold a number.
     *
     * @return array<string, bool>
     */
    protected static function numericColumns(PDO $pdo, string $table): array
    {
        $numeric = [];

        foreach ($pdo->query('SHOW COLUMNS FROM ' . self::quoteIdentifier($table))->fetchAll(PDO::FETCH_ASSOC) as $column) {
            $name = (string) ($column['Field'] ?? '');
            $type = (string) ($column['Type'] ?? '');

            $numeric[$name] = (bool) preg_match(self::NUMERIC_TYPES, $type);
        }

        return $numeric;
    }

    /**
     * One INSERT statement for a batch of rows.
     *
     * @param  array<int, string>  $columns
     * @param  array<int, string>  $values
     */
    protected static function insertStatement(string $table, array $columns, array $values): string
    {
        $columns = '`' . implode('`,`', $columns) . '`';

        return "INSERT INTO {$table} ({$columns}) VALUES\n" . implode(",\n", $values) . ";\n";
    }

    /**
     * The server version, for the header of the dump.
     */
    protected static function serverVersion(PDO $pdo): string
    {
        try {
            $version = $pdo->query('SELECT VERSION()')->fetchColumn();

            return is_string($version) ? $version : 'MySQL';
        } catch (PDOException) {
            return 'MySQL';
        }
    }
}

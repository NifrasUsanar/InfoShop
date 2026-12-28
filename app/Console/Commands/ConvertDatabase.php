<?php

namespace App\Console\Commands;

use App\Support\SqliteCollation;
use Illuminate\Console\Command;
use Illuminate\Database\Connection;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

/**
 * Copies the data of one database into another: MySQL/MariaDB <-> SQLite.
 *
 * The target is built by the application's own migrations, so both sides have
 * exactly the schema this version of InfoShop expects; then every table is
 * copied in chunks inside one transaction, and the row counts are compared
 * at the end. Nothing on the source side is touched.
 *
 * Restoring a SQLite backup is a file replacement (stop the app, put the
 * .sqlite file back); this command is for moving between the two drivers.
 */
class ConvertDatabase extends Command
{
    protected $signature = 'db:convert
        {--to= : The target driver: sqlite or mysql}
        {--path= : SQLite: the target file (default: database_path("database.sqlite"))}
        {--host= : MySQL: the host of the target server}
        {--port= : MySQL: the port of the target server}
        {--database= : MySQL: the target database}
        {--username= : MySQL: the user of the target database}
        {--password= : MySQL: the password of the target database}
        {--chunk=500 : Rows per insert}
        {--force : Do not ask for confirmation}';

    protected $description = 'Convert the database between MySQL/MariaDB and SQLite (both directions)';

    /**
     * The name under which the target connection is registered.
     */
    protected const TARGET = 'convert_target';

    public function handle(): int
    {
        $source = DB::connection();
        $to = strtolower((string) $this->option('to'));

        if (! in_array($to, ['sqlite', 'mysql'], true)) {
            $this->error('Give the target with --to=sqlite or --to=mysql.');

            return self::FAILURE;
        }

        $sourceDriver = $source->getDriverName();
        $targetDriver = $to === 'sqlite' ? 'sqlite' : 'mysql';

        if ($sourceDriver === $targetDriver) {
            // Copying a database onto another one of the same kind is a
            // normal thing to want (a fresh file, another server).
            $this->warn("The source is already {$targetDriver}; the data is copied to another {$targetDriver} database.");
        }

        try {
            $target = $this->makeTargetConnection($to, $targetDriver);
        } catch (\Throwable $e) {
            $this->error('The target database could not be opened: ' . $e->getMessage());

            return self::FAILURE;
        }

        $this->info("Source: {$sourceDriver} ({$this->describeConnection($source)})");
        $this->info("Target: {$targetDriver} ({$this->describeConnection($target)})");

        if (! $this->option('force') && ! $this->confirm('The tables of the target database are emptied and rebuilt. Continue?')) {
            return self::SUCCESS;
        }

        try {
            $this->buildTargetSchema($target);
            $counts = $this->copyData($source, $target, (int) $this->option('chunk'));
        } catch (\Throwable $e) {
            $this->error('The conversion failed: ' . $e->getMessage());

            return self::FAILURE;
        }

        $mismatches = array_filter($counts, static fn (array $count) => $count['source'] !== $count['target']);

        $this->table(
            ['Table', 'Source', 'Target'],
            array_map(static fn (string $table, array $count) => [$table, $count['source'], $count['target']], array_keys($counts), $counts)
        );

        if ($mismatches !== []) {
            $this->error('Row counts do not match for: ' . implode(', ', array_keys($mismatches)));

            return self::FAILURE;
        }

        if ($targetDriver === 'sqlite') {
            // Leave one self-contained file behind.
            $target->statement('PRAGMA wal_checkpoint(TRUNCATE)');
        }

        $this->info('The database was converted; the row counts match.');

        return self::SUCCESS;
    }

    /**
     * Registers and opens the target connection.
     */
    protected function makeTargetConnection(string $to, string $driver): Connection
    {
        if ($to === 'sqlite') {
            $path = (string) ($this->option('path') ?: database_path('database.sqlite'));
            $path = ($path === ':memory:') ? $path : (realpath($path) ?: $path);

            if ($path !== ':memory:' && ! is_file($path)) {
                if (! is_dir(dirname($path))) {
                    mkdir(dirname($path), 0755, true);
                }
                touch($path);
            }

            $config = array_merge(config('database.connections.sqlite'), [
                'driver' => 'sqlite',
                'database' => $path,
                'url' => null,
                'prefix' => '',
            ]);
        } else {
            $database = (string) $this->option('database');

            if ($database === '') {
                throw new \InvalidArgumentException('Give the target MySQL database with --database=.');
            }

            $config = array_merge(config('database.connections.mysql'), [
                'driver' => 'mysql',
                'host' => (string) ($this->option('host') ?: config('database.connections.mysql.host')),
                'port' => (string) ($this->option('port') ?: config('database.connections.mysql.port')),
                'database' => $database,
                'username' => (string) ($this->option('username') ?: config('database.connections.mysql.username')),
                'password' => (string) ($this->option('password') ?? config('database.connections.mysql.password')),
                'url' => null,
            ]);
        }

        config(['database.connections.' . self::TARGET => $config]);

        DB::purge(self::TARGET);

        $connection = DB::connection(self::TARGET);

        if ($driver === 'sqlite') {
            SqliteCollation::register($connection);
        }

        return $connection;
    }

    /**
     * Creates the schema on the target with the application's migrations.
     */
    protected function buildTargetSchema(Connection $target): void
    {
        $this->info('Building the schema on the target (migrate --force)...');

        Artisan::call('migrate', ['--database' => self::TARGET, '--force' => true]);

        $output = trim(Artisan::output());

        if ($output !== '') {
            $this->line($output);
        }
    }

    /**
     * Copies every table from the source to the target.
     *
     * Foreign keys are not checked while the rows arrive: the tables are
     * copied in whatever order they come, and a row may point at a row that
     * has not been copied yet. The whole copy runs in one transaction, so a
     * failure leaves the target as it was.
     *
     * @return array<string, array{source: int, target: int}> row counts per table
     */
    protected function copyData(Connection $source, Connection $target, int $chunk): array
    {
        $tables = $this->tablesToCopy($source, $target);
        $counts = [];

        $target->statement($target->getDriverName() === 'sqlite' ? 'PRAGMA foreign_keys = OFF' : 'SET FOREIGN_KEY_CHECKS = 0');

        try {
            $target->transaction(function () use ($source, $target, $tables, $chunk, &$counts) {
                foreach ($tables as $table) {
                    $columns = array_values(array_intersect(
                        $source->getSchemaBuilder()->getColumnListing($table),
                        $target->getSchemaBuilder()->getColumnListing($table)
                    ));

                    $target->table($table)->delete();

                    $copied = 0;
                    $hasId = in_array('id', $columns, true);

                    $query = $source->table($table);
                    $hasId ? $query->orderBy('id') : $query->orderByRaw('1');

                    $query->chunk($chunk, function ($rows) use ($target, $table, $columns, &$copied) {
                        $batch = [];

                        foreach ($rows as $row) {
                            $row = (array) $row;
                            $batch[] = array_intersect_key($row, array_flip($columns));
                        }

                        if ($batch !== []) {
                            $target->table($table)->insert($batch);
                            $copied += count($batch);
                        }
                    });

                    $counts[$table] = [
                        'source' => $source->table($table)->count(),
                        'target' => $copied,
                    ];

                    $this->line("  {$table}: {$counts[$table]['source']} rows");
                }
            });
        } finally {
            $target->statement($target->getDriverName() === 'sqlite' ? 'PRAGMA foreign_keys = ON' : 'SET FOREIGN_KEY_CHECKS = 1');
        }

        // Counted from the target itself, not from the insert loop.
        foreach ($counts as $table => &$count) {
            $count['target'] = $target->table($table)->count();
        }
        unset($count);

        return $counts;
    }

    /**
     * The tables that exist on both sides. The migration bookkeeping is left
     * to the migrations themselves.
     */
    protected function tablesToCopy(Connection $source, Connection $target): array
    {
        $sourceTables = array_map(static fn ($table) => (string) ((array) $table)['name'], $source->getSchemaBuilder()->getTables());
        $targetTables = array_map(static fn ($table) => (string) ((array) $table)['name'], $target->getSchemaBuilder()->getTables());

        return array_values(array_diff(
            array_intersect($sourceTables, $targetTables),
            ['migrations']
        ));
    }

    protected function describeConnection(Connection $connection): string
    {
        if ($connection->getDriverName() === 'sqlite') {
            return (string) $connection->getDatabaseName();
        }

        return $connection->getConfig('host') . '/' . $connection->getDatabaseName();
    }
}

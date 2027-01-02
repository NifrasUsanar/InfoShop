<?php

namespace Tests\Feature\Database;

use App\Models\User;
use App\Support\DatabaseBackup;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Tests\TestCase;
use ZipArchive;

/**
 * Backups on SQLite.
 *
 * The suite runs on the in-memory SQLite database, which has no file to copy,
 * so every test here switches the default connection to a temporary file
 * database and migrates it first - which is what a real installation has.
 */
class BackupTest extends TestCase
{
    protected string $databaseFile;

    protected function setUp(): void
    {
        parent::setUp();

        $this->databaseFile = tempnam(sys_get_temp_dir(), 'infoshop-backup-');

        config([
            'database.connections.sqlite_backup' => array_merge(config('database.connections.sqlite'), [
                'driver' => 'sqlite',
                'database' => $this->databaseFile,
                'prefix' => '',
            ]),
            'database.default' => 'sqlite_backup',
        ]);

        DB::purge('sqlite_backup');

        Artisan::call('migrate', ['--force' => true]);
    }

    protected function tearDown(): void
    {
        DB::purge('sqlite_backup');

        foreach ([$this->databaseFile, $this->databaseFile . '-wal', $this->databaseFile . '-shm'] as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    public function test_the_backup_zip_holds_a_copy_of_the_sqlite_file(): void
    {
        Storage::fake('local');

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['user_role' => 'admin']);
        $user->assignRole($role);
        $this->actingAs($user);

        $response = $this->get('/backup-now');
        $response->assertOk();

        $zipPath = $response->baseResponse->getFile()->getPathname();
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($zipPath) === true);

        $databaseEntry = null;

        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if (preg_match('/^database-.*\.sqlite$/', $name)) {
                $databaseEntry = $name;
            }
        }

        $this->assertNotNull($databaseEntry, 'The zip has no .sqlite file in it.');

        // The file inside the zip is a usable SQLite database with the data.
        $extracted = tempnam(sys_get_temp_dir(), 'infoshop-extracted-');
        file_put_contents($extracted, $zip->getFromName($databaseEntry));
        $zip->close();

        $pdo = new \PDO('sqlite:' . $extracted);
        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());

        @unlink($extracted);
    }

    public function test_the_database_is_a_single_file_after_a_checkpoint(): void
    {
        $user = User::factory()->create();

        $this->assertTrue(DatabaseBackup::isSqlite());
        $this->assertSame(realpath($this->databaseFile), DatabaseBackup::sqlitePath());

        $copy = tempnam(sys_get_temp_dir(), 'infoshop-copy-');
        DatabaseBackup::copySqliteTo($copy);

        $pdo = new \PDO('sqlite:' . $copy);

        $tables = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn();
        $this->assertGreaterThan(10, $tables);
        $this->assertSame($user->email, $pdo->query('SELECT email FROM users LIMIT 1')->fetchColumn());

        @unlink($copy);
    }

    public function test_the_backup_command_writes_a_sqlite_copy(): void
    {
        Storage::fake('local');

        $this->artisan('backup:database')->assertExitCode(0);

        $files = collect(Storage::disk('local')->files('backups'))
            ->filter(fn (string $path) => str_ends_with($path, '.sqlite'));

        $this->assertCount(1, $files);
        $this->assertGreaterThan(0, Storage::disk('local')->size($files->first()));
    }

    public function test_backup_run_creates_the_full_zip_and_skips_when_not_due(): void
    {
        Storage::fake('local');

        $this->artisan('backup:run')->assertExitCode(0);

        $zips = collect(Storage::disk('local')->files('backups'))
            ->filter(fn (string $path) => str_ends_with($path, '.zip'))
            ->values();

        $this->assertCount(1, $zips);

        $zip = new ZipArchive();
        $this->assertTrue($zip->open(Storage::disk('local')->path($zips->first())) === true);

        $names = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $names[] = $zip->getNameIndex($i);
        }
        $zip->close();

        $this->assertTrue(
            collect($names)->contains(fn (string $name) => str_starts_with($name, 'database-') && str_ends_with($name, '.sqlite')),
            'The backup:run zip has no database copy.'
        );

        // A second run right away is not due and leaves the one backup alone.
        $this->artisan('backup:run', ['--if-due' => true, '--interval' => 24])->assertExitCode(0);

        $this->assertCount(
            1,
            Storage::disk('local')->files('backups')
        );
    }

    public function test_the_table_names_are_read_from_the_schema_builder(): void
    {
        // Laravel 11 hands the table list back as plain arrays, not objects.
        // Reading it as an object is what broke the SQL dump on MySQL
        // ("Attempt to read property \"name\" on array" in laravel.log), and
        // the SQLite path never noticed because it never asks for a dump.
        $names = DatabaseBackup::tableNames();

        $this->assertContains('users', $names);
        $this->assertContains('migrations', $names);
        $this->assertNotContains('', $names);
        $this->assertSame(array_unique($names), $names);
    }

    public function test_the_sql_dump_refuses_to_run_on_sqlite(): void
    {
        // SQLite installs back up the database file; asking for a SQL dump
        // there should say so plainly instead of failing on SQL that only
        // MySQL understands.
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('only available for MySQL/MariaDB');

        DatabaseBackup::dumpSql();
    }

    public function test_the_maintenance_backup_downloads_the_sqlite_file(): void
    {
        $backupDir = storage_path('app/backups');
        $before = is_dir($backupDir) ? array_diff(scandir($backupDir), ['.', '..']) : [];

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $user = User::factory()->create(['user_role' => 'admin']);
        $user->assignRole($role);
        $this->actingAs($user);

        $response = $this->get('/api/maintenance/database/backup');
        $response->assertOk();
        $this->assertStringContainsString('.sqlite', $response->headers->get('content-disposition'));

        // The download response deletes its temporary file after sending;
        // the test client never sends it, so clean up here.
        $after = is_dir($backupDir) ? array_diff(scandir($backupDir), ['.', '..']) : [];
        foreach (array_diff($after, $before) as $created) {
            @unlink($backupDir . '/' . $created);
        }
    }
}

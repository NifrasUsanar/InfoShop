<?php

namespace Tests\Feature\Database;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * db:convert between the drivers.
 *
 * Without a MySQL server to talk to, the test converts the in-memory SQLite
 * database of the suite into a file database - the same path (read side ->
 * build schema on the target -> copy rows -> verify counts) a MySQL install
 * takes when it moves to SQLite.
 */
class ConvertDatabaseTest extends TestCase
{
    use RefreshDatabase;

    protected array $temporaryFiles = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryFiles as $file) {
            foreach ([$file, $file . '-wal', $file . '-shm'] as $path) {
                @unlink($path);
            }
        }

        parent::tearDown();
    }

    public function test_the_database_is_copied_into_a_sqlite_file(): void
    {
        $user = User::factory()->create();
        Product::create(['name' => 'Cola', 'sku' => 'COLA-1', 'unit' => 'pcs', 'is_stock_managed' => 1]);

        $file = tempnam(sys_get_temp_dir(), 'infoshop-convert-');
        $this->temporaryFiles[] = $file;

        $this->artisan('db:convert', ['--to' => 'sqlite', '--path' => $file, '--force' => true])
            ->assertExitCode(0);

        $pdo = new \PDO('sqlite:' . $file);

        $tables = (int) $pdo->query("SELECT COUNT(*) FROM sqlite_master WHERE type = 'table'")->fetchColumn();
        $this->assertGreaterThan(20, $tables, 'The schema was not built on the target.');

        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame($user->email, $pdo->query('SELECT email FROM users LIMIT 1')->fetchColumn());
        $this->assertSame('Cola', $pdo->query('SELECT name FROM products LIMIT 1')->fetchColumn());
    }

    public function test_the_row_counts_are_verified(): void
    {
        Product::create(['name' => 'Cola', 'sku' => 'COLA-1', 'unit' => 'pcs']);
        Product::create(['name' => 'Water', 'sku' => 'WATER-1', 'unit' => 'pcs']);

        $file = tempnam(sys_get_temp_dir(), 'infoshop-convert-');
        $this->temporaryFiles[] = $file;

        $this->artisan('db:convert', ['--to' => 'sqlite', '--path' => $file, '--force' => true])
            ->assertExitCode(0);

        $pdo = new \PDO('sqlite:' . $file);

        $this->assertSame(2, (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
    }

    public function test_a_second_conversion_replaces_the_rows_instead_of_duplicating_them(): void
    {
        Product::create(['name' => 'Cola', 'sku' => 'COLA-1', 'unit' => 'pcs']);

        $file = tempnam(sys_get_temp_dir(), 'infoshop-convert-');
        $this->temporaryFiles[] = $file;

        $options = ['--to' => 'sqlite', '--path' => $file, '--force' => true];

        $this->artisan('db:convert', $options)->assertExitCode(0);
        $this->artisan('db:convert', $options)->assertExitCode(0);

        $pdo = new \PDO('sqlite:' . $file);

        $this->assertSame(1, (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn());
    }

    public function test_a_missing_target_is_refused(): void
    {
        // Without --path (and without --to) nothing is opened.
        $this->artisan('db:convert')->assertExitCode(1);
    }
}

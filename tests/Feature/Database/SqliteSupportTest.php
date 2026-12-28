<?php

namespace Tests\Feature\Database;

use App\Models\Product;
use App\Support\Sql;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * SQLite is a first-class driver for InfoShop.
 *
 * These tests cover the parts that make the two drivers behave the same:
 * the connection settings, the case-insensitive search and sorting, and the
 * SQL idioms that differ between the drivers.
 */
class SqliteSupportTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sqlite_connection_is_hardened_for_one_writer(): void
    {
        $connection = config('database.connections.sqlite');

        $this->assertSame(5000, $connection['busy_timeout']);
        $this->assertSame('WAL', $connection['journal_mode']);
        $this->assertSame('NORMAL', $connection['synchronous']);
    }

    public function test_a_file_database_runs_in_wal_mode_with_a_busy_timeout(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'infoshop-wal-');

        config(['database.connections.sqlite_wal' => array_merge(config('database.connections.sqlite'), [
            'driver' => 'sqlite',
            'database' => $file,
            'prefix' => '',
        ])]);

        DB::purge('sqlite_wal');

        $connection = DB::connection('sqlite_wal');

        $journal = $connection->selectOne('PRAGMA journal_mode');
        $busy = $connection->selectOne('PRAGMA busy_timeout');
        $synchronous = $connection->selectOne('PRAGMA synchronous');

        $this->assertSame('wal', strtolower((string) $journal->journal_mode));
        $this->assertSame(5000, (int) $busy->timeout);
        // NORMAL is 1 in SQLite (0 = OFF, 2 = FULL).
        $this->assertSame(1, (int) $synchronous->synchronous);

        DB::purge('sqlite_wal');
        @unlink($file);
    }

    public function test_sqlite_knows_the_unicode_collation(): void
    {
        $value = DB::selectOne("SELECT 'a' COLLATE " . Sql::UNICODE_CI . " AS letter");

        $this->assertSame('a', $value->letter);
    }

    public function test_the_products_are_sorted_the_way_mysql_sorts_them(): void
    {
        Product::create(['name' => 'apple', 'sku' => 'A-1', 'unit' => 'pcs']);
        Product::create(['name' => 'Banana', 'sku' => 'B-2', 'unit' => 'pcs']);
        Product::create(['name' => 'cherry', 'sku' => 'C-3', 'unit' => 'pcs']);

        $query = Product::query();
        Sql::orderByCi($query, 'name');

        $this->assertStringContainsString('COLLATE ' . Sql::UNICODE_CI, $query->toSql());

        $names = $query->pluck('name')->all();

        $this->assertSame(['apple', 'Banana', 'cherry'], $names);
    }

    public function test_the_search_finds_a_name_whatever_the_case_is(): void
    {
        Product::create(['name' => 'Banana', 'sku' => 'B-2', 'unit' => 'pcs']);

        $query = Product::query();
        Sql::whereLike($query, 'name', 'bAnAn');

        $this->assertSame(1, $query->count());
    }

    public function test_the_search_works_on_several_columns_at_once(): void
    {
        Product::create(['name' => 'Cola', 'sku' => 'C-1', 'unit' => 'pcs', 'barcode' => '4006381333931']);

        $query = Product::query();
        $query->where(function ($query) {
            Sql::whereLike($query, 'name', 'cola');
            Sql::whereLike($query, 'barcode', '400638', 'or');
        });

        $this->assertSame(1, $query->count());
    }

    public function test_the_concatenation_helper_speaks_the_sql_of_the_driver(): void
    {
        $expression = Sql::concat("'Sale #'", 'sales.invoice_number');

        $sql = Sql::raw($expression);

        if (config('database.default') === 'sqlite') {
            $this->assertStringContainsString('||', $sql);
        } else {
            $this->assertStringContainsString('CONCAT', $sql);
        }
    }

    public function test_the_concatenation_helper_builds_a_readable_label(): void
    {
        $value = DB::selectOne('SELECT ' . Sql::raw(Sql::concat("'Sale #'", "'42'")) . ' AS label');

        $this->assertSame('Sale #42', $value->label);
    }

    public function test_the_date_label_helper_works_on_sqlite(): void
    {
        $label = Sql::dateLabel('sale_items.sale_date', 'products.name');

        if (config('database.default') === 'sqlite') {
            $this->assertStringContainsString('strftime', $label);
        } else {
            $this->assertStringContainsString('DATE_FORMAT', $label);
        }
    }

    public function test_the_migrations_run_on_sqlite(): void
    {
        // The whole suite runs on SQLite, so every table the application
        // needs has to be there.
        $this->assertTrue(Schema::hasTable('users'));
        $this->assertTrue(Schema::hasTable('products'));
        $this->assertTrue(Schema::hasTable('sales'));
        $this->assertTrue(Schema::hasTable('sync_changes'));
    }
}

<?php

namespace Tests\Feature\Pos;

use App\Models\Product;
use App\Models\Store;
use App\Models\User;
use App\Services\Pos\ClientSyncService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SyncConflictTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../../bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        $app['config']->set('database.default', 'sqlite');
        $app['config']->set('database.connections.sqlite', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);

        return $app;
    }

    public function test_a_fresh_resync_handles_conflicting_unique_values_from_production(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $user = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
        $this->actingAs($user);

        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => $store->id,
        ]);

        // Local/demo rows with ids and unique values that conflict with the
        // master's production rows under different ids.
        $now = now()->format('Y-m-d H:i:s');

        DB::table('settings')->insert([
            ['id' => 10, 'meta_key' => 'old_key', 'meta_value' => 'old', 'store_id' => null, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 11, 'meta_key' => 'shop_name', 'meta_value' => 'Old Name', 'store_id' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('charges')->insert([
            ['id' => 20, 'name' => 'Old Charge', 'charge_type' => 'custom', 'rate_value' => 1, 'rate_type' => 'fixed', 'description' => null, 'is_active' => 1, 'is_default' => 0, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 21, 'name' => 'VAT', 'charge_type' => 'tax', 'rate_value' => 5, 'rate_type' => 'percentage', 'description' => null, 'is_active' => 1, 'is_default' => 0, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Product::create([
            'name' => 'Old One',
            'sku' => 'SKU-A',
            'barcode' => 'BAR-A',
            'unit' => 'pcs',
        ])->forceFill(['id' => 5])->save();

        Product::create([
            'name' => 'Old Two',
            'sku' => 'SKU-B',
            'unit' => 'pcs',
        ])->forceFill(['id' => 6])->save();

        DB::table('collections')->insert([
            ['id' => 1, 'collection_type' => 'category', 'name' => 'Cats', 'slug' => 'cats', 'description' => null, 'parent_id' => null, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'collection_type' => 'category', 'name' => 'Dogs', 'slug' => 'dogs', 'description' => null, 'parent_id' => null, 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('collection_product')->insert([
            ['id' => 30, 'collection_id' => 1, 'product_id' => 5, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 31, 'collection_id' => 2, 'product_id' => 6, 'created_at' => $now, 'updated_at' => $now],
        ]);

        $tables = [
            'collections' => [
                [
                    'id' => 1,
                    'collection_type' => 'category',
                    'name' => 'Cats',
                    'slug' => 'cats',
                    'description' => null,
                    'parent_id' => null,
                ],
                [
                    'id' => 2,
                    'collection_type' => 'category',
                    'name' => 'Dogs',
                    'slug' => 'dogs',
                    'description' => null,
                    'parent_id' => null,
                ],
            ],
            'settings' => [
                [
                    'id' => 10,
                    'meta_key' => 'shop_name',
                    'meta_value' => 'Master Name',
                    'store_id' => $store->id,
                ],
                [
                    'id' => 11,
                    'meta_key' => 'misc_settings',
                    'meta_value' => ['cheque_alert' => 3],
                    'store_id' => $store->id,
                ],
            ],
            'charges' => [[
                'id' => 20,
                'name' => 'VAT',
                'charge_type' => 'tax',
                'rate_value' => 7,
                'rate_type' => 'percentage',
                'description' => null,
                'is_active' => true,
                'is_default' => false,
            ]],
            'products' => [
                [
                    'id' => 5,
                    'name' => 'Master One',
                    'sku' => 'SKU-B',
                    'barcode' => 'BAR-A',
                    'unit' => 'pcs',
                    'product_type' => 'simple',
                    'quantity' => 0,
                    'alert_quantity' => 5,
                    'is_stock_managed' => true,
                    'is_active' => true,
                    'is_featured' => true,
                    'discount' => 0,
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
                [
                    'id' => 6,
                    'name' => 'Master Two',
                    'sku' => 'MASTER-6',
                    'barcode' => null,
                    'unit' => 'pcs',
                    'product_type' => 'simple',
                    'quantity' => 0,
                    'alert_quantity' => 5,
                    'is_stock_managed' => true,
                    'is_active' => true,
                    'is_featured' => false,
                    'discount' => 0,
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
            ],
            'batches' => [
                [
                    'batch_id' => 5,
                    'product_id' => 5,
                    'contact_id' => null,
                    'batch_number' => 'B-5',
                    'expiry_date' => null,
                    'cost' => 5,
                    'price' => 10,
                    'discount' => 0,
                    'discount_percentage' => 0,
                    'is_active' => true,
                    'is_featured' => false,
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
                [
                    'batch_id' => 6,
                    'product_id' => 6,
                    'contact_id' => 999,
                    'batch_number' => 'B-6',
                    'expiry_date' => null,
                    'cost' => 5,
                    'price' => 10,
                    'discount' => 0,
                    'discount_percentage' => 0,
                    'is_active' => true,
                    'is_featured' => false,
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
            ],
            'collection_product' => [[
                'id' => 30,
                'collection_id' => 1,
                'product_id' => 6,
            ]],
        ];

        Http::fake(function ($request) use ($tables) {
            $url = $request->url();

            if (str_contains($url, '/api/sync/changes')) {
                return Http::response([
                    'status' => 'success',
                    'data' => [],
                    'changes' => [],
                    'current' => 0,
                    'oldest' => 0,
                    'has_more' => false,
                ]);
            }

            $table = $request->data()['table'] ?? null;

            if ($table !== null) {
                $rows = $tables[$table] ?? [];

                return Http::response([
                    'status' => 'success',
                    'data' => $rows,
                    'count' => count($rows),
                ]);
            }

            return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
        });

        $result = app(ClientSyncService::class)->resync();

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertSame('Master Name', DB::table('settings')->where('meta_key', 'shop_name')->value('meta_value'));
        $this->assertSame(
            ['cheque_alert' => 3],
            json_decode(DB::table('settings')->where('meta_key', 'misc_settings')->value('meta_value'), true)
        );
        $this->assertEquals(7, (float) DB::table('charges')->where('name', 'VAT')->value('rate_value'));
        $this->assertSame('Master One', Product::find(5)->name);
        $this->assertSame('SKU-B', Product::find(5)->sku);
        $this->assertSame('BAR-A', Product::find(5)->barcode);
        $this->assertSame(1, DB::table('collection_product')->count());
        $this->assertSame(6, (int) DB::table('collection_product')->where('id', 30)->value('product_id'));
        $this->assertSame(2, DB::table('product_batches')->count());
        $this->assertNull(DB::table('product_batches')->where('id', 6)->value('contact_id'));
    }
}

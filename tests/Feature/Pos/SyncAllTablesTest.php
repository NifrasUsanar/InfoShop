<?php

namespace Tests\Feature\Pos;

use App\Services\Pos\ClientSyncService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Every table the counter mirrors is pulled in one round with the same row
 * shapes the master's SyncController sends. This catches a missing column
 * conversion (the held_carts charges bug) or a wrong payload key for any
 * table before a shop meets it during a real sync.
 */
class SyncAllTablesTest extends TestCase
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
            'foreign_key_constraints' => true,
        ]);

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Cache::flush();
    }

    private function asClient(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => 1,
        ]);
    }

    /**
     * One valid master row for every table in the pull order.
     */
    private function masterTables(): array
    {
        $stamp = '2027-01-02T10:00:00+00:00';

        return [
            'stores' => [[
                'id' => 1,
                'name' => 'Main Store',
                'address' => 'Somewhere',
                'contact_number' => '0000',
                'sale_prefix' => 'MS',
                'current_sale_number' => 12,
                'updated_at' => $stamp,
            ]],
            'settings' => [
                [
                    'id' => 5,
                    'meta_key' => 'shop_name',
                    'meta_value' => 'Master Shop',
                    'store_id' => 1,
                    'updated_at' => $stamp,
                ],
                [
                    'id' => 6,
                    'meta_key' => 'misc_settings',
                    'meta_value' => ['cheque_alert' => 3],
                    'store_id' => 1,
                    'updated_at' => $stamp,
                ],
            ],
            'charges' => [[
                'id' => 1,
                'name' => 'VAT',
                'charge_type' => 'tax',
                'rate_value' => 7,
                'rate_type' => 'percentage',
                'description' => 'VAT charge',
                'is_active' => true,
                'is_default' => false,
                'updated_at' => $stamp,
            ]],
            'payment_methods' => [[
                'id' => 1,
                'key' => 'cash',
                'name' => 'Cash',
                'behavior' => 'cash',
                'requires_reference' => false,
                'reference_label' => null,
                'icon' => null,
                'color' => null,
                'is_active' => true,
                'show_in_pos' => true,
                'sort_order' => 1,
                'is_system' => true,
                'updated_at' => $stamp,
            ]],
            'custom_fields' => [[
                'id' => 1,
                'entity' => 'product',
                'key' => 'rack',
                'label' => 'Rack',
                'type' => 'select',
                'options' => ['A', 'B'],
                'placeholder' => null,
                'help_text' => null,
                'default_value' => null,
                'is_required' => false,
                'is_active' => true,
                'sort_order' => 0,
                'updated_at' => $stamp,
            ]],
            'collections' => [[
                'id' => 1,
                'collection_type' => 'category',
                'name' => 'Drinks',
                'slug' => 'drinks',
                'description' => null,
                'parent_id' => null,
                'updated_at' => $stamp,
            ]],
            'unit_types' => [[
                'id' => 1,
                'name' => 'Piece',
                'code' => 'PC',
                'allow_decimal' => false,
                'is_active' => true,
                'sort_order' => 10,
                'created_at' => $stamp,
                'updated_at' => $stamp,
            ]],
            'products' => [[
                'id' => 10,
                'name' => 'Cola',
                'description' => null,
                'sku' => 'COLA-10',
                'barcode' => 'BAR-10',
                'image_url' => 'http://master.test/storage/products/cola.jpg',
                'image_path' => 'products/cola.jpg',
                'unit' => 'PC',
                'unit_type_id' => 1,
                'brand_id' => null,
                'category_id' => 1,
                'product_type' => 'simple',
                'quantity' => 10,
                'alert_quantity' => 5,
                'is_stock_managed' => true,
                'is_active' => true,
                'is_featured' => false,
                'discount' => 0,
                'meta_data' => ['shelf' => 'A'],
                'attachment_id' => null,
                'updated_at' => $stamp,
            ]],
            'contacts' => [[
                'id' => 10,
                'name' => 'Master Customer',
                'email' => 'customer@example.test',
                'phone' => null,
                'whatsapp' => null,
                'address' => null,
                'balance' => 0,
                'loyalty_points' => 0,
                'type' => 'customer',
                'sync_id' => 'contact-sync-1',
                'meta_data' => ['tier' => 'gold'],
                'updated_at' => $stamp,
            ]],
            'batches' => [[
                'batch_id' => 10,
                'product_id' => 10,
                'contact_id' => null,
                'batch_number' => 'B-10',
                'expiry_date' => '2027-12-31T00:00:00+00:00',
                'cost' => 5,
                'price' => 10,
                'discount' => 0,
                'discount_percentage' => 0,
                'is_active' => true,
                'is_featured' => false,
                'updated_at' => $stamp,
            ]],
            'stocks' => [[
                'id' => 10,
                'batch_id' => 10,
                'product_id' => 10,
                'store_id' => 1,
                'quantity' => 10,
                'updated_at' => $stamp,
            ]],
            'collection_product' => [[
                'id' => 30,
                'collection_id' => 1,
                'product_id' => 10,
                'updated_at' => $stamp,
            ]],
            'registers' => [[
                'id' => 3,
                'register_no' => 7,
                'code' => '07',
                'store_id' => 1,
                'label' => 'Counter 7',
                'prefix' => 'C',
                'current_serial' => 5,
                'status' => 'active',
                'sync_uuid' => null,
                'updated_at' => $stamp,
            ]],
            'users' => [[
                'id' => 2,
                'name' => 'Master Cashier',
                'user_name' => 'master-cashier',
                'email' => 'cashier@example.test',
                'password' => 'hashed-password',
                'store_id' => 1,
                'user_role' => 'cashier',
                'is_active' => true,
                'updated_at' => $stamp,
            ]],
            'roles' => [[
                'id' => 1,
                'name' => 'cashier',
                'guard_name' => 'web',
                'requires_open_shift' => false,
            ]],
            'permissions' => [[
                'id' => 1,
                'name' => 'make-sale',
                'guard_name' => 'web',
            ]],
            'role_has_permissions' => [[
                'permission_id' => 1,
                'role_id' => 1,
            ]],
            'model_has_roles' => [[
                'role_id' => 1,
                'model_id' => 2,
                'model_type' => 'App\\Models\\User',
            ]],
            'shifts' => [[
                'sync_id' => 'shift-sync-1',
                'user_id' => 2,
                'store_id' => 1,
                'register_id' => 1,
                'opened_at' => '2027-01-02 09:00:00',
                'closed_at' => null,
                'opening_float' => 0,
                'expected_cash' => null,
                'counted_cash' => null,
                'variance' => null,
                'closing_note' => null,
                'status' => 'open',
                'created_at' => '2027-01-02 09:00:00',
                'updated_at' => '2027-01-02 09:00:00',
                'deleted_at' => null,
            ]],
            'held_carts' => [[
                'sync_id' => 'cart-sync-1',
                'store_id' => 1,
                'register_id' => 1,
                'user_id' => 2,
                'contact_id' => 10,
                'label' => 'Table 5',
                'note' => 'Customer will return',
                'items' => [['id' => 1, 'name' => 'Cola', 'quantity' => 2, 'price' => 100]],
                'charges' => [['name' => 'VAT', 'amount' => 10]],
                'discount' => 5,
                'item_count' => 2,
                'total' => 195,
                'deposit' => 0,
                'status' => 'held',
                'expires_at' => null,
                'resumed_at' => null,
                'created_at' => '2027-01-02 10:00:00',
                'updated_at' => '2027-01-02 10:00:00',
                'deleted_at' => null,
            ]],
            'loyalty_point_transactions' => [[
                'sync_id' => 'loyalty-sync-1',
                'contact_id' => 10,
                'store_id' => 1,
                'points' => 5,
                'type' => 'earn',
                'description' => 'Earned on sale',
                'expires_at' => null,
                'created_by' => 2,
                'created_at' => '2027-01-02 10:00:00',
                'updated_at' => '2027-01-02 10:00:00',
            ]],
        ];
    }

    private function fakeMaster(): void
    {
        $tables = $this->masterTables();

        Http::fake(function ($request) use ($tables) {
            $url = $request->url();

            if (str_contains($url, '/api/sync/changes')) {
                // No journal: the counter pulls every table whole.
                return Http::response(['status' => 'success', 'data' => []]);
            }

            if (str_contains($url, '/api/sync/contacts')) {
                return Http::response(['status' => 'success', 'synced' => [], 'errors' => []]);
            }

            if (str_contains($url, '/api/sync/cash-logs')) {
                return Http::response(['status' => 'success', 'synced' => [], 'errors' => []]);
            }

            if (str_contains($url, '/api/sync/sales')) {
                return Http::response(['status' => 'success', 'synced' => [], 'errors' => []]);
            }

            if (str_contains($url, '/api/sync/files')) {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            if (str_contains($url, '/api/sync/health') || str_contains($url, '/api/sync/verify')) {
                return Http::response(['status' => 'success', 'data' => []]);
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

            return Http::response(['status' => 'success', 'data' => []]);
        });
    }

    private function assertEveryTableWasPulled(array $answer): void
    {
        $this->assertTrue($answer['ok'], json_encode($answer));

        foreach ([
            'stores', 'settings', 'charges', 'payment_methods', 'custom_fields',
            'collections', 'unit_types', 'products', 'contacts', 'batches',
            'stocks', 'collection_product', 'registers', 'users', 'roles',
            'permissions', 'role_has_permissions', 'model_has_roles', 'shifts',
            'held_carts', 'loyalty_point_transactions',
        ] as $table) {
            $this->assertSame(
                'ok',
                $answer['tables'][$table] ?? null,
                "Table [{$table}] failed: " . ($answer['tables'][$table] ?? 'missing')
            );
        }

        // Spot-check the payloads that historically needed conversion or
        // business-key handling.
        $this->assertSame('Master Shop', DB::table('settings')->where('meta_key', 'shop_name')->value('meta_value'));
        $this->assertSame(
            ['cheque_alert' => 3],
            json_decode((string) DB::table('settings')->where('meta_key', 'misc_settings')->value('meta_value'), true)
        );
        $this->assertSame(
            ['A', 'B'],
            json_decode((string) DB::table('custom_fields')->where('entity', 'product')->where('key', 'rack')->value('options'), true)
        );
        $this->assertSame('products/cola.jpg', DB::table('products')->where('id', 10)->value('image_url'));
        $this->assertSame(
            ['shelf' => 'A'],
            json_decode((string) DB::table('products')->where('id', 10)->value('meta_data'), true)
        );
        $this->assertSame(1, (int) DB::table('collection_product')->where('product_id', 10)->value('collection_id'));
        $this->assertSame(7, (int) DB::table('registers')->where('register_no', 7)->value('register_no'));
        $this->assertSame(5, (int) DB::table('registers')->where('register_no', 7)->value('current_serial'));
        $this->assertSame(
            [['name' => 'VAT', 'amount' => 10]],
            json_decode((string) DB::table('held_carts')->where('sync_id', 'cart-sync-1')->value('charges'), true)
        );
        $this->assertSame(
            'Earned on sale',
            DB::table('loyalty_point_transactions')->where('sync_id', 'loyalty-sync-1')->value('description')
        );
    }

    public function test_pulling_every_synced_table_succeeds_with_real_master_shapes(): void
    {
        $this->asClient();
        $this->fakeMaster();

        $answer = app(ClientSyncService::class)->pull();

        $this->assertEveryTableWasPulled($answer);
    }

    public function test_fresh_resync_pulls_every_synced_table_without_failures(): void
    {
        $this->asClient();
        $this->fakeMaster();

        $result = app(ClientSyncService::class)->resync();

        $this->assertTrue($result['ok'], json_encode($result));
        $this->assertNotEmpty($result['pull']);
        $this->assertEveryTableWasPulled($result['pull']);
    }
}

<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Register;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * Phase 2 - the replication between a counter and its master.
 *
 * The counter pulls the master's data and pushes its own sales up. The master
 * is faked here: the point is the wire between the two, not the master
 * itself.
 */
class ReplicationTest extends TestCase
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
            // The rows that point at each other are watched during the test
            // run, the same way the books of the shop watch them.
            'foreign_key_constraints' => true,
        ]);

        return $app;
    }

    private function asClient(?int $storeId = null): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => $storeId,
        ]);
    }

    private function cashier(): User
    {
        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $this->actingAs($user);

        return $user;
    }

    /**
     * The master answers every table with an empty answer.
     */
    private function fakeMaster(array $tables = []): void
    {
        $default = [
            'stores' => [],
            'settings' => [],
            'charges' => [],
            'collections' => [],
            'products' => [],
            'contacts' => [],
            'batches' => [],
            'stocks' => [],
            'collection_product' => [],
            'registers' => [],
            'users' => [],
            'roles' => [],
            'permissions' => [],
            'role_has_permissions' => [],
            'model_has_roles' => [],
        ];

        $answers = array_merge($default, $tables);

        Http::fake(function ($request) use ($answers) {
            $table = $request->data()['table'] ?? null;

            if ($table === null) {
                return Http::response(['status' => 'success', 'data' => []]);
            }

            return Http::response([
                'status' => 'success',
                'data' => $answers[$table] ?? [],
                'count' => count($answers[$table] ?? []),
            ]);
        });
    }

    public function test_the_counter_pulls_the_masters_data(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'stores' => [[
                'id' => 3,
                'name' => 'Main Store',
                'address' => 'Somewhere',
                'contact_number' => '0000',
                'sale_prefix' => 'MS',
                'current_sale_number' => 12,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
            'products' => [[
                'id' => 8,
                'name' => 'Cola',
                'description' => null,
                'sku' => 'COLA-1',
                'barcode' => null,
                'image_path' => 'products/cola.jpg',
                'unit' => 'pcs',
                'brand_id' => null,
                'category_id' => null,
                'product_type' => 'simple',
                'quantity' => 10,
                'alert_quantity' => 5,
                'is_stock_managed' => true,
                'is_active' => true,
                'is_featured' => false,
                'discount' => 0,
                'meta_data' => null,
                'attachment_id' => null,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame(1, Store::count());
        $this->assertSame('Main Store', Store::first()->name);
        $this->assertSame(1, Product::count());
        $this->assertSame('Cola', Product::first()->name);
        // The counter keeps the path of the picture, not the url of the master.
        $this->assertSame('products/cola.jpg', Product::first()->image_url);
    }

    public function test_the_tables_that_changed_are_remembered_with_a_timestamp(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'stores' => [[
                'id' => 3,
                'name' => 'Main Store',
                'address' => 'Somewhere',
                'contact_number' => '0000',
                'sale_prefix' => 'MS',
                'current_sale_number' => 12,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
            'products' => [[
                'id' => 8,
                'name' => 'Cola',
                'sku' => 'COLA-1',
                'image_path' => null,
                'unit' => 'pcs',
                'product_type' => 'simple',
                'is_stock_managed' => true,
                'is_active' => true,
                'is_featured' => false,
                'discount' => 0,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();
        $this->assertTrue($answer['ok'], json_encode($answer));

        $tables = collect(app(\App\Services\Pos\ClientSyncService::class)->recentTables());

        $products = $tables->firstWhere('table', 'products');

        $this->assertNotNull($products, 'The products table was not remembered.');
        $this->assertSame('pull', $products['direction']);
        $this->assertSame(1, $products['rows']);
        $this->assertNotEmpty($products['at']);
        $this->assertNotFalse(strtotime($products['at']));
    }

    public function test_the_picture_and_the_attachment_stay_where_they_belong(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'products' => [[
                'id' => 8,
                'name' => 'Cola',
                'sku' => 'COLA-1',
                'image_path' => 'products/cola.jpg',
                'unit' => 'pcs',
                'product_type' => 'simple',
                'is_stock_managed' => true,
                'is_active' => true,
                'is_featured' => false,
                'discount' => 0,
                'attachment_id' => 77,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));

        $product = Product::first();

        $this->assertNotNull($product);
        // The counter keeps the path of the picture, not the url of the master.
        $this->assertSame('products/cola.jpg', $product->image_url);
        // The attachment stays with the master: the counter has no attachment of
        // its own to point at.
        $this->assertNull($product->attachment_id);
    }

    public function test_the_staff_comes_with_the_roles(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'stores' => [[
                'id' => 1,
                'name' => 'Main Store',
                'address' => 'Somewhere',
                'contact_number' => '0000',
                'sale_prefix' => 'MS',
                'current_sale_number' => 12,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
            'users' => [[
                'id' => 4,
                'name' => 'Ada',
                'user_name' => 'ada',
                'email' => 'ada@shop.test',
                'password' => 'hashed-password',
                'store_id' => 1,
                'user_role' => 'cashier',
                'is_active' => true,
            ]],
            'roles' => [[
                'id' => 1,
                'name' => 'cashier',
                'guard_name' => 'web',
            ]],
            'permissions' => [[
                'id' => 12,
                'name' => 'customers',
                'guard_name' => 'web',
            ]],
            'role_has_permissions' => [[
                'permission_id' => 12,
                'role_id' => 1,
            ]],
            'model_has_roles' => [[
                'role_id' => 1,
                'model_id' => 4,
                'model_type' => 'App\Models\User',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));

        $this->assertSame(1, User::where('user_name', 'ada')->count(), json_encode($answer));
        $this->assertSame('cashier', User::where('user_name', 'ada')->value('user_role'));
        $this->assertSame(1, \Spatie\Permission\Models\Role::where('name', 'cashier')->count());
        $this->assertSame(1, \Spatie\Permission\Models\Permission::where('name', 'customers')->count());
        $this->assertSame(
            [['permission_id' => 12, 'role_id' => 1]],
            \Illuminate\Support\Facades\DB::table('role_has_permissions')
                ->get(['permission_id', 'role_id'])
                ->map(fn ($row) => ['permission_id' => (int) $row->permission_id, 'role_id' => (int) $row->role_id])
                ->all()
        );
        $this->assertSame(1, \Illuminate\Support\Facades\DB::table('model_has_roles')->count());

        // The navigation prop the layout reads sees the permission.
        $role = \Spatie\Permission\Models\Role::where('name', 'cashier')->first();
        $this->assertTrue($role->permissions->contains('name', 'customers'));
    }

    public function test_a_stock_for_a_batch_the_counter_does_not_know_is_left_alone(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'stores' => [[
                'id' => 1,
                'name' => 'Main Store',
                'address' => 'Somewhere',
                'contact_number' => '0000',
                'sale_prefix' => 'MS',
                'current_sale_number' => 12,
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
            'products' => [[
                'id' => 8,
                'name' => 'Cola',
                'sku' => 'COLA-1',
                'unit' => 'pcs',
                'product_type' => 'simple',
                'is_stock_managed' => true,
                'is_active' => true,
                'is_featured' => false,
                'discount' => 0,
            ]],
            'batches' => [[
                'batch_id' => 5,
                'product_id' => 8,
                'batch_number' => 'B-1',
                'cost' => 5,
                'price' => 10,
                'discount' => 0,
                'discount_percentage' => 0,
                'is_active' => true,
                'is_featured' => false,
            ]],
            'stocks' => [
                [
                    'id' => 1,
                    'batch_id' => 5,
                    'product_id' => 8,
                    'store_id' => 1,
                    'quantity' => 10,
                ],
                [
                    // The master keeps the leftover of a batch it put away.
                    // The counter has no such batch, so it cannot hold this row.
                    'id' => 2,
                    'batch_id' => 99,
                    'product_id' => 8,
                    'store_id' => 1,
                    'quantity' => 3,
                ],
            ],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame('ok', $answer['tables']['stocks']);

        $this->assertSame(1, ProductStock::count());
        $this->assertSame(5, ProductStock::first()->batch_id);
    }

    public function test_the_database_watches_the_rows_that_point_at_each_other(): void
    {
        // The tests run on sqlite, which keeps quiet about a row that points
        // at a row that is not there. The books of the shop do not keep
        // quiet, so the test run has to hear it too.
        $this->assertSame(1, (int) \Illuminate\Support\Facades\DB::selectOne('PRAGMA foreign_keys')->foreign_keys);

        $this->expectException(\Illuminate\Database\QueryException::class);

        \Illuminate\Support\Facades\DB::table('product_stocks')->insert([
            'id' => 1,
            'store_id' => 1,
            'product_id' => 1,
            'batch_id' => 1,
            'quantity' => 1,
        ]);
    }

    public function test_a_pull_that_cannot_reach_the_master_says_so(): void
    {
        $this->asClient();
        $this->cashier();

        // Nothing listens there: the master is out of reach.
        config(['pos.master_url' => 'http://127.0.0.1:9']);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertFalse($answer['ok']);
        $this->assertStringContainsString('cannot be reached', $answer['error']);
    }

    public function test_payment_methods_are_pulled_from_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'payment_methods' => [[
                'id' => 9,
                'key' => 'bkash',
                'name' => 'bKash',
                'behavior' => 'standard',
                'requires_reference' => true,
                'reference_label' => 'Txn ID',
                'icon' => 'mobile',
                'color' => '#e2136e',
                'is_active' => true,
                'show_in_pos' => true,
                'sort_order' => 3,
                'is_system' => false,
                'updated_at' => '2027-01-02T10:00:00+00:00',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $method = PaymentMethod::where('key', 'bkash')->first();
        $this->assertNotNull($method);
        $this->assertSame('bKash', $method->name);
        $this->assertSame('standard', $method->behavior);
        $this->assertTrue((bool) $method->requires_reference);
    }

    public function test_pushed_sale_includes_custom_payment_method_and_reference(): void
    {
        $this->asClient();
        $this->cashier();

        PaymentMethod::create([
            'key' => 'bkash',
            'name' => 'bKash',
            'behavior' => 'standard',
            'requires_reference' => true,
            'reference_label' => 'Txn ID',
            'is_active' => true,
            'show_in_pos' => true,
            'sort_order' => 3,
            'is_system' => false,
        ]);

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);
        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);
        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 5,
            'price' => 10,
        ]);
        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        $sale = Sale::create([
            'invoice_number' => '2026/07/0002',
            'sync_id' => 'sale-sync-pm-1',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-26',
            'sale_time' => '10:00:00',
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'profit_amount' => 5,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);
        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => 1,
            'unit_price' => 10,
            'unit_cost' => 5,
            'discount' => 0,
            'flat_discount' => 0,
            'sale_date' => '2026-12-26',
            'item_type' => 'product',
        ]);
        Transaction::create([
            'sales_id' => $sale->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-26',
            'amount' => 10,
            'payment_method' => 'bkash',
            'reference' => 'TXN-99',
            'transaction_type' => 'sale',
        ]);

        Http::fake(function ($request) use ($contact) {
            if (str_contains($request->url(), '/api/sync/contacts')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => [['sync_id' => $contact->sync_id, 'contact_id' => 77]],
                    'errors' => [],
                ]);
            }

            return Http::response([
                'status' => 'success',
                'synced' => [[
                    'sync_id' => 'sale-sync-pm-1',
                    'sale_id' => 43,
                    'invoice_number' => '2026/07/0002',
                ]],
                'errors' => [],
            ]);
        });

        $push = app(\App\Services\Pos\ClientSyncService::class)->push();
        $this->assertSame(1, $push['sales']['pushed'], json_encode($push));

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sync/sales')) {
                return false;
            }

            $sales = $request->data()['sales'];
            $payment = $sales[0]['payments'][0] ?? [];

            return $sales[0]['sync_id'] === 'sale-sync-pm-1'
                && ($payment['payment_method'] ?? null) === 'bkash'
                && ($payment['reference'] ?? null) === 'TXN-99';
        });
    }

    public function test_the_counter_pushes_the_sales_it_made(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 5,
            'price' => 10,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        // A sale the counter made while the master was out of reach.
        $sale = Sale::create([
            'invoice_number' => '2026/07/0001',
            'sync_id' => 'sale-sync-1',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-26',
            'sale_time' => '10:00:00',
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'profit_amount' => 5,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $sale->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => 1,
            'unit_price' => 10,
            'unit_cost' => 5,
            'discount' => 0,
            'flat_discount' => 0,
            'sale_date' => '2026-12-26',
            'item_type' => 'product',
        ]);

        Transaction::create([
            'sales_id' => $sale->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-26',
            'amount' => 10,
            'payment_method' => 'Cash',
            'transaction_type' => 'sale',
        ]);

        Http::fake(function ($request) use ($contact) {
            // The customer of the sale is the counter's own, so it goes up first
            // and the master names it.
            if (str_contains($request->url(), '/api/sync/contacts')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => [['sync_id' => $contact->sync_id, 'contact_id' => 77]],
                    'errors' => [],
                ]);
            }

            return Http::response([
                'status' => 'success',
                'synced' => [[
                    'sync_id' => 'sale-sync-1',
                    'sale_id' => 42,
                    'invoice_number' => '2026/07/0001',
                ]],
                'errors' => [],
            ]);
        });

        $answer = app(\App\Services\Pos\ClientSyncService::class)->push();

        $this->assertSame(1, $answer['sales']['pushed']);

        $sale->refresh();
        $this->assertNotNull($sale->synced_at);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sync/sales')) {
                return false;
            }

            $sales = $request->data()['sales'];

            return $sales[0]['sync_id'] === 'sale-sync-1'
                && $sales[0]['invoice_number'] === '2026/07/0001'
                && ! empty($sales[0]['created_at'])
                && $sales[0]['cartItems'][0]['id'] === $sales[0]['cartItems'][0]['id']
                && $sales[0]['payments'][0]['payment_method'] === 'Cash';
        });
    }

    public function test_a_sale_is_pushed_only_once(): void
    {
        $this->asClient();
        $this->cashier();

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $sale = Sale::create([
            'invoice_number' => '2026/07/0001',
            'sync_id' => 'sale-sync-2',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-26',
            'total_amount' => 10,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        Http::fake(function ($request) use ($contact) {
            if (str_contains($request->url(), '/api/sync/contacts')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => [['sync_id' => $contact->sync_id, 'contact_id' => 77]],
                    'errors' => [],
                ]);
            }

            return Http::response([
                'status' => 'success',
                'synced' => [['sync_id' => 'sale-sync-2', 'sale_id' => 1]],
                'errors' => [],
            ]);
        });

        $sync = app(\App\Services\Pos\ClientSyncService::class);

        $sync->push();
        $second = $sync->push();

        // The second round finds nothing to push: the master already knows
        // the sale, so the counter stays quiet.
        $this->assertSame(0, $second['sales']['pushed']);
        $this->assertSame(0, $second['contacts']['pushed']);

        // The sale went up once - the customer went up with it, because the
        // master cannot book a sale of a customer it has never heard of.
        $sales = collect(Http::recorded())
            ->filter(fn ($pair) => str_contains($pair[0]->url(), '/api/sync/sales'));

        $this->assertCount(1, $sales);
    }

    public function test_a_customer_the_counter_created_goes_up_with_its_own_id(): void
    {
        $this->asClient();
        $this->cashier();

        // The counter creates the customer itself, while the master is away.
        $this->postJson('/contact', ['name' => 'Walk-in', 'type' => 'customer'])
            ->assertStatus(201);

        $contact = Contact::first();

        $this->assertNotNull($contact->sync_id);
        $this->assertGreaterThanOrEqual(1000000000, $contact->id);
        $this->assertNull($contact->master_id);

        Http::fake([
            'master.test/api/sync/contacts' => Http::response([
                'status' => 'success',
                'synced' => [['sync_id' => $contact->sync_id, 'contact_id' => 55, 'duplicate' => false]],
                'errors' => [],
            ]),
            'master.test/api/sync/sales' => Http::response(['status' => 'success', 'synced' => [], 'errors' => []]),
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->push();

        $this->assertSame(1, $answer['contacts']['pushed']);

        $contact->refresh();
        $this->assertSame(55, $contact->master_id);
        // The customer keeps the id the counter gave it: the sales point at it.
        $this->assertGreaterThanOrEqual(1000000000, $contact->id);
    }

    public function test_a_sale_waits_until_its_customer_is_on_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $contact = Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
            'sync_id' => 'contact-sync-1',
        ]);

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $sale = Sale::create([
            'invoice_number' => '2026/07/0002',
            'sync_id' => 'sale-sync-3',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-26',
            'total_amount' => 10,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        // The master does not know the customer yet - it could not be pushed.
        Http::fake([
            'master.test/api/sync/contacts' => Http::response([
                'status' => 'success',
                'synced' => [],
                'errors' => [['sync_id' => 'contact-sync-1', 'error' => 'no']],
            ]),
            'master.test/api/sync/sales' => Http::response(['status' => 'success', 'synced' => [], 'errors' => []]),
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->push();

        $this->assertSame(0, $answer['sales']['pushed']);
        $this->assertNull($sale->fresh()->synced_at);

        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/api/sync/sales'));
    }

    public function test_the_counter_keeps_the_counter_it_invoices_under(): void
    {
        $this->asClient();
        $this->cashier();

        app(\App\Services\Pos\ClientSyncService::class)->ensureOwnRegister();

        $register = Register::where('register_no', 7)->first();

        $this->assertNotNull($register);
        $this->assertSame('till-01', $register->sync_uuid);
    }

    public function test_a_pull_never_counts_the_counter_back(): void
    {
        // The counter has sold more than the master has seen: its own count
        // stands, and the pull may not take it back.
        $this->asClient();
        $this->cashier();

        app(\App\Services\Pos\ClientSyncService::class)->ensureOwnRegister();

        Register::where('register_no', 7)->update(['current_serial' => 9]);

        $this->fakeMaster([
            'registers' => [[
                'id' => 5,
                'register_no' => 7,
                'store_id' => 1,
                'label' => 'Counter 1',
                'prefix' => 'T1',
                'current_serial' => 4,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertSame(9, (int) Register::where('register_no', 7)->first()->current_serial);
    }

    public function test_a_reinstalled_counter_carries_on_where_it_left_off(): void
    {
        // The counter was reinstalled: its disk was wiped, so the counter it
        // invoices under is gone. The master still knows how far the sequence
        // went, and the counter picks the count up there.
        $this->asClient();
        $this->cashier();

        app(\App\Services\Pos\ClientSyncService::class)->ensureOwnRegister();

        Register::where('register_no', 7)->delete();

        $this->fakeMaster([
            'registers' => [[
                'id' => 5,
                'register_no' => 7,
                'store_id' => 1,
                'label' => 'Counter 1',
                'prefix' => 'T1',
                'current_serial' => 6,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertSame(6, (int) Register::where('register_no', 7)->first()->current_serial);
    }

    public function test_the_counter_of_another_counter_is_left_alone(): void
    {
        // The master sends the counters of every counter it knows. Only the one
        // this counter invoices under is its business.
        $this->asClient();
        $this->cashier();

        app(\App\Services\Pos\ClientSyncService::class)->ensureOwnRegister();

        $this->fakeMaster([
            'registers' => [
                [
                    'id' => 5,
                    'register_no' => 7,
                    'store_id' => 1,
                    'label' => 'Counter 1',
                    'prefix' => 'T1',
                    'current_serial' => 6,
                    'status' => 'active',
                    'sync_uuid' => 'till-01',
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
                [
                    'id' => 6,
                    'register_no' => 8,
                    'store_id' => 1,
                    'label' => 'Counter 2',
                    'prefix' => 'T2',
                    'current_serial' => 40,
                    'status' => 'active',
                    'sync_uuid' => 'till-02',
                    'updated_at' => '2026-12-26T10:00:00+00:00',
                ],
            ],
        ]);

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertSame(1, Register::where('register_no', 7)->count());
        $this->assertSame(0, Register::where('register_no', 8)->count());
    }

    public function test_a_register_is_written_by_its_number_not_by_the_masters_id(): void
    {
        // The local rows of the counter have ids of their own: after a change
        // of pairing, the master's id 2 is the local id 2 with another register
        // number, while the register this counter invoices under sits on id 3
        // and already carries the counter's uuid.
        $this->asClient();
        $this->cashier();

        $now = now()->format('Y-m-d H:i:s');

        DB::table('registers')->insert([
            [
                'id' => 2,
                'register_no' => 6,
                'store_id' => 1,
                'label' => 'Counter 2',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'old-uuid',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 3,
                'register_no' => 7,
                'store_id' => 1,
                'label' => 'Counter 2',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->fakeMaster([
            'registers' => [[
                'id' => 2,
                'register_no' => 7,
                'store_id' => 1,
                'label' => 'Counter 3',
                'prefix' => 'T3',
                'current_serial' => 4,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $own = Register::where('register_no', 7)->first();

        $this->assertNotNull($own);
        $this->assertSame(3, (int) $own->id);
        $this->assertSame('Counter 3', $own->label);
        $this->assertSame('T3', $own->prefix);
        $this->assertSame('till-01', $own->sync_uuid);
        $this->assertSame(4, (int) $own->current_serial);

        $stale = Register::where('register_no', 6)->first();

        $this->assertNotNull($stale);
        $this->assertSame(2, (int) $stale->id);
        $this->assertSame('old-uuid', $stale->sync_uuid);
        $this->assertSame('Counter 2', $stale->label);
    }

    public function test_a_register_uuid_left_on_another_row_is_released(): void
    {
        $this->asClient();
        $this->cashier();

        $now = now()->format('Y-m-d H:i:s');

        DB::table('registers')->insert([
            [
                'id' => 2,
                'register_no' => 6,
                'store_id' => 1,
                'label' => 'Counter 2',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 3,
                'register_no' => 7,
                'store_id' => 1,
                'label' => 'Counter 2',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'old-uuid',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->fakeMaster([
            'registers' => [[
                'id' => 5,
                'register_no' => 7,
                'store_id' => 1,
                'label' => 'Counter 3',
                'prefix' => 'T3',
                'current_serial' => 2,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $own = Register::where('register_no', 7)->first();

        $this->assertNotNull($own);
        $this->assertSame(3, (int) $own->id);
        $this->assertSame('till-01', $own->sync_uuid);

        $stale = Register::where('register_no', 6)->first();

        $this->assertNotNull($stale);
        $this->assertNull($stale->sync_uuid);
        $this->assertSame(1, Register::where('sync_uuid', 'till-01')->count());
    }

    public function test_permissions_seeded_with_other_ids_follow_the_masters_ids(): void
    {
        $this->asClient();
        $user = $this->cashier();

        $now = now()->format('Y-m-d H:i:s');

        DB::table('permissions')->insert([
            ['id' => 1, 'name' => 'customers', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 2, 'name' => 'pos', 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('roles')->insert([
            'id' => 9,
            'name' => 'cashier',
            'guard_name' => 'web',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('role_has_permissions')->insert([
            'permission_id' => 1,
            'role_id' => 9,
        ]);

        DB::table('model_has_roles')->insert([
            'role_id' => 9,
            'model_id' => $user->id,
            'model_type' => User::class,
        ]);

        $this->fakeMaster([
            'roles' => [[
                'id' => 1,
                'name' => 'cashier',
                'guard_name' => 'web',
            ]],
            'permissions' => [
                ['id' => 12, 'name' => 'customers', 'guard_name' => 'web'],
                ['id' => 5, 'name' => 'pos', 'guard_name' => 'web'],
            ],
            'role_has_permissions' => [
                ['permission_id' => 12, 'role_id' => 1],
                ['permission_id' => 5, 'role_id' => 1],
            ],
            'model_has_roles' => [[
                'role_id' => 1,
                'model_id' => $user->id,
                'model_type' => User::class,
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame('ok', $answer['tables']['roles'] ?? null, json_encode($answer));
        $this->assertSame('ok', $answer['tables']['permissions'] ?? null, json_encode($answer));
        $this->assertSame('ok', $answer['tables']['role_has_permissions'] ?? null, json_encode($answer));

        $this->assertSame([1], DB::table('roles')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame([5, 12], DB::table('permissions')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(
            [['permission_id' => 5, 'role_id' => 1], ['permission_id' => 12, 'role_id' => 1]],
            DB::table('role_has_permissions')
                ->orderBy('permission_id')
                ->get(['permission_id', 'role_id'])
                ->map(fn ($row) => ['permission_id' => (int) $row->permission_id, 'role_id' => (int) $row->role_id])
                ->all()
        );
        $this->assertSame(1, (int) DB::table('model_has_roles')->where('model_id', $user->id)->value('role_id'));

        $role = \Spatie\Permission\Models\Role::where('name', 'cashier')->first();
        $this->assertTrue($role->permissions->contains('name', 'customers'));
        $this->assertTrue($role->permissions->contains('name', 'pos'));
        $this->assertTrue($user->fresh()->hasRole('cashier'));
    }

    public function test_a_register_code_already_on_another_row_is_moved(): void
    {
        $this->asClient();
        $this->cashier();

        $now = now()->format('Y-m-d H:i:s');

        DB::table('registers')->insert([
            [
                'id' => 2,
                'register_no' => 6,
                'code' => 'C01',
                'store_id' => 1,
                'label' => 'Old Counter',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'old-uuid',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 3,
                'register_no' => 7,
                'code' => '07',
                'store_id' => 1,
                'label' => 'Counter 7',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->fakeMaster([
            'registers' => [[
                'id' => 12,
                'register_no' => 7,
                'code' => 'C01',
                'store_id' => 1,
                'label' => 'Counter 01',
                'prefix' => 'HMC',
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame('ok', $answer['tables']['registers'] ?? null, json_encode($answer));

        $own = Register::where('register_no', 7)->first();
        $stale = Register::where('register_no', 6)->first();

        $this->assertNotNull($own);
        $this->assertSame('C01', $own->code);
        $this->assertNotNull($stale);
        $this->assertNotSame('C01', $stale->code);
        $this->assertSame(1, Register::where('code', 'C01')->count());
    }

    public function test_taking_over_a_register_code_carries_the_invoice_sequence(): void
    {
        $this->asClient();
        $this->cashier();

        $now = now()->format('Y-m-d H:i:s');

        DB::table('registers')->insert([
            [
                'id' => 2,
                'register_no' => 6,
                'code' => 'C01',
                'store_id' => 1,
                'label' => 'Old Counter',
                'prefix' => null,
                'current_serial' => 5,
                'status' => 'active',
                'sync_uuid' => 'old-uuid',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'id' => 3,
                'register_no' => 7,
                'code' => '07',
                'store_id' => 1,
                'label' => 'Counter 7',
                'prefix' => null,
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $this->fakeMaster([
            'registers' => [[
                'id' => 12,
                'register_no' => 7,
                'code' => 'C01',
                'store_id' => 1,
                'label' => 'Counter 01',
                'prefix' => 'HMC',
                'current_serial' => 0,
                'status' => 'active',
                'sync_uuid' => 'till-01',
                'updated_at' => '2026-12-26T10:00:00+00:00',
            ]],
        ]);

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        $own = Register::where('register_no', 7)->first();

        $this->assertNotNull($own);
        $this->assertSame('C01', $own->code);
        $this->assertSame(5, (int) $own->current_serial);
    }

    public function test_the_master_requests_follow_the_certificate_setting(): void
    {
        config(['pos.verify_tls' => true]);
        $this->assertSame(['verify' => true], \App\Helpers\Pos::httpOptions());

        config(['pos.verify_tls' => false]);
        $this->assertSame(['verify' => false], \App\Helpers\Pos::httpOptions());
    }

    public function test_the_master_keeps_the_number_the_counter_brings(): void
    {
        // The master side: a pushed sale keeps the number the customer got
        // on the receipt.
        config(['pos.mode' => 'master']);

        $this->cashier();

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 5,
            'price' => 10,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        $this->postJson(route('pos.checkout'), [
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sync_id' => 'sale-sync-4',
            'invoice_number' => '2026/07/0042',
            'net_total' => 10,
            'amount_received' => 10,
            'discount' => 0,
            'payment_method' => 'Cash',
            'payments' => [],
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => 10,
                'cost' => 5,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
            ]],
        ])->assertStatus(201);

        $sale = Sale::first();

        $this->assertSame('2026/07/0042', $sale->invoice_number);
        $this->assertSame('sale-sync-4', $sale->sync_id);
    }

    public function test_the_master_accepts_a_sale_the_counter_pushes(): void
    {
        // The other end of the wire: the master receives what a counter sends
        // and books the sale as if it had sold it itself.
        config(['pos.mode' => 'master']);

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 5,
            'price' => 10,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        // The counter hands out its own token when it registers.
        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $registered = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $token = $registered['token'];

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Client-Id' => $registered['client_id'],
        ])->postJson('/api/sync/sales', [
                'store_id' => $store->id,
                'sales' => [[
                    'sync_id' => 'sale-sync-5',
                    'invoice_number' => '2026/12/0007',
                    'contact_id' => $contact->id,
                    'sale_date' => '2026-12-26',
                    'sale_time' => '10:00:00',
                    'created_at' => '2026-12-26T10:00:00+05:30',
                    'net_total' => 10,
                    'amount_received' => 14,
                    'total_charge_amount' => 0,
                    'discount' => 0,
                    'payment_status' => 'completed',
                    'created_by' => $admin->id,
                    'cartItems' => [[
                        'id' => $product->id,
                        'batch_id' => $batch->id,
                        'quantity' => 1,
                        'price' => 10,
                        'cost' => 5,
                        'discount' => 0,
                        'flat_discount' => 0,
                        'is_stock_managed' => 1,
                        'free_quantity' => 0,
                        'is_free' => false,
                    ]],
                    'charges' => [],
                    'payments' => [['payment_method' => 'Cash', 'amount' => 10]],
                ]],
            ]);

        $response->assertStatus(200);

        $this->assertSame(1, $response->json('synced_count'));
        $this->assertSame(0, $response->json('error_count'));

        $sale = Sale::where('sync_id', 'sale-sync-5')->first();

        $this->assertNotNull($sale);
        $this->assertSame('2026/12/0007', $sale->invoice_number);
        $this->assertSame($store->id, $sale->store_id);
        $this->assertEquals(10, (float) $sale->total_amount);
        $this->assertEquals(14, (float) $sale->amount_received);
        $this->assertSame(
            '2026-12-26 10:00:00',
            $sale->created_at->copy()->timezone('Asia/Colombo')->format('Y-m-d H:i:s'),
            'The master did not keep the time of the sale as the counter made it.'
        );

        // The stock of the master went down with the sale.
        $this->assertEquals(9, (float) ProductStock::first()->quantity);
    }

    public function test_the_master_does_not_book_a_sale_twice(): void
    {
        config(['pos.mode' => 'master']);

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 5,
            'price' => 10,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => 10,
        ]);

        $registered = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $token = $registered['token'];
        $headers = [
            'Authorization' => 'Bearer '.$token,
            'X-Client-Id' => $registered['client_id'],
        ];

        $sale = [
            'sync_id' => 'sale-sync-6',
            'invoice_number' => '2026/12/0008',
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-26',
            'sale_time' => '10:00:00',
            'net_total' => 10,
            'amount_received' => 10,
            'total_charge_amount' => 0,
            'discount' => 0,
            'payment_status' => 'completed',
            'created_by' => $admin->id,
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'quantity' => 1,
                'price' => 10,
                'cost' => 5,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
                'free_quantity' => 0,
                'is_free' => false,
            ]],
            'charges' => [],
            'payments' => [['payment_method' => 'Cash', 'amount' => 10]],
        ];

        $this->withHeaders($headers)
            ->postJson('/api/sync/sales', ['store_id' => $store->id, 'sales' => [$sale]])
            ->assertStatus(200);

        $this->withHeaders($headers)
            ->postJson('/api/sync/sales', ['store_id' => $store->id, 'sales' => [$sale]])
            ->assertStatus(200);

        $this->assertSame(1, Sale::where('sync_id', 'sale-sync-6')->count());
    }

    public function test_the_counter_pulls_held_carts_with_charges_and_deleted_state(): void
    {
        $this->asClient();
        $this->cashier();

        $baseCart = [
            'store_id' => 1,
            'register_id' => 1,
            'user_id' => 1,
            'contact_id' => null,
            'note' => 'Customer will return',
            'items' => [['id' => 1, 'name' => 'Cola', 'quantity' => 2, 'price' => 100]],
            'discount' => 5,
            'item_count' => 2,
            'total' => 195,
            'deposit' => 0,
            'status' => 'held',
            'expires_at' => null,
            'resumed_at' => null,
            'created_at' => '2027-01-02T10:00:00+00:00',
            'updated_at' => '2027-01-02T10:00:00+00:00',
        ];

        $this->fakeMaster([
            'held_carts' => [
                $baseCart + [
                    'sync_id' => 'cart-sync-1',
                    'label' => 'Table 5',
                    'charges' => [['id' => 1, 'name' => 'VAT', 'amount' => 10]],
                    'deleted_at' => null,
                ],
                $baseCart + [
                    'sync_id' => 'cart-sync-2',
                    'label' => 'Removed cart',
                    'charges' => [],
                    'deleted_at' => '2027-01-02 11:00:00',
                ],
            ],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame('ok', $answer['tables']['held_carts'] ?? null);

        $cart = DB::table('held_carts')->where('sync_id', 'cart-sync-1')->first();
        $this->assertNotNull($cart);
        $this->assertSame('Table 5', $cart->label);
        $this->assertSame(
            [['id' => 1, 'name' => 'VAT', 'amount' => 10]],
            json_decode($cart->charges, true)
        );
        $this->assertNull($cart->deleted_at);

        $removed = DB::table('held_carts')->where('sync_id', 'cart-sync-2')->first();
        $this->assertNotNull($removed);
        $this->assertSame('[]', $removed->charges);
        $this->assertNotNull($removed->deleted_at);
    }
}

<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\CustomField;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CustomFieldSyncTest extends TestCase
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

    private function asClient(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => null,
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

    private function fakeMaster(array $tables = []): void
    {
        $default = [
            'stores' => [],
            'settings' => [],
            'charges' => [],
            'payment_methods' => [],
            'custom_fields' => [],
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
            'shifts' => [],
            'held_carts' => [],
            'loyalty_point_transactions' => [],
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

    private function registerMasterClient(Store $store): array
    {
        config(['pos.mode' => 'master']);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate([
            'name' => 'admin',
            'guard_name' => 'web',
        ]));

        $registered = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        return [$registered['token'], $registered['client_id'], $admin];
    }

    public function test_custom_field_definitions_are_pulled_from_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $this->fakeMaster([
            'custom_fields' => [[
                'id' => 1,
                'entity' => 'product',
                'key' => 'warranty',
                'label' => 'Warranty months',
                'type' => 'number',
                'options' => [],
                'placeholder' => '12',
                'help_text' => 'Manufacturer warranty',
                'default_value' => '6',
                'is_required' => true,
                'is_active' => true,
                'sort_order' => 1,
                'updated_at' => '2027-01-02T10:00:00+00:00',
            ], [
                'id' => 2,
                'entity' => 'customer',
                'key' => 'tier',
                'label' => 'Customer tier',
                'type' => 'select',
                'options' => ['Retail', 'Wholesale'],
                'placeholder' => null,
                'help_text' => null,
                'default_value' => 'Retail',
                'is_required' => false,
                'is_active' => true,
                'sort_order' => 2,
                'updated_at' => '2027-01-02T10:00:00+00:00',
            ]],
        ]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));

        $warranty = CustomField::where('entity', 'product')->where('key', 'warranty')->first();
        $this->assertNotNull($warranty);
        $this->assertSame('Warranty months', $warranty->label);
        $this->assertTrue((bool) $warranty->is_required);
        $this->assertTrue((bool) $warranty->is_active);

        $tier = CustomField::where('entity', 'customer')->where('key', 'tier')->first();
        $this->assertNotNull($tier);
        $this->assertSame(['Retail', 'Wholesale'], $tier->options);
        $this->assertSame(2, CustomField::count());
    }

    public function test_custom_fields_removed_on_the_master_are_removed_on_the_counter(): void
    {
        $this->asClient();
        $this->cashier();

        CustomField::create([
            'entity' => 'product',
            'key' => 'old_field',
            'label' => 'Old field',
            'type' => 'text',
        ]);

        $this->fakeMaster(['custom_fields' => []]);

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pull();

        $this->assertTrue($answer['ok'], json_encode($answer));
        $this->assertSame(0, CustomField::count());
    }

    public function test_the_counter_pushes_contact_custom_fields_to_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $contact = Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
            'meta_data' => ['custom_fields' => ['tier' => 'Wholesale']],
        ]);

        Http::fake(function ($request) use ($contact) {
            if (! str_contains($request->url(), '/api/sync/contacts')) {
                return Http::response(['status' => 'success', 'data' => []]);
            }

            return Http::response([
                'status' => 'success',
                'synced' => [['sync_id' => $contact->sync_id, 'contact_id' => 55]],
                'errors' => [],
            ]);
        });

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pushWaitingContacts();
        $this->assertSame(1, $answer['contacts']['pushed']);

        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sync/contacts')) {
                return false;
            }

            $contact = $request->data()['contacts'][0];

            return ($contact['meta_data']['custom_fields']['tier'] ?? null) === 'Wholesale';
        });
    }

    public function test_the_master_keeps_contact_custom_fields_from_a_counter_and_serves_them(): void
    {
        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        [$token, $clientId] = $this->registerMasterClient($store);

        $contact = Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
            'sync_id' => 'sync-tf-1',
        ]);

        $headers = [
            'Authorization' => 'Bearer '.$token,
            'X-Client-Id' => $clientId,
        ];

        $this->withHeaders($headers)->postJson('/api/sync/contacts', [
            'contacts' => [[
                'sync_id' => 'sync-tf-1',
                'contact_id' => $contact->id,
                'name' => 'Walk-in',
                'type' => 'customer',
                'meta_data' => ['custom_fields' => ['tax_id' => 'VAT-9']],
            ]],
        ])->assertOk()->assertJson(['synced_count' => 1]);

        $contact->refresh();
        $this->assertSame('VAT-9', $contact->meta_data['custom_fields']['tax_id']);

        // An older counter that sends no meta_data leaves the master's values alone.
        $this->withHeaders($headers)->postJson('/api/sync/contacts', [
            'contacts' => [[
                'sync_id' => 'sync-tf-1',
                'contact_id' => $contact->id,
                'name' => 'Walk-in',
                'phone' => '0700000000',
                'type' => 'customer',
            ]],
        ])->assertOk();

        $contact->refresh();
        $this->assertSame('VAT-9', $contact->meta_data['custom_fields']['tax_id']);
        $this->assertSame('0700000000', $contact->phone);

        $response = $this->withHeaders($headers)->getJson('/api/sync?table=contacts');
        $response->assertOk();

        $row = collect($response->json('data'))->firstWhere('id', (string) $contact->id);
        $this->assertNotNull($row);
        $this->assertSame('VAT-9', $row['meta_data']['custom_fields']['tax_id']);
    }

    public function test_the_counter_pushes_sale_custom_fields(): void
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

        $sale = Sale::create([
            'invoice_number' => '2026/07/0002',
            'sync_id' => 'sale-sync-cf-1',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2027-01-02',
            'sale_time' => '10:00:00',
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'profit_amount' => 5,
            'status' => 'completed',
            'payment_status' => 'completed',
            'meta_data' => ['custom_fields' => ['delivery_note' => 'Gate 2']],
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
            'sale_date' => '2027-01-02',
            'item_type' => 'product',
        ]);
        Transaction::create([
            'sales_id' => $sale->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2027-01-02',
            'amount' => 10,
            'payment_method' => 'Cash',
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
                    'sync_id' => 'sale-sync-cf-1',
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

            return $sales[0]['sync_id'] === 'sale-sync-cf-1'
                && ($sales[0]['meta_data']['custom_fields']['delivery_note'] ?? null) === 'Gate 2';
        });
    }

    public function test_the_master_accepts_sale_custom_fields_pushed_by_a_counter(): void
    {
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

        [$token, $clientId, $admin] = $this->registerMasterClient($store);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Client-Id' => $clientId,
        ])->postJson('/api/sync/sales', [
            'store_id' => $store->id,
            'sales' => [[
                'sync_id' => 'sale-sync-cf-2',
                'invoice_number' => '2026/12/0008',
                'contact_id' => $contact->id,
                'sale_date' => '2027-01-02',
                'sale_time' => '10:00:00',
                'created_at' => '2027-01-02T10:00:00+05:30',
                'net_total' => 10,
                'amount_received' => 10,
                'total_charge_amount' => 0,
                'discount' => 0,
                'payment_status' => 'completed',
                'created_by' => $admin->id,
                'meta_data' => ['custom_fields' => ['delivery_note' => 'Hand over to guard']],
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

        $response->assertOk();
        $this->assertSame(1, $response->json('synced_count'));

        $sale = Sale::where('sync_id', 'sale-sync-cf-2')->firstOrFail();
        $this->assertSame('Hand over to guard', $sale->meta_data['custom_fields']['delivery_note']);
    }

    public function test_master_serves_custom_field_definitions_to_counters(): void
    {
        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        [$token, $clientId] = $this->registerMasterClient($store);

        CustomField::create([
            'entity' => 'sale',
            'key' => 'channel',
            'label' => 'Sales channel',
            'type' => 'select',
            'options' => ['Store', 'Online'],
            'is_active' => true,
            'sort_order' => 3,
        ]);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$token,
            'X-Client-Id' => $clientId,
        ])->getJson('/api/sync?table=custom_fields');

        $response->assertOk();
        $this->assertSame(1, $response->json('count'));

        $row = $response->json('data.0');
        $this->assertSame('sale', $row['entity']);
        $this->assertSame('channel', $row['key']);
        $this->assertSame(['Store', 'Online'], $row['options']);
    }
}

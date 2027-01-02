<?php

namespace Tests\Feature\Charges;

use App\Models\Charge;
use App\Models\Contact;
use App\Models\HeldCart;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\SaleAdjustment;
use App\Models\SaleItem;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use App\Services\ReceiptDataService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SaleAdjustmentTest extends TestCase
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

    private function store(): Store
    {
        return Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);
    }

    private function contact(): Contact
    {
        return Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
    }

    private function productWithStock(Store $store, int $quantity = 10, float $price = 100): array
    {
        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-'.uniqid(),
            'cost' => 20,
            'price' => $price,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return [$product, $batch];
    }

    private function cashier(Store $store): User
    {
        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $this->actingAs($user);

        return $user;
    }

    private function checkoutPayload(Product $product, ProductBatch $batch, array $extra = []): array
    {
        return array_merge([
            'contact_id' => Contact::first()->id,
            'sale_date' => now()->toDateString(),
            'sale_time' => '10:00:00',
            'net_total' => 100,
            'amount_received' => 100,
            'discount' => 0,
            'payment_method' => 'Cash',
            'payments' => [],
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => 100,
                'cost' => 20,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
            ]],
        ], $extra);
    }

    public function test_configured_charges_are_stored_as_sale_adjustments(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);
        $this->cashier($store);

        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);
        $delivery = Charge::create([
            'name' => 'Delivery',
            'charge_type' => 'delivery_fee',
            'rate_value' => 50,
            'rate_type' => 'fixed',
            'is_active' => true,
        ]);

        $payload = $this->checkoutPayload($product, $batch, [
            'net_total' => 160,
            'amount_received' => 160,
            'charges' => [
                [
                    'id' => $vat->id,
                    'name' => 'VAT',
                    'charge_type' => 'tax',
                    'rate_value' => 10,
                    'rate_type' => 'percentage',
                ],
                [
                    'id' => $delivery->id,
                    'name' => 'Delivery',
                    'charge_type' => 'delivery_fee',
                    'rate_value' => 50,
                    'rate_type' => 'fixed',
                ],
            ],
        ]);

        $this->postJson(route('pos.checkout'), $payload)->assertStatus(201);

        $sale = Sale::latest('id')->firstOrFail();
        $this->assertSame(60.0, (float) $sale->total_charge_amount);

        $this->assertSame(1, SaleItem::where('sale_id', $sale->id)->count(), 'Product lines stay in sale_items.');
        $this->assertSame(0, SaleItem::where('sale_id', $sale->id)->where('item_type', 'charge')->count());

        $adjustments = SaleAdjustment::where('sale_id', $sale->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $adjustments);

        $this->assertSame('tax', $adjustments[0]->kind);
        $this->assertSame('VAT', $adjustments[0]->name);
        $this->assertSame($vat->id, (int) $adjustments[0]->charge_id);
        $this->assertSame('percentage', $adjustments[0]->rate_type);
        $this->assertEquals(10, (float) $adjustments[0]->rate_value);
        $this->assertEquals(100, (float) $adjustments[0]->base_amount);
        $this->assertEquals(10, (float) $adjustments[0]->amount);

        $this->assertSame('delivery_fee', $adjustments[1]->kind);
        $this->assertSame($delivery->id, (int) $adjustments[1]->charge_id);
        $this->assertEquals(50, (float) $adjustments[1]->amount);

        $receipt = ReceiptDataService::getReceiptData($sale->id);
        $this->assertCount(1, $receipt['salesItems']);
        $this->assertCount(2, $receipt['adjustments']);
        $this->assertSame('VAT', $receipt['adjustments'][0]['name']);
        $this->assertEquals(10, $receipt['adjustments'][0]['amount']);

        // A charge that is on a sale cannot be deleted out from under it.
        $this->deleteJson(route('charges.destroy', $vat->id))->assertStatus(409);
        $this->assertNotNull(Charge::find($vat->id));
    }

    public function test_a_return_reverses_original_adjustments_and_links_them(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store, 10, 50);
        $this->cashier($store);

        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);
        $delivery = Charge::create([
            'name' => 'Delivery',
            'charge_type' => 'delivery_fee',
            'rate_value' => 50,
            'rate_type' => 'fixed',
            'is_active' => true,
        ]);

        // Original sale of two units: 100 product + 10 VAT + 50 delivery.
        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'net_total' => 160,
            'amount_received' => 160,
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => 2,
                'price' => 50,
                'cost' => 20,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
            ]],
            'charges' => [
                ['id' => $vat->id, 'name' => 'VAT', 'charge_type' => 'tax', 'rate_value' => 10, 'rate_type' => 'percentage'],
                ['id' => $delivery->id, 'name' => 'Delivery', 'charge_type' => 'delivery_fee', 'rate_value' => 50, 'rate_type' => 'fixed'],
            ],
        ]))->assertStatus(201);

        $original = Sale::latest('id')->firstOrFail();
        $originalAdjustments = SaleAdjustment::where('sale_id', $original->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $originalAdjustments);

        // Return one of the two units: half of each adjustment comes back.
        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'net_total' => -80,
            'amount_received' => -80,
            'return_sale' => true,
            'return_sale_id' => $original->id,
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => -1,
                'price' => 50,
                'cost' => 20,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
            ]],
            'charges' => [
                ['id' => $vat->id, 'name' => 'VAT', 'charge_type' => 'tax', 'rate_value' => -10, 'rate_type' => 'percentage'],
                ['id' => $delivery->id, 'name' => 'Delivery', 'charge_type' => 'delivery_fee', 'rate_value' => -50, 'rate_type' => 'fixed'],
            ],
        ]))->assertStatus(201);

        $return = Sale::where('sale_type', 'return')->firstOrFail();
        $this->assertSame($original->id, (int) $return->reference_id);
        $this->assertEquals(-30, (float) $return->total_charge_amount);

        $reversals = SaleAdjustment::where('sale_id', $return->id)->orderBy('sort_order')->get();
        $this->assertCount(2, $reversals);
        $this->assertSame($originalAdjustments[0]->id, (int) $reversals[0]->parent_adjustment_id);
        $this->assertSame($originalAdjustments[1]->id, (int) $reversals[1]->parent_adjustment_id);
        $this->assertEquals(-5, (float) $reversals[0]->amount);
        $this->assertEquals(-25, (float) $reversals[1]->amount);

        $this->assertSame(0, SaleItem::where('sale_id', $return->id)->where('item_type', 'charge')->count());
        $this->assertSame(9, (int) ProductStock::where('batch_id', $batch->id)->first()->quantity);
    }

    public function test_editing_a_sale_replaces_its_adjustments(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $this->contact();
        [$product, $batch] = $this->productWithStock($store);
        $this->cashier($store);

        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);
        $delivery = Charge::create([
            'name' => 'Delivery',
            'charge_type' => 'delivery_fee',
            'rate_value' => 50,
            'rate_type' => 'fixed',
            'is_active' => true,
        ]);

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'net_total' => 110,
            'amount_received' => 110,
            'charges' => [
                ['id' => $vat->id, 'name' => 'VAT', 'charge_type' => 'tax', 'rate_value' => 10, 'rate_type' => 'percentage'],
            ],
        ]))->assertStatus(201);

        $sale = Sale::latest('id')->firstOrFail();

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'edit_sale' => true,
            'edit_sale_id' => $sale->id,
            'net_total' => 150,
            'amount_received' => 150,
            'charges' => [
                ['id' => $delivery->id, 'name' => 'Delivery', 'charge_type' => 'delivery_fee', 'rate_value' => 50, 'rate_type' => 'fixed'],
            ],
        ]))->assertStatus(201);

        $active = SaleAdjustment::where('sale_id', $sale->id)->get();
        $this->assertCount(1, $active);
        $this->assertSame('Delivery', $active[0]->name);
        $this->assertSame(1, SaleItem::where('sale_id', $sale->id)->where('product_id', $product->id)->count());
        $this->assertSame(1, SaleItem::where('sale_id', $sale->id)->count());
        $this->assertEquals(50, (float) $sale->fresh()->total_charge_amount);
    }

    public function test_held_carts_keep_charges_and_discount(): void
    {
        $store = $this->store();
        $this->contact();
        [$product, $batch] = $this->productWithStock($store);
        $this->cashier($store);

        $response = $this->postJson(route('held-carts.store'), [
            'contact_id' => Contact::first()->id,
            'items' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => 1,
                'price' => 100,
                'cost' => 20,
                'discount' => 0,
                'flat_discount' => 0,
            ]],
            'charges' => [
                ['id' => 1, 'name' => 'VAT', 'charge_type' => 'tax', 'rate_value' => 10, 'rate_type' => 'percentage'],
                ['id' => 2, 'name' => 'Delivery', 'charge_type' => 'delivery_fee', 'rate_value' => 5, 'rate_type' => 'fixed'],
            ],
            'discount' => 10,
        ]);

        $response->assertStatus(201);
        $held = HeldCart::firstOrFail();
        $this->assertCount(2, $held->charges);
        $this->assertEquals(10, (float) $held->discount);
        // 100 - 10 discount = 90; VAT 10% = 9; fixed fee = 5.
        $this->assertEquals(104, (float) $held->total);

        $resumed = $this->postJson(route('held-carts.resume', $held->id));
        $resumed->assertOk();
        $this->assertCount(2, $resumed->json('charges'));
        $this->assertEquals(10, (float) $resumed->json('discount'));
    }

    public function test_legacy_charge_sale_items_are_backfilled_and_soft_deleted(): void
    {
        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $sale = Sale::create([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => 110,
            'total_charge_amount' => 10,
            'discount' => 0,
            'amount_received' => 110,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        DB::table('sale_items')->insert([
            'sale_id' => $sale->id,
            'item_type' => 'charge',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'base_amount' => 100,
            'description' => 'VAT',
            'sale_date' => now()->toDateString(),
            'quantity' => 1,
            'unit_price' => 10,
            'unit_cost' => 0,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2027_01_02_000007_create_sale_adjustments_table.php');
        $migration->up();

        $adjustment = SaleAdjustment::where('sale_id', $sale->id)->firstOrFail();
        $this->assertSame('VAT', $adjustment->name);
        $this->assertSame('tax', $adjustment->kind);
        $this->assertEquals(10, (float) $adjustment->amount);
        $this->assertNotNull(DB::table('sale_items')->where('sale_id', $sale->id)->value('deleted_at'));
    }

    public function test_a_counter_sale_push_stores_adjustments_on_the_master(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);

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

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$registered['token'],
            'X-Client-Id' => $registered['client_id'],
        ])->postJson('/api/sync/sales', [
            'store_id' => $store->id,
            'sales' => [[
                'sync_id' => 'sale-sync-adjustment-1',
                'invoice_number' => now()->year.'/12/0001',
                'contact_id' => $contact->id,
                'sale_date' => now()->toDateString(),
                'sale_time' => '10:00:00',
                'net_total' => 110,
                'amount_received' => 110,
                'total_charge_amount' => 10,
                'discount' => 0,
                'payment_status' => 'completed',
                'created_by' => $admin->id,
                'cartItems' => [[
                    'id' => $product->id,
                    'batch_id' => $batch->id,
                    'quantity' => 1,
                    'price' => 100,
                    'cost' => 20,
                    'discount' => 0,
                    'flat_discount' => 0,
                    'is_stock_managed' => 1,
                ]],
                'adjustments' => [[
                    'id' => 999,
                    'charge_id' => 999,
                    'kind' => 'tax',
                    'name' => 'VAT',
                    'description' => 'VAT',
                    'charge_type' => 'tax',
                    'rate_value' => 10,
                    'rate_type' => 'percentage',
                    'base_amount' => 100,
                    'amount' => 10,
                ]],
                // A legacy older master payload is also accepted.
                'charges' => [[
                    'id' => 999,
                    'name' => 'VAT',
                    'charge_type' => 'tax',
                    'rate_value' => 10,
                    'rate_type' => 'percentage',
                ]],
                'payments' => [['payment_method' => 'Cash', 'amount' => 110]],
            ]],
        ]);

        $response->assertOk()->assertJson(['synced_count' => 1, 'error_count' => 0]);

        $sale = Sale::where('sync_id', 'sale-sync-adjustment-1')->firstOrFail();
        $adjustment = SaleAdjustment::where('sale_id', $sale->id)->firstOrFail();

        $this->assertSame('VAT', $adjustment->name);
        $this->assertSame($vat->id, (int) $adjustment->charge_id, 'Counter id resolved to the master charge by name.');
        $this->assertEquals(10, (float) $adjustment->amount);
        $this->assertEquals(10, (float) $sale->total_charge_amount);
        $this->assertSame(0, SaleItem::where('sale_id', $sale->id)->where('item_type', 'charge')->count());
    }

    public function test_a_legacy_charges_payload_still_creates_an_adjustment(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $this->contact();
        [$product, $batch] = $this->productWithStock($store);
        $this->cashier($store);

        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'net_total' => 110,
            'amount_received' => 110,
            'charges' => [[
                'id' => $vat->id,
                'name' => 'VAT',
                'charge_type' => 'tax',
                'rate_value' => 10,
                'rate_type' => 'percentage',
            ]],
        ]))->assertStatus(201);

        $sale = Sale::latest('id')->firstOrFail();
        $this->assertSame(1, SaleAdjustment::where('sale_id', $sale->id)->count());
        $this->assertEquals(10, (float) SaleAdjustment::where('sale_id', $sale->id)->value('amount'));
    }

    public function test_return_page_after_edit_uses_active_items_and_exposes_reversal_basis(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $this->contact();
        [$product, $batch] = $this->productWithStock($store);
        $this->cashier($store);

        $delivery = Charge::create([
            'name' => 'Delivery',
            'charge_type' => 'delivery_fee',
            'rate_value' => 50,
            'rate_type' => 'fixed',
            'is_active' => true,
        ]);

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'net_total' => 150,
            'amount_received' => 150,
            'charges' => [[
                'id' => $delivery->id,
                'name' => 'Delivery',
                'charge_type' => 'delivery_fee',
                'rate_value' => 50,
                'rate_type' => 'fixed',
            ]],
        ]))->assertStatus(201);

        $sale = Sale::latest('id')->firstOrFail();

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($product, $batch, [
            'edit_sale' => true,
            'edit_sale_id' => $sale->id,
            'net_total' => 250,
            'amount_received' => 250,
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'name' => $product->name,
                'quantity' => 2,
                'price' => 100,
                'cost' => 20,
                'discount' => 0,
                'flat_discount' => 0,
                'is_stock_managed' => 1,
            ]],
            'charges' => [[
                'id' => $delivery->id,
                'name' => 'Delivery',
                'charge_type' => 'delivery_fee',
                'rate_value' => 50,
                'rate_type' => 'fixed',
            ]],
        ]))->assertStatus(201);

        $this->assertSame(1, SaleItem::where('sale_id', $sale->id)->count());
        $this->assertSame(2, SaleItem::withTrashed()->where('sale_id', $sale->id)->count());

        Setting::create([
            'meta_key' => 'misc_settings',
            'meta_value' => json_encode(['cart_first_focus' => 'quantity']),
        ]);

        $this->get(route('pos.return', $sale->id))
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('POS/POS')
                ->has('products', 1)
                ->where('default_charges.0.name', 'Delivery')
                ->where('default_charges.0.original_amount', 50)
                ->where('default_charges.0.original_quantity', 2)
            );
    }
}

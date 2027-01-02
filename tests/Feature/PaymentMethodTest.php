<?php

namespace Tests\Feature;

use App\Models\CashLog;
use App\Models\Contact;
use App\Models\PaymentMethod;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Purchase;
use App\Models\PurchaseTransaction;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use App\Services\PaymentMethodService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentMethodTest extends TestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require __DIR__.'/../../bootstrap/app.php';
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

    private function admin(Store $store): User
    {
        return User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
    }

    private function contact(string $name = 'Walk-in'): Contact
    {
        return Contact::create(['name' => $name, 'type' => 'customer']);
    }

    private function productWithStock(Store $store, int $quantity = 10): array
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
            'cost' => 5,
            'price' => 10,
        ]);

        ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return [$product, $batch];
    }

    private function checkoutPayload(Store $store, Contact $contact, Product $product, ProductBatch $batch, array $overrides = []): array
    {
        return array_merge([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'sale_time' => '10:00:00',
            'net_total' => 10,
            'amount_received' => 10,
            'discount' => 0,
            'payment_method' => 'none',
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
            'charges' => [],
        ], $overrides);
    }

    public function test_defaults_are_seeded_and_crud_respects_system_and_history_rules(): void
    {
        $this->assertSame(6, PaymentMethod::count());
        $this->assertSame('cash', PaymentMethodService::behaviorOf('Cash'));
        $this->assertSame('credit', PaymentMethodService::behaviorOf('Credit'));
        $this->assertSame('account', PaymentMethodService::behaviorOf('Account Balance'));

        $store = $this->store();
        $admin = $this->admin($store);

        $created = $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'bKash',
            'behavior' => 'standard',
            'requires_reference' => true,
            'reference_label' => 'Txn ID',
            'icon' => 'mobile',
            'color' => '#e2136e',
            'is_active' => true,
            'show_in_pos' => true,
            'sort_order' => 3,
        ]);

        $created->assertCreated()
            ->assertJsonPath('payment_method.name', 'bKash')
            ->assertJsonPath('payment_method.key', 'bkash')
            ->assertJsonPath('payment_method.behavior', 'standard')
            ->assertJsonPath('payment_method.requires_reference', true)
            ->assertJsonPath('payment_method.show_in_pos', true);

        $method = PaymentMethod::where('key', 'bkash')->firstOrFail();

        $updated = $this->actingAs($admin)->putJson("/payment-methods/{$method->id}", [
            'name' => 'bKash Mobile',
            'key' => 'hacked-key',
            'behavior' => 'standard',
            'requires_reference' => false,
            'reference_label' => 'Txn ID',
            'icon' => 'mobile',
            'color' => '#e2136e',
            'is_active' => true,
            'show_in_pos' => true,
            'sort_order' => 8,
        ]);

        $updated->assertOk()
            ->assertJsonPath('payment_method.name', 'bKash Mobile')
            ->assertJsonPath('payment_method.key', 'bkash')
            ->assertJsonPath('payment_method.requires_reference', false);

        $this->assertSame('bkash', $method->fresh()->key);

        $cash = PaymentMethod::where('key', 'Cash')->firstOrFail();
        $this->actingAs($admin)
            ->deleteJson("/payment-methods/{$cash->id}")
            ->assertStatus(409);

        $contact = $this->contact();
        Transaction::create([
            'sales_id' => null,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => now()->toDateString(),
            'amount' => 10,
            'payment_method' => 'bkash',
            'transaction_type' => 'account',
        ]);

        $this->actingAs($admin)
            ->deleteJson("/payment-methods/{$method->id}")
            ->assertStatus(409);

        $unused = $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'Unused Wallet',
            'behavior' => 'standard',
            'is_active' => true,
            'show_in_pos' => true,
        ])->assertCreated()->json('payment_method');

        $this->actingAs($admin)
            ->deleteJson("/payment-methods/{$unused['id']}")
            ->assertOk();
    }

    public function test_invalid_payment_method_configuration_is_rejected(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'Cash',
            'behavior' => 'standard',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'Moon Pay',
            'behavior' => 'teleport',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'Cash Extra',
            'key' => 'Cash',
            'behavior' => 'standard',
        ])->assertStatus(422);

        $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => '',
            'behavior' => 'standard',
        ])->assertStatus(422);
    }

    public function test_custom_standard_method_requires_reference_and_saves_it(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $contact = $this->contact('Customer One');
        [$product, $batch] = $this->productWithStock($store);

        $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'bKash',
            'behavior' => 'standard',
            'requires_reference' => true,
            'reference_label' => 'Txn ID',
            'show_in_pos' => true,
            'is_active' => true,
        ])->assertCreated();

        $withoutReference = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payments' => [['payment_method' => 'bkash', 'amount' => 10]]]
        ));

        $withoutReference->assertStatus(422);
        $this->assertSame(0, Sale::count());

        $withReference = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payments' => [['payment_method' => 'bkash', 'amount' => 10, 'reference' => 'TX-123']]]
        ));

        $withReference->assertStatus(201);

        $transaction = Transaction::firstOrFail();
        $this->assertSame('bkash', $transaction->payment_method);
        $this->assertSame('TX-123', $transaction->reference);
        $this->assertSame(0, CashLog::count());
        $this->assertEquals(0, (float) $contact->fresh()->balance);
    }

    public function test_custom_cash_method_creates_cash_log_and_is_included_in_cash_summary(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $contact = $this->contact();

        PaymentMethod::create([
            'key' => 'wallet_cash',
            'name' => 'Digital Wallet Cash',
            'behavior' => 'cash',
            'icon' => 'wallet',
            'color' => '#00695c',
            'is_active' => true,
            'show_in_pos' => true,
            'sort_order' => 2,
            'is_system' => false,
        ]);

        [$product, $batch] = $this->productWithStock($store);

        $response = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payments' => [['payment_method' => 'wallet_cash', 'amount' => 10]]]
        ));

        $response->assertStatus(201);

        $transaction = Transaction::firstOrFail();
        $this->assertSame('wallet_cash', $transaction->payment_method);

        $log = CashLog::where('source', 'sales')->firstOrFail();
        $this->assertEquals(10, (float) $log->amount);

        $this->assertContains('wallet_cash', PaymentMethodService::keysForBehavior('cash'));

        $reportResponse = $this->actingAs($admin)->get('/reports/summary-report?start_date='.now()->toDateString().'&end_date='.now()->toDateString());
        $reportResponse->assertOk();
        $report = $reportResponse->viewData('page')['props']['report'];
        $this->assertEquals(10, (float) $report['cash_sale']);
    }

    public function test_custom_credit_method_updates_customer_balance_and_is_excluded_from_payment_ledger(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $contact = $this->contact('Credit Customer');
        [$product, $batch] = $this->productWithStock($store);

        PaymentMethod::create([
            'key' => 'store_credit',
            'name' => 'Store Credit',
            'behavior' => 'credit',
            'is_active' => true,
            'show_in_pos' => true,
            'sort_order' => 7,
            'is_system' => false,
        ]);

        $response = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payments' => [['payment_method' => 'store_credit', 'amount' => 10]]]
        ));

        $response->assertStatus(201);

        $transaction = Transaction::firstOrFail();
        $this->assertSame('store_credit', $transaction->payment_method);
        $this->assertEquals(-10, (float) $contact->fresh()->balance);
        $this->assertContains('store_credit', PaymentMethodService::balanceMethodKeys());
    }

    public function test_inactive_and_unknown_methods_are_rejected_but_legacy_cash_payload_still_works(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store, 20);

        PaymentMethod::where('key', 'Card')->update(['is_active' => false]);

        $inactive = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payments' => [['payment_method' => 'Card', 'amount' => 10]]]
        ));
        $inactive->assertStatus(422);

        $unknown = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payments' => [['payment_method' => 'MoonPay', 'amount' => 10]]]
        ));
        $unknown->assertStatus(422);

        $legacyCash = $this->actingAs($admin)->postJson(route('pos.checkout'), $this->checkoutPayload(
            $store, $contact, $product, $batch,
            ['payment_method' => 'Cash', 'payments' => []]
        ));

        $legacyCash->assertStatus(201);

        $transaction = Transaction::firstOrFail();
        $this->assertSame('Cash', $transaction->payment_method);
        $this->assertSame(1, CashLog::count());
        $this->assertEquals(0, (float) $contact->fresh()->balance);
    }

    public function test_custom_method_works_for_purchase_payments_with_reference(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $vendor = Contact::create(['name' => 'Supplier', 'type' => 'vendor']);

        PaymentMethod::create([
            'key' => 'bkash',
            'name' => 'bKash',
            'behavior' => 'standard',
            'requires_reference' => true,
            'reference_label' => 'Txn ID',
            'is_active' => true,
            'show_in_pos' => true,
            'sort_order' => 7,
            'is_system' => false,
        ]);

        $product = Product::create([
            'name' => 'Stapler',
            'sku' => 'SKU-'.uniqid(),
            'unit' => 'pcs',
            'is_stock_managed' => 1,
        ]);
        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'DEFAULT',
            'cost' => 280,
            'price' => 450,
        ]);

        $response = $this->actingAs($admin)->postJson('/purchase/store', [
            'store_id' => $store->id,
            'contact_id' => $vendor->id,
            'purchase_date' => '2027-01-02',
            'reference_no' => 'PO-PM-1',
            'discount' => 0,
            'net_total' => 560,
            'profit_amount' => 340,
            'cartItems' => [[
                'id' => $product->id,
                'batch_id' => $batch->id,
                'batch_number' => $batch->batch_number,
                'name' => $product->name,
                'product_type' => 'simple',
                'status' => 'existing',
                'quantity' => 2,
                'cost' => 280,
                'price' => 450,
            ]],
            'payments' => [[
                'payment_method' => 'bkash',
                'amount' => 560,
                'reference' => 'PUR-REF-1',
            ]],
        ]);

        $response->assertStatus(201);

        $transaction = PurchaseTransaction::firstOrFail();
        $this->assertSame('bkash', $transaction->payment_method);
        $this->assertSame('PUR-REF-1', $transaction->reference);
        $this->assertSame(0, CashLog::count());

        $purchase = Purchase::firstOrFail();
        $this->assertSame('completed', $purchase->status);
    }

    public function test_client_mode_cannot_modify_payment_methods(): void
    {
        config(['pos.mode' => 'client']);

        $store = $this->store();
        $admin = $this->admin($store);

        $this->actingAs($admin)->postJson('/payment-methods', [
            'name' => 'Client Wallet',
            'behavior' => 'standard',
        ])->assertStatus(403);

        $cash = PaymentMethod::where('key', 'Cash')->firstOrFail();
        $this->actingAs($admin)->deleteJson("/payment-methods/{$cash->id}")
            ->assertStatus(403);
    }
}

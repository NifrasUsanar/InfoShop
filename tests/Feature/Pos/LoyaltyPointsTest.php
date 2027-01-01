<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\LoyaltyPointTransaction;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class LoyaltyPointsTest extends TestCase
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

    private function customer(string $name = 'Customer'): Contact
    {
        return Contact::create(['name' => $name, 'type' => 'customer']);
    }

    private function productWithStock(Store $store, int $quantity = 20): array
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

    private function cartItem(Product $product, ProductBatch $batch, int $quantity = 10): array
    {
        return [
            'id' => $product->id,
            'batch_id' => $batch->id,
            'name' => $product->name,
            'quantity' => $quantity,
            'price' => 10,
            'cost' => 5,
            'discount' => 0,
            'flat_discount' => 0,
            'is_stock_managed' => 1,
        ];
    }

    private function checkoutPayload(array $item, array $extra = []): array
    {
        return array_merge([
            'store_id' => 1,
            'contact_id' => 1,
            'net_total' => 100,
            'amount_received' => 100,
            'discount' => 0,
            'profit_amount' => 50,
            'payment_method' => 'Cash',
            'payments' => [],
            'cartItems' => [$item],
        ], $extra);
    }

    private function admin(): User
    {
        $user = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $this->actingAs($user);

        return $user;
    }

    private function loyaltySettings(float $amountPerPoint = 10, float $cap = 0, float $minRedeem = 0): void
    {
        Setting::updateOrCreate(
            ['meta_key' => 'loyalty_points_settings'],
            ['meta_value' => json_encode([
                'amount_per_point' => $amountPerPoint,
                'max_points_per_purchase' => $cap,
                'points_expiration_days' => 0,
                'min_points_for_redeem' => $minRedeem,
            ])]
        );
    }

    public function test_a_completed_sale_earns_points_from_the_sale_total(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store);
        $this->customer('Guest');
        $customer = $this->customer('John');
        $this->loyaltySettings(10);
        $this->admin();

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($this->cartItem($product, $batch), [
            'contact_id' => $customer->id,
        ]))->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertSame(10.0, (float) $sale->loyalty_points_earned);
        $this->assertSame(10.0, (float) $customer->fresh()->loyalty_points);

        $transaction = LoyaltyPointTransaction::where('type', 'earn')->firstOrFail();
        $this->assertSame(10.0, (float) $transaction->points);
        $this->assertSame($sale->id, (int) $transaction->reference_id);
    }

    public function test_points_are_capped_and_the_guest_customer_earns_none(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store);
        $guest = $this->customer('Guest');
        $customer = $this->customer('John');
        $this->loyaltySettings(10, 5);
        $this->admin();

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($this->cartItem($product, $batch), [
            'contact_id' => $guest->id,
        ]))->assertStatus(201);

        $this->assertSame(0, LoyaltyPointTransaction::count());
        $this->assertSame(0.0, (float) $guest->fresh()->loyalty_points);

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($this->cartItem($product, $batch), [
            'contact_id' => $customer->id,
        ]))->assertStatus(201);

        $this->assertSame(5.0, (float) $customer->fresh()->loyalty_points);
    }

    public function test_a_customer_can_redeem_points_at_checkout(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store);
        $this->customer('Guest');
        $customer = $this->customer('John');
        $customer->loyalty_points = 20;
        $customer->loyalty_points_balance = 20;
        $customer->saveQuietly();
        $this->loyaltySettings(10, 0, 2);
        $this->admin();

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($this->cartItem($product, $batch), [
            'contact_id' => $customer->id,
            'loyalty_points_redeemed' => 5,
            'loyalty_discount' => 50,
            'net_total' => 50,
            'amount_received' => 50,
            'profit_amount' => 0,
        ]))->assertStatus(201);

        $sale = Sale::firstOrFail();

        $this->assertSame(5.0, (float) $sale->loyalty_points_redeemed);
        $this->assertSame(50.0, (float) $sale->loyalty_discount);
        // 20 - 5 redeemed + 5 earned on the net total of 50.
        $this->assertSame(20.0, (float) $customer->fresh()->loyalty_points);

        $redeem = LoyaltyPointTransaction::where('type', 'redeem')->firstOrFail();
        $this->assertSame(-5.0, (float) $redeem->points);
    }

    public function test_counter_loyalty_entries_wait_for_the_sync_with_a_sync_id(): void
    {
        $store = $this->store();
        $this->customer('Guest');
        $customer = $this->customer('John');
        $this->loyaltySettings(10);
        $this->admin();

        config(['pos.mode' => 'client']);

        $transaction = \App\Services\LoyaltyService::adjust($customer, 5, 'Counter adjustment', $store->id);

        $this->assertNotEmpty($transaction->sync_id);
        $this->assertNull($transaction->fresh()->synced_at);

        $transaction->synced_at = now();
        $transaction->saveQuietly();
        $transaction->update(['description' => 'Changed on counter']);

        $this->assertNull($transaction->fresh()->synced_at);
    }

    public function test_redeeming_more_points_than_the_customer_has_is_rejected(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store);
        $this->customer('Guest');
        $customer = $this->customer('John');
        $customer->loyalty_points = 2;
        $customer->saveQuietly();
        $this->loyaltySettings(10, 0, 2);
        $this->admin();

        $this->postJson(route('pos.checkout'), $this->checkoutPayload($this->cartItem($product, $batch), [
            'contact_id' => $customer->id,
            'loyalty_points_redeemed' => 50,
            'loyalty_discount' => 500,
            'net_total' => 0,
            'amount_received' => 0,
            'profit_amount' => 0,
        ]))->assertStatus(422);

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, LoyaltyPointTransaction::count());
    }

    public function test_a_pushed_sale_mirrors_its_loyalty_ledger_on_the_master(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store);
        $this->customer('Guest');
        $customer = $this->customer('John');
        $customer->loyalty_points = 10;
        $customer->saveQuietly();
        $this->loyaltySettings(10);
        $this->admin();

        $payload = $this->checkoutPayload($this->cartItem($product, $batch), [
            'contact_id' => $customer->id,
            'net_total' => 80,
            'amount_received' => 80,
            'profit_amount' => 30,
            'from_sync' => true,
            'sync_id' => 'sale-sync-001',
            'loyalty_transactions' => [
                [
                    'sync_id' => 'loyalty-redeem-001',
                    'contact_id' => $customer->id,
                    'store_id' => $store->id,
                    'points' => -2,
                    'type' => 'redeem',
                    'description' => 'Redeemed on counter',
                ],
                [
                    'sync_id' => 'loyalty-earn-001',
                    'contact_id' => $customer->id,
                    'store_id' => $store->id,
                    'points' => 5,
                    'type' => 'earn',
                    'description' => 'Earned on counter',
                ],
            ],
        ]);

        $this->postJson(route('pos.checkout'), $payload)->assertStatus(201);

        $this->assertSame(13.0, (float) $customer->fresh()->loyalty_points);
        $this->assertDatabaseHas('loyalty_point_transactions', ['sync_id' => 'loyalty-redeem-001', 'points' => -2]);
        $this->assertDatabaseHas('loyalty_point_transactions', ['sync_id' => 'loyalty-earn-001', 'points' => 5]);

        // A second copy of the same ledger entry is ignored by the loyalty API.
        Sanctum::actingAs($this->admin());
        $apiPayload = ['loyalty_transactions' => [[
            'sync_id' => 'loyalty-earn-001',
            'contact_id' => $customer->id,
            'store_id' => $store->id,
            'points' => 5,
            'type' => 'earn',
            'description' => 'Earned on counter',
        ]]];

        $this->postJson('/api/sync/loyalty-transactions', $apiPayload)
            ->assertOk()
            ->assertJsonPath('synced.0.duplicate', true);

        $this->assertSame(13.0, (float) $customer->fresh()->loyalty_points);
        $this->assertSame(1, LoyaltyPointTransaction::where('sync_id', 'loyalty-earn-001')->count());
    }
}

<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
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
use Tests\TestCase;

/**
 * Phase 0 — the correctness guarantees the offline replica depends on:
 *
 *  - a retried checkout never creates a second sale (idempotency);
 *  - a cart that is short on stock is still booked; the stock goes negative
 *    and says how much is missing (the shop is never turned away);
 *  - every counter invoices under its own register, with its own serial.
 */
class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Run against an isolated in-memory database — the development database
     * must never be wiped by a test run.
     */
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
        return Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
        ]);
    }

    /**
     * A stock-managed product with one batch and the given quantity.
     */
    private function productWithStock(Store $store, int $quantity): array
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

        $stock = ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => $batch->id,
            'product_id' => $product->id,
            'quantity' => $quantity,
        ]);

        return [$product, $batch, $stock];
    }

    private function cartItem(Product $product, ProductBatch $batch, int $quantity): array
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

    private function payload(array $cartItems, array $extra = []): array
    {
        return array_merge([
            'store_id' => 1,
            'contact_id' => 1,
            'net_total' => 10,
            'amount_received' => 10,
            'discount' => 0,
            'payment_method' => 'Cash',
            'payments' => [],
            'cartItems' => $cartItems,
        ], $extra);
    }

    private function actingAsCashier(): User
    {
        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $this->actingAs($user);

        return $user;
    }

    public function test_a_retried_checkout_does_not_create_a_second_sale(): void
    {
        $store = $this->store();
        [$product, $batch, $stock] = $this->productWithStock($store, 10);
        $this->contact();
        $this->actingAsCashier();

        $payload = $this->payload([$this->cartItem($product, $batch, 2)], [
            'sync_id' => 'offline-sale-001',
        ]);

        $first = $this->postJson(route('pos.checkout'), $payload);
        $first->assertStatus(201)->assertJson(['status' => 'success']);

        $second = $this->postJson(route('pos.checkout'), $payload);
        $second->assertStatus(200)->assertJson([
            'status' => 'success',
            'duplicate' => true,
            'sale_id' => $first->json('sale_id'),
        ]);

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, SaleItem::count());
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, Sale::where('sync_id', 'offline-sale-001')->count());

        // The stock was deducted once, not twice.
        $this->assertSame(8, (int) $stock->fresh()->quantity);
    }

    public function test_the_amount_received_is_not_counted_twice_with_payments(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store, 10);
        $this->contact();
        $this->actingAsCashier();

        $payload = $this->payload([$this->cartItem($product, $batch, 1)], [
            'net_total' => 10,
            'amount_received' => 14,
            'payment_method' => 'none',
            'payments' => [['payment_method' => 'Cash', 'amount' => 10]],
            'created_at' => '2026-12-28T13:06:00+05:30',
        ]);

        $response = $this->postJson(route('pos.checkout'), $payload);

        $response->assertStatus(201)->assertJson(['status' => 'success']);

        $sale = Sale::first();

        $this->assertNotNull($sale);
        $this->assertEquals(14, (float) $sale->amount_received);
        $this->assertEquals(10, (float) $sale->total_amount);
        $this->assertSame(1, $sale->transactions()->count());
        $this->assertTrue(
            $sale->created_at->equalTo(\Illuminate\Support\Carbon::parse('2026-12-28T13:06:00+05:30')),
            'The sale time of the counter was not kept: '.$sale->created_at
        );
    }

    public function test_payments_are_added_up_when_the_request_has_no_amount_received(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store, 10);
        $this->contact();
        $this->actingAsCashier();

        $payload = $this->payload([$this->cartItem($product, $batch, 1)], [
            'net_total' => 10,
            'payment_method' => 'none',
            'payments' => [
                ['payment_method' => 'Cash', 'amount' => 6],
                ['payment_method' => 'Card', 'amount' => 4],
            ],
        ]);

        unset($payload['amount_received']);

        $this->postJson(route('pos.checkout'), $payload)
            ->assertStatus(201)
            ->assertJson(['status' => 'success']);

        $sale = Sale::first();

        $this->assertEquals(10, (float) $sale->amount_received);
        $this->assertSame(2, $sale->transactions()->count());
    }

    public function test_a_cart_that_is_short_on_stock_is_still_booked(): void
    {
        $store = $this->store();
        [$product, $batch, $stock] = $this->productWithStock($store, 2);
        $this->contact();
        $this->actingAsCashier();

        // The shop sells what it has, even when the count is short: the
        // cashier is not turned away, and the stock says how much is missing.
        $response = $this->postJson(route('pos.checkout'), $this->payload([
            $this->cartItem($product, $batch, 5),
        ]));

        $response->assertStatus(201)->assertJson(['status' => 'success']);

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, SaleItem::count());
        $this->assertSame(-3, (int) $stock->fresh()->quantity);
    }

    public function test_a_cart_without_a_stock_row_gets_one_and_goes_negative(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store, 2);
        ProductStock::where('batch_id', $batch->id)->delete();
        $this->contact();
        $this->actingAsCashier();

        $this->postJson(route('pos.checkout'), $this->payload([
            $this->cartItem($product, $batch, 1),
        ]))->assertStatus(201)->assertJson(['status' => 'success']);

        $this->assertSame(1, Sale::count());

        $stock = ProductStock::where('batch_id', $batch->id)->where('store_id', $store->id)->first();

        $this->assertNotNull($stock, 'The stock row was not made.');
        $this->assertSame(-1, (int) $stock->quantity);
    }

    public function test_the_invoice_number_carries_the_register_and_its_own_serial(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store, 100);
        $this->contact();
        $this->actingAsCashier();

        $this->postJson(route('pos.checkout'), $this->payload([
            $this->cartItem($product, $batch, 1),
        ]))->assertStatus(201);

        $this->postJson(route('pos.checkout'), $this->payload([
            $this->cartItem($product, $batch, 1),
        ]))->assertStatus(201);

        $invoices = Sale::orderBy('id')->pluck('invoice_number')->all();

        $year = now()->year;
        $this->assertSame($year.'/01/0001', $invoices[0]);
        $this->assertSame($year.'/01/0002', $invoices[1]);

        $register = Register::where('store_id', $store->id)->first();
        $this->assertSame(2, (int) $register->current_serial);
    }

    public function test_a_second_counter_numbers_in_its_own_series(): void
    {
        $store = $this->store();
        [$product, $batch] = $this->productWithStock($store, 100);
        $this->contact();
        $this->actingAsCashier();

        $year = now()->year;

        // Counter 1 — the store's own register.
        $this->postJson(route('pos.checkout'), $this->payload([
            $this->cartItem($product, $batch, 1),
        ]))->assertStatus(201);

        // Counter 2 — its own register, same store.
        Register::create([
            'register_no' => 2,
            'store_id' => $store->id,
            'label' => 'Counter 2',
            'prefix' => 'TS',
            'current_serial' => 0,
        ]);

        config(['pos.register_no' => 2]);

        $this->postJson(route('pos.checkout'), $this->payload([
            $this->cartItem($product, $batch, 1),
        ]))->assertStatus(201);

        $invoices = Sale::orderBy('id')->pluck('invoice_number')->all();

        $this->assertSame($year.'/01/0001', $invoices[0]);
        $this->assertSame($year.'/02/0001', $invoices[1]);

        // The store's register did not move.
        $this->assertSame(1, (int) Register::where('register_no', 1)->first()->current_serial);
    }
}

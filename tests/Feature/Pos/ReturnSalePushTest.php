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
use App\Services\Pos\ClientSyncService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * A return is a sale with a line pointing the other way.
 *
 * On the counter it is booked like any other sale (its own register, its own
 * invoice number), and it puts the stock back. On the push it travels with
 * the sale it returns - the master has to know that sale before it can book
 * the return against it, reverse the charges of the original sale and put
 * the stock back on its own shelves.
 */
class ReturnSalePushTest extends TestCase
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

    public function test_a_return_on_a_counter_puts_the_stock_back_and_carries_its_register(): void
    {
        config(['pos.mode' => 'client', 'pos.register_no' => 7]);

        $store = $this->store();
        $register = Register::create([
            'register_no' => 7,
            'store_id' => $store->id,
            'label' => 'Counter 7',
            'current_serial' => 0,
            'status' => 'active',
            'sync_uuid' => 'till-7',
        ]);

        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store, 9);

        $original = Sale::create([
            'sync_id' => 'original-sale-1',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $original->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => 1,
            'unit_price' => 10,
            'unit_cost' => 5,
            'sale_date' => now()->toDateString(),
        ]);

        $cashier = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $this->actingAs($cashier)
            ->postJson(route('pos.checkout'), [
                'store_id' => $store->id,
                'contact_id' => $contact->id,
                'return_sale' => 1,
                'return_sale_id' => $original->id,
                'net_total' => -10,
                'amount_received' => -10,
                'discount' => 0,
                'payment_method' => 'Cash',
                'payments' => [],
                'cartItems' => [[
                    'id' => $product->id,
                    'batch_id' => $batch->id,
                    'name' => $product->name,
                    'quantity' => -1,
                    'price' => 10,
                    'cost' => 5,
                    'discount' => 0,
                    'flat_discount' => 0,
                    'is_stock_managed' => 1,
                ]],
            ])
            ->assertStatus(201);

        $return = Sale::where('sale_type', 'return')->firstOrFail();

        $this->assertSame($original->id, (int) $return->reference_id);
        $this->assertSame($register->id, (int) $return->register_id);
        $this->assertNotNull($return->sync_id, 'The counter marks the return for the push.');

        // The item is on the shelf again.
        $this->assertSame(10, (int) ProductStock::where('batch_id', $batch->id)
            ->where('store_id', $store->id)->first()->quantity);
    }

    public function test_a_counter_holds_a_return_back_until_the_sale_it_returns_is_on_the_master(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => 1,
        ]);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        // The sale the counter returned: it has not reached the master yet.
        $original = Sale::create([
            'sync_id' => 'original-sale-1',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $original->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => 1,
            'unit_price' => 10,
            'unit_cost' => 5,
            'sale_date' => now()->toDateString(),
        ]);

        Sale::create([
            'sale_type' => 'return',
            'reference_id' => $original->id,
            'sync_id' => 'return-sync-1',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => -10,
            'discount' => 0,
            'amount_received' => -10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => Sale::where('sync_id', 'return-sync-1')->first()->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => -1,
            'unit_price' => 10,
            'unit_cost' => 5,
            'sale_date' => now()->toDateString(),
        ]);

        Http::fake(function ($request) {
            // The customer of the sale is the counter's own, so it goes up first
            // and the master names it.
            if (str_contains($request->url(), '/api/sync/contacts')) {
                return Http::response([
                    'status' => 'success',
                    'synced' => [['sync_id' => Contact::first()->sync_id, 'contact_id' => 77]],
                    'errors' => [],
                ]);
            }

            // The master takes no sale in this round: the sale the return
            // points at stays on the counter.
            return Http::response(['status' => 'success', 'data' => [], 'synced' => [], 'errors' => []]);
        });

        $answer = app(ClientSyncService::class)->push();

        $waiting = collect($answer['sales']['errors'] ?? []);

        $this->assertTrue(
            $waiting->contains(fn ($error) => ($error['error'] ?? '') === 'The sale it returns is not on the master yet.'),
            'The return was pushed before the sale it returns.'
        );

        // The return itself never left the counter.
        Http::assertNotSent(function ($request) {
            return str_contains($request->url(), '/api/sync/sales')
                && collect($request->data()['sales'] ?? [])->pluck('sync_id')->contains('return-sync-1');
        });
    }

    public function test_the_master_books_a_pushed_return_against_its_own_copy_of_the_sale(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store, 9);

        $clientId = (string) \Illuminate\Support\Str::uuid();
        $register = Register::createForTill($store, 'Counter 3', $clientId);

        $invoice = now()->year.'/'.str_pad($register->register_no, 2, '0', STR_PAD_LEFT).'/0099';

        // The sale the counter returned: already on the master, under the sync
        // id the counter knows it by.
        $original = Sale::create([
            'sync_id' => 'original-sale-1',
            'invoice_number' => now()->year.'/'.str_pad($register->register_no, 2, '0', STR_PAD_LEFT).'/0001',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => now()->toDateString(),
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
        ]);

        SaleItem::create([
            'sale_id' => $original->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => 1,
            'unit_price' => 10,
            'unit_cost' => 5,
            'sale_date' => now()->toDateString(),
        ]);

        Transaction::create([
            'sales_id' => $original->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => now()->toDateString(),
            'amount' => 10,
            'payment_method' => 'Cash',
            'transaction_type' => 'sale',
        ]);

        $owner = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        // The cashier who rang the sale up on the counter. A counter mirrors the
        // master's users, so the id is the same on both machines.
        $cashier = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'user',
            'store_id' => $store->id,
        ]);

        $token = $owner->createToken('till-'.$clientId);
        $token->accessToken->forceFill(['client_id' => $clientId])->save();

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->withHeader('X-Client-Id', $clientId)
            ->postJson('/api/sync/sales', [
                'store_id' => $store->id,
                'sales' => [[
                    'sync_id' => 'return-sync-1',
                    'invoice_number' => $invoice,
                    'contact_id' => $contact->id,
                    'sale_date' => now()->toDateString(),
                    'sale_time' => '10:00:00',
                    'net_total' => -10,
                    'discount' => 0,
                    'amount_received' => -10,
                    'payment_status' => 'completed',
                    // The cashier of the counter, not the token of the counter: the
                    // master must keep the cashier's name in the books.
                    'created_by' => $cashier->id,
                    'sale_type' => 'return',
                    'return_sale' => true,
                    // The id of the counter's own copy - the master must not
                    // mistake it for one of its own.
                    'return_sale_id' => 999999,
                    'return_sync_id' => 'original-sale-1',
                    'cartItems' => [[
                        'id' => $product->id,
                        'batch_id' => $batch->id,
                        'quantity' => -1,
                        'price' => 10,
                        'cost' => 5,
                        'discount' => 0,
                        'flat_discount' => 0,
                        'is_stock_managed' => 1,
                    ]],
                    'charges' => [],
                    'payments' => [['payment_method' => 'Cash', 'amount' => -10]],
                ]],
            ])
            ->assertOk()
            ->assertJson(['synced_count' => 1]);

        $return = Sale::where('sync_id', 'return-sync-1')->firstOrFail();

        // The return points at the master's copy of the sale.
        $this->assertSame('return', $return->sale_type);
        $this->assertSame($original->id, (int) $return->reference_id);
        $this->assertSame($register->id, (int) $return->register_id);
        $this->assertSame($invoice, $return->invoice_number);

        // The cashier of the counter stays the cashier in the books - not the
        // account the counter's token belongs to.
        $this->assertSame($cashier->id, (int) $return->created_by);
        $this->assertNotSame($owner->id, (int) $return->created_by);

        // The item is on the master's shelf again.
        $this->assertSame(10, (int) ProductStock::where('batch_id', $batch->id)
            ->where('store_id', $store->id)->first()->quantity);

        // And the money went back to the customer.
        $this->assertSame(-10, (int) Transaction::where('sales_id', $return->id)->sum('amount'));
    }

    public function test_the_master_refuses_a_return_whose_sale_it_does_not_know(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = $this->contact();
        [$product, $batch] = $this->productWithStock($store);

        $clientId = (string) \Illuminate\Support\Str::uuid();
        $register = Register::createForTill($store, 'Counter 3', $clientId);

        $owner = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $token = $owner->createToken('till-'.$clientId);
        $token->accessToken->forceFill(['client_id' => $clientId])->save();

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->withHeader('X-Client-Id', $clientId)
            ->postJson('/api/sync/sales', [
                'store_id' => $store->id,
                'sales' => [[
                    'sync_id' => 'orphan-return-1',
                    'invoice_number' => now()->year.'/'.str_pad($register->register_no, 2, '0', STR_PAD_LEFT).'/0077',
                    'contact_id' => $contact->id,
                    'sale_date' => now()->toDateString(),
                    'sale_time' => '10:00:00',
                    'net_total' => -10,
                    'discount' => 0,
                    'amount_received' => -10,
                    'payment_status' => 'completed',
                    'sale_type' => 'return',
                    'return_sale' => true,
                    'return_sale_id' => 123,
                    'return_sync_id' => 'sale-the-master-never-saw',
                    'cartItems' => [[
                        'id' => $product->id,
                        'batch_id' => $batch->id,
                        'quantity' => -1,
                        'price' => 10,
                        'cost' => 5,
                        'discount' => 0,
                        'flat_discount' => 0,
                        'is_stock_managed' => 1,
                    ]],
                    'charges' => [],
                    'payments' => [['payment_method' => 'Cash', 'amount' => -10]],
                ]],
            ])
            ->assertOk();

        $this->assertSame(0, Sale::where('sync_id', 'orphan-return-1')->count(), 'An orphan return was booked.');
        $this->assertSame(10, (int) ProductStock::where('batch_id', $batch->id)->first()->quantity);
    }
}

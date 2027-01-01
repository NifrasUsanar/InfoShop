<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Product;
use App\Models\ProductStock;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class QuantityAdjustmentLogTest extends TestCase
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

    private function createLogFixture(): array
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $contact = Contact::create(['name' => 'Alice Traders', 'type' => 'customer']);
        $product = Product::create(['name' => 'Widget', 'unit' => 'PC']);
        $now = now()->format('Y-m-d H:i:s');
        DB::table('product_batches')->insert([
            'id' => 10,
            'product_id' => $product->id,
            'batch_number' => 'BATCH-10',
            'cost' => 80,
            'price' => 100,
            'created_by' => $admin->id,
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        $stock = ProductStock::create([
            'store_id' => $store->id,
            'batch_id' => 10,
            'product_id' => $product->id,
            'quantity' => 20,
        ]);

        DB::table('quantity_adjustments')->insert([
            [
                'batch_id' => 10,
                'stock_id' => $stock->id,
                'previous_quantity' => 5,
                'adjusted_quantity' => -2,
                'reason' => 'Damaged stock',
                'created_by' => $admin->id,
                'created_at' => '2026-12-10 10:00:00',
                'updated_at' => '2026-12-10 10:00:00',
            ],
            [
                'batch_id' => 10,
                'stock_id' => $stock->id,
                'previous_quantity' => 10,
                'adjusted_quantity' => 5,
                'reason' => 'Stock count correction',
                'created_by' => $admin->id,
                'created_at' => '2026-12-20 10:00:00',
                'updated_at' => '2026-12-20 10:00:00',
            ],
        ]);

        $saleId = DB::table('sales')->insertGetId([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'invoice_number' => '2026/12/0001',
            'sale_date' => '2026-12-15',
            'total_amount' => 300,
            'amount_received' => 300,
            'profit_amount' => 50,
            'status' => 'completed',
            'payment_status' => 'paid',
            'created_by' => $admin->id,
            'created_at' => '2026-12-15 12:00:00',
            'updated_at' => '2026-12-15 12:00:00',
        ]);

        DB::table('sale_items')->insert([
            'sale_id' => $saleId,
            'product_id' => $product->id,
            'batch_id' => 10,
            'item_type' => 'product',
            'description' => 'Widget',
            'sale_date' => '2026-12-15',
            'quantity' => 3,
            'unit_price' => 100,
            'unit_cost' => 80,
            'discount' => 0,
            'created_by' => $admin->id,
            'created_at' => '2026-12-15 12:00:00',
            'updated_at' => '2026-12-15 12:00:00',
        ]);

        return [$admin, $stock];
    }

    private function logProps($response): array
    {
        $response->assertOk();

        return $response->viewData('page')['props']['adjustments'];
    }

    public function test_quantity_log_is_paginated_and_sorted_newest_first(): void
    {
        [$admin, $stock] = $this->createLogFixture();

        $props = $this->logProps(
            $this->actingAs($admin)->get("/quantity/{$stock->id}/log")
        );

        $this->assertSame(3, $props['total']);
        $this->assertSame('Stock count correction', $props['data'][0]['reason']);
        $this->assertSame('Sale #2026/12/0001', $props['data'][1]['reason']);
        $this->assertSame('Damaged stock', $props['data'][2]['reason']);
        $this->assertSame('sale', $props['data'][1]['type']);
        $this->assertSame(-3, (int) $props['data'][1]['adjusted_quantity']);
        $this->assertSame(13.0, $props['data'][1]['previous_stock']);
        $this->assertSame(10.0, $props['data'][1]['resulting_stock']);
        $this->assertSame(10.0, $props['data'][0]['previous_stock']);
        $this->assertSame(15.0, $props['data'][0]['resulting_stock']);
    }

    public function test_quantity_log_filters_by_type_search_and_date(): void
    {
        [$admin, $stock] = $this->createLogFixture();

        $adjustments = $this->logProps(
            $this->actingAs($admin)->get("/quantity/{$stock->id}/log?type=adjustment")
        );
        $this->assertSame(2, $adjustments['total']);
        $this->assertSame(
            ['adjustment', 'adjustment'],
            array_column($adjustments['data'], 'type')
        );

        $sales = $this->logProps(
            $this->actingAs($admin)->get("/quantity/{$stock->id}/log?search_query=2026/12/0001")
        );
        $this->assertSame(1, $sales['total']);
        $this->assertSame('sale', $sales['data'][0]['type']);

        $reasons = $this->logProps(
            $this->actingAs($admin)->get("/quantity/{$stock->id}/log?search_query=damaged")
        );
        $this->assertSame(1, $reasons['total']);
        $this->assertSame('Damaged stock', $reasons['data'][0]['reason']);

        $dated = $this->logProps(
            $this->actingAs($admin)->get(
                "/quantity/{$stock->id}/log?start_date=2026-12-15&end_date=2026-12-31"
            )
        );
        $this->assertSame(2, $dated['total']);
        $this->assertSame(
            ['Stock count correction', 'Sale #2026/12/0001'],
            array_column($dated['data'], 'reason')
        );
    }

    public function test_quantity_log_paginates_with_per_page_and_page_params(): void
    {
        [$admin, $stock] = $this->createLogFixture();

        $pageTwo = $this->logProps(
            $this->actingAs($admin)->get("/quantity/{$stock->id}/log?per_page=1&page=2")
        );

        $this->assertSame(3, $pageTwo['total']);
        $this->assertSame(2, $pageTwo['current_page']);
        $this->assertCount(1, $pageTwo['data']);
        $this->assertSame('Sale #2026/12/0001', $pageTwo['data'][0]['reason']);
        $this->assertNotNull($pageTwo['prev_page_url']);
        $this->assertNotNull($pageTwo['next_page_url']);
    }
}

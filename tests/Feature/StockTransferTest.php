<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\StockTransfer;
use App\Models\Store;
use App\Models\UnitType;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class StockTransferTest extends TestCase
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

    private function makeAdmin($withPermission = true): array
    {
        $store = Store::create([
            'name' => 'Store A',
            'address' => 'A',
            'contact_number' => '0000',
            'sale_prefix' => 'SA',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        if ($withPermission) {
            Permission::firstOrCreate(['name' => 'transfers', 'guard_name' => 'web']);
            $admin->givePermissionTo('transfers');
        }

        return [$admin, $store];
    }

    private function makeStock(Store $store, string $unitCode = 'KG', float $quantity = 10): array
    {
        $unit = UnitType::where('code', $unitCode)->firstOrFail();
        $product = Product::create([
            'name' => 'Product '.$unitCode,
            'unit' => $unit->code,
            'unit_type_id' => $unit->id,
            'quantity' => $quantity,
            'alert_quantity' => 1,
            'is_stock_managed' => true,
            'is_active' => true,
        ]);

        $batch = ProductBatch::create([
            'product_id' => $product->id,
            'batch_number' => 'B-1',
            'cost' => 50,
            'price' => 75,
            'is_active' => true,
        ]);

        $stock = ProductStock::create([
            'store_id' => $store->id,
            'product_id' => $product->id,
            'batch_id' => $batch->id,
            'quantity' => $quantity,
        ]);

        return [$product, $batch, $stock];
    }

    private function payload(Store $from, Store $to, $product, $batch, float $quantity): array
    {
        return [
            'from_store_id' => $from->id,
            'to_store_id' => $to->id,
            'transfer_date' => '2027-01-02',
            'note' => 'Test transfer',
            'items' => [[
                'product_id' => $product->id,
                'batch_id' => $batch->id,
                'quantity' => $quantity,
            ]],
        ];
    }

    public function test_transfer_moves_stock_through_draft_dispatch_and_receive(): void
    {
        [$admin, $storeA] = $this->makeAdmin();
        $storeB = Store::create([
            'name' => 'Store B', 'address' => 'B', 'contact_number' => '1111',
            'sale_prefix' => 'SB', 'current_sale_number' => 0,
        ]);
        [$product, $batch, $sourceStock] = $this->makeStock($storeA, 'KG', 10);

        $this->actingAs($admin)
            ->post('/transfers', $this->payload($storeA, $storeB, $product, $batch, 2.5))
            ->assertRedirect();

        $transfer = StockTransfer::firstOrFail();
        $this->assertSame('draft', $transfer->status);
        $this->assertSame('TRF-000001', $transfer->reference_no);
        $this->assertSame(10.0, (float) $sourceStock->fresh()->quantity);

        $this->actingAs($admin)
            ->post("/transfers/{$transfer->id}/dispatch")
            ->assertRedirect();

        $transfer->refresh();
        $this->assertSame('in_transit', $transfer->status);
        $this->assertSame(7.5, (float) $sourceStock->fresh()->quantity);
        $this->assertDatabaseHas('quantity_adjustments', [
            'stock_id' => $sourceStock->id,
            'adjusted_quantity' => -2.5,
        ]);

        $this->actingAs($admin)
            ->post("/transfers/{$transfer->id}/receive")
            ->assertRedirect();

        $transfer->refresh();
        $this->assertSame('received', $transfer->status);
        $destination = ProductStock::where('store_id', $storeB->id)
            ->where('batch_id', $batch->id)
            ->firstOrFail();
        $this->assertSame(2.5, (float) $destination->quantity);
        $this->assertDatabaseHas('quantity_adjustments', [
            'stock_id' => $destination->id,
            'adjusted_quantity' => 2.5,
        ]);

        $this->actingAs($admin)
            ->post("/transfers/{$transfer->id}/receive")
            ->assertSessionHasErrors('status');
        $this->assertSame(2.5, (float) $destination->fresh()->quantity);
    }

    public function test_transfer_rejects_insufficient_source_stock(): void
    {
        [$admin, $storeA] = $this->makeAdmin();
        $storeB = Store::create([
            'name' => 'Store B', 'address' => 'B', 'contact_number' => '1111',
            'sale_prefix' => 'SB', 'current_sale_number' => 0,
        ]);
        [$product, $batch] = $this->makeStock($storeA, 'KG', 5);

        $this->actingAs($admin)
            ->post('/transfers', $this->payload($storeA, $storeB, $product, $batch, 6))
            ->assertSessionHasErrors('items');

        $this->assertSame(0, StockTransfer::count());
    }

    public function test_non_decimal_unit_rejects_fractional_quantity(): void
    {
        [$admin, $storeA] = $this->makeAdmin();
        $storeB = Store::create([
            'name' => 'Store B', 'address' => 'B', 'contact_number' => '1111',
            'sale_prefix' => 'SB', 'current_sale_number' => 0,
        ]);
        [$product, $batch] = $this->makeStock($storeA, 'PC', 5);

        $this->actingAs($admin)
            ->post('/transfers', $this->payload($storeA, $storeB, $product, $batch, 1.5))
            ->assertSessionHasErrors('items.0.quantity');

        $this->assertSame(0, StockTransfer::count());
    }

    public function test_cancelling_an_in_transit_transfer_restores_source_stock(): void
    {
        [$admin, $storeA] = $this->makeAdmin();
        $storeB = Store::create([
            'name' => 'Store B', 'address' => 'B', 'contact_number' => '1111',
            'sale_prefix' => 'SB', 'current_sale_number' => 0,
        ]);
        [$product, $batch, $sourceStock] = $this->makeStock($storeA, 'KG', 10);

        $this->actingAs($admin)
            ->post('/transfers', $this->payload($storeA, $storeB, $product, $batch, 3));

        $transfer = StockTransfer::firstOrFail();
        $this->actingAs($admin)->post("/transfers/{$transfer->id}/dispatch");
        $this->assertSame(7.0, (float) $sourceStock->fresh()->quantity);

        $this->actingAs($admin)->post("/transfers/{$transfer->id}/cancel");
        $this->assertSame('cancelled', $transfer->fresh()->status);
        $this->assertSame(10.0, (float) $sourceStock->fresh()->quantity);
    }

    public function test_transfer_pages_and_stock_search_render_for_permitted_user(): void
    {
        [$admin, $storeA] = $this->makeAdmin();
        $storeB = Store::create([
            'name' => 'Store B', 'address' => 'B', 'contact_number' => '1111',
            'sale_prefix' => 'SB', 'current_sale_number' => 0,
        ]);
        [$product, $batch] = $this->makeStock($storeA, 'KG', 4.5);

        $this->actingAs($admin);
        $this->get('/transfers')->assertOk();
        $this->get('/transfers/create')->assertOk();

        $search = $this->getJson("/transfers/stock-search?store_id={$storeA->id}&search_query=".urlencode($product->name));
        $search->assertOk();
        $this->assertEquals(4.5, (float) $search->json('products.0.available_quantity'));
        $this->assertTrue((bool) $search->json('products.0.allow_decimal'));

        $this->post('/transfers', $this->payload($storeA, $storeB, $product, $batch, 1.5));
        $transfer = StockTransfer::firstOrFail();
        $this->get("/transfers/{$transfer->id}")->assertOk();
        $this->get("/transfers/{$transfer->id}/edit")->assertOk();
    }

    public function test_transfer_requires_user_to_be_different_store_and_have_permission(): void
    {
        [$admin, $storeA] = $this->makeAdmin();
        [$product, $batch] = $this->makeStock($storeA, 'KG', 10);

        $this->actingAs($admin)
            ->post('/transfers', $this->payload($storeA, $storeA, $product, $batch, 1))
            ->assertSessionHasErrors('to_store_id');

        [$cashier] = $this->makeAdmin(false);
        $this->actingAs($cashier)
            ->get('/transfers')
            ->assertStatus(403);
    }
}

<?php

namespace Tests\Feature;

use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\Store;
use App\Models\UnitType;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Tests\TestCase;

class UnitTypeTest extends TestCase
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

    private function admin(): array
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

        return [$admin, $store];
    }

    public function test_default_unit_types_are_seeded(): void
    {
        $this->assertSame(10, UnitType::count());
        $this->assertTrue(UnitType::where('code', 'KG')->first()->allow_decimal);
        $this->assertFalse(UnitType::where('code', 'PC')->first()->allow_decimal);
        $this->assertSame('Piece', UnitType::where('code', 'PC')->first()->name);
    }

    public function test_product_and_inventory_forms_store_unit_type_and_legacy_code(): void
    {
        [$admin, $store] = $this->admin();
        $kg = UnitType::where('code', 'KG')->firstOrFail();

        $this->actingAs($admin)
            ->post('/products', [
                'name' => 'Sugar',
                'unit_type_id' => $kg->id,
                'quantity' => 5,
                'alert_quantity' => 1,
                'cost' => 100,
                'price' => 120,
                'is_stock_managed' => 1,
                'product_type' => 'simple',
                'batch_number' => 'B-1',
            ])
            ->assertRedirect();

        $product = Product::where('name', 'Sugar')->firstOrFail();
        $this->assertSame($kg->id, $product->unit_type_id);
        $this->assertSame('KG', $product->unit);

        $this->actingAs($admin)
            ->postJson('/inventory-items', [
                'name' => 'Wrapping roll',
                'unit_type_id' => $kg->id,
                'store_id' => $store->id,
                'quantity' => 2,
                'alert_quantity' => 1,
                'cost' => 50,
            ])
            ->assertOk();

        $item = InventoryItem::where('name', 'Wrapping roll')->firstOrFail();
        $this->assertSame($kg->id, $item->unit_type_id);
        $this->assertSame('KG', $item->unit_type);
    }

    public function test_a_unit_type_in_use_cannot_be_deleted(): void
    {
        [$admin] = $this->admin();
        $kg = UnitType::where('code', 'KG')->firstOrFail();
        Permission::firstOrCreate(['name' => 'settings', 'guard_name' => 'web']);
        $admin->givePermissionTo('settings');

        Product::create([
            'name' => 'Sugar',
            'unit' => 'KG',
            'unit_type_id' => $kg->id,
            'quantity' => 1,
            'alert_quantity' => 1,
            'is_stock_managed' => true,
            'is_active' => true,
        ]);

        $this->actingAs($admin)
            ->deleteJson("/settings/unit-types/{$kg->id}")
            ->assertStatus(422);

        $this->assertNotNull($kg->fresh());
    }
}

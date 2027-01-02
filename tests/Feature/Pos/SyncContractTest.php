<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\Sale;
use App\Models\SaleAdjustment;
use App\Models\Store;
use App\Models\User;
use App\Services\Pos\ClientSyncService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use ReflectionClass;
use Tests\TestCase;

class SyncContractTest extends TestCase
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

    public function test_pull_order_and_column_map_stay_in_step_with_the_schema(): void
    {
        $reflection = new ReflectionClass(ClientSyncService::class);
        $pullOrder = $reflection->getReflectionConstant('PULL_ORDER')->getValue();
        $columns = $reflection->getReflectionConstant('COLUMNS')->getValue();

        foreach ($pullOrder as $table) {
            $this->assertArrayHasKey($table, $columns, "Pull table [{$table}] has no column mapping.");
        }

        foreach (array_keys($columns) as $table) {
            $this->assertContains($table, $pullOrder, "Column mapping [{$table}] is not in the pull order.");
        }

        foreach ($pullOrder as $table) {
            $mapping = $columns[$table];
            $localTable = $mapping['table'] ?? $table;

            $this->assertTrue(Schema::hasTable($localTable), "Local table [{$localTable}] does not exist.");

            foreach (array_keys($mapping['columns']) as $localColumn) {
                $this->assertTrue(
                    Schema::hasColumn($localTable, $localColumn),
                    "Mapped local column [{$localTable}.{$localColumn}] does not exist."
                );
            }
        }
    }

    public function test_held_cart_sync_maps_charges_and_discount(): void
    {
        $reflection = new ReflectionClass(ClientSyncService::class);
        $columns = $reflection->getReflectionConstant('COLUMNS')->getValue();
        $heldCartColumns = $columns['held_carts']['columns'];

        $this->assertArrayHasKey('charges', $heldCartColumns);
        $this->assertArrayHasKey('discount', $heldCartColumns);
    }

    public function test_master_sales_endpoint_returns_adjustments(): void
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

        SaleAdjustment::create([
            'sale_id' => $sale->id,
            'kind' => 'tax',
            'name' => 'VAT',
            'description' => 'VAT',
            'rate_type' => 'percentage',
            'rate_value' => 10,
            'base_amount' => 100,
            'amount' => 10,
            'sort_order' => 0,
        ]);

        $owner = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
        $token = $owner->createToken('staff-token')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/sync?table=sales')
            ->assertOk();

        $adjustments = $response->json('data.0.adjustments');

        $this->assertCount(1, $adjustments);
        $this->assertSame('VAT', $adjustments[0]['name']);
        $this->assertSame('tax', $adjustments[0]['kind']);
        $this->assertSame('percentage', $adjustments[0]['rate_type']);
        $this->assertEquals(10, $adjustments[0]['rate_value']);
        $this->assertEquals(10, $adjustments[0]['amount']);
        $this->assertArrayHasKey('base_amount', $adjustments[0]);
    }
}

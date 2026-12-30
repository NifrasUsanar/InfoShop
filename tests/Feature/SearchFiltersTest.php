<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SearchFiltersTest extends TestCase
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

    private function admin(Store $store): User
    {
        return User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
    }

    public function test_quotations_can_be_searched_by_number_or_customer(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = $this->admin($store);
        $alice = Contact::create(['name' => 'Alice Traders', 'type' => 'customer']);
        $bob = Contact::create(['name' => 'Bob Supplies', 'type' => 'customer']);
        $now = now()->format('Y-m-d H:i:s');

        foreach ([
            ['QTN0001', $alice->id],
            ['QTN0002', $bob->id],
        ] as [$number, $contactId]) {
            DB::table('quotations')->insert([
                'store_id' => $store->id,
                'contact_id' => $contactId,
                'quotation_number' => $number,
                'quotation_date' => '2026-12-30',
                'subtotal' => 100,
                'discount' => 0,
                'total' => 100,
                'profit' => 0,
                'created_by' => $admin->id,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $numbers = fn ($response) => collect(
            $response->viewData('page')['props']['quotations']['data']
        )->pluck('quotation_number')->sort()->values()->all();

        $this->assertSame(
            ['QTN0001'],
            $numbers($this->actingAs($admin)->get('/quotations?search_query=QTN0001'))
        );

        $this->assertSame(
            ['QTN0001'],
            $numbers($this->actingAs($admin)->get('/quotations?search_query=Alice'))
        );

        $this->assertSame(
            ['QTN0001', 'QTN0002'],
            $numbers($this->actingAs($admin)->get('/quotations?search_query='))
        );

        $response = $this->actingAs($admin)->get('/quotations?per_page=1');
        $this->assertCount(1, $response->viewData('page')['props']['quotations']['data']);
    }

    public function test_collections_are_paginated_for_the_custom_footer(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = $this->admin($store);
        $now = now()->format('Y-m-d H:i:s');

        foreach (['Shirts', 'Shoes'] as $index => $name) {
            DB::table('collections')->insert([
                'collection_type' => 'category',
                'name' => $name,
                'slug' => strtolower($name),
                'description' => null,
                'parent_id' => null,
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        $response = $this->actingAs($admin)->get('/collections?per_page=1');
        $collections = $response->viewData('page')['props']['collections'];

        $this->assertSame(1, $collections['per_page']);
        $this->assertSame(2, $collections['total']);
        $this->assertCount(1, $collections['data']);
        $this->assertSame('Shirts', $collections['data'][0]['name']);
    }

    public function test_inventory_logs_can_be_searched_by_item_or_reason(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = $this->admin($store);
        $now = now()->format('Y-m-d H:i:s');

        $widgetId = DB::table('inventory_items')->insertGetId([
            'name' => 'Blue Widget',
            'unit_type' => 'pcs',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $gadgetId = DB::table('inventory_items')->insertGetId([
            'name' => 'Red Gadget',
            'unit_type' => 'pcs',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $restockId = DB::table('inventory_transactions')->insertGetId([
            'store_id' => $store->id,
            'transaction_type' => 'purchase',
            'reason' => 'Restock from supplier',
            'transaction_date' => '2026-12-30',
            'total' => 100,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $adjustId = DB::table('inventory_transactions')->insertGetId([
            'store_id' => $store->id,
            'transaction_type' => 'adjustment',
            'reason' => 'Damaged stock',
            'transaction_date' => '2026-12-30',
            'total' => 0,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        DB::table('inventory_transaction_items')->insert([
            [
                'inventory_transaction_id' => $restockId,
                'inventory_item_id' => $widgetId,
                'quantity' => 10,
                'cost' => 10,
                'transaction_date' => '2026-12-30',
                'created_at' => $now,
                'updated_at' => $now,
            ],
            [
                'inventory_transaction_id' => $adjustId,
                'inventory_item_id' => $gadgetId,
                'quantity' => -1,
                'cost' => 10,
                'transaction_date' => '2026-12-30',
                'created_at' => $now,
                'updated_at' => $now,
            ],
        ]);

        $names = fn ($response) => collect(
            $response->viewData('page')['props']['inventory_log']['data']
        )->pluck('name')->sort()->values()->all();

        $this->assertSame(
            ['Blue Widget'],
            $names($this->actingAs($admin)->get('/inventory-logs?search_query=Widget'))
        );

        $this->assertSame(
            ['Red Gadget'],
            $names($this->actingAs($admin)->get('/inventory-logs?search_query=Damaged'))
        );

        $this->assertSame(
            ['Blue Widget', 'Red Gadget'],
            $names($this->actingAs($admin)->get('/inventory-logs?search_query='))
        );
    }
}

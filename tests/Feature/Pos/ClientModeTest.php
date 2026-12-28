<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\Product;
use App\Models\ProductBatch;
use App\Models\ProductStock;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Phase 1 - what a client may and may not do.
 *
 * A client mirrors the master: it shows the master's products, charges,
 * settings, users, purchases, expenses and collections, but it may not
 * change them. Two things a client does create: sales, and the contacts
 * that go with them - a walk-in customer of a sale.
 */
class ClientModeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Run against an isolated in-memory database - the development database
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

    private function asClient(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
        ]);
    }

    private function asMaster(): void
    {
        config(['pos.mode' => 'master']);
    }

    private function cashier(): User
    {
        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $this->actingAs($user);

        return $user;
    }

    private function productPayload(): array
    {
        return [
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
            'quantity' => 10,
            'cost' => 5,
            'price' => 10,
            'is_stock_managed' => 1,
            'discount' => 0,
            'discount_percentage' => 0,
            'batch_number' => 'B-'.uniqid(),
        ];
    }

    public function test_a_client_may_not_create_a_product(): void
    {
        $this->asClient();
        $this->cashier();

        $this->postJson('/products', $this->productPayload())->assertStatus(403);

        $this->assertSame(0, Product::count());
        $this->assertSame(0, ProductBatch::count());
    }

    public function test_a_client_may_create_a_contact(): void
    {
        // A counter creates its own contacts - a walk-in customer of a sale -
        // and they go up to the master with the sale.
        $this->asClient();
        $this->cashier();

        $this->postJson('/contact', ['name' => 'Walk-in', 'type' => 'customer'])
            ->assertStatus(201)
            ->assertJson(['status' => 'success']);

        $this->assertSame(1, Contact::count());
    }

    public function test_a_client_may_not_change_the_settings(): void
    {
        $this->asClient();
        $this->cashier();

        $this->postJson('/settings-update', ['shop_name' => 'Mine'])->assertStatus(403);
    }

    public function test_a_client_may_not_create_a_user(): void
    {
        $this->asClient();
        $this->cashier();

        $this->postJson('/user', [
            'name' => 'Someone',
            'user_name' => 'someone'.uniqid(),
            'email' => 'someone@example.test',
        ])->assertStatus(403);

        $this->assertSame(1, User::count());
    }

    public function test_a_master_may_create_a_product(): void
    {
        $this->asMaster();
        $this->cashier();

        // The controller puts the new stock in the first store.
        Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        // The controller redirects back to the list with a success message.
        $this->postJson('/products', $this->productPayload())->assertStatus(302);

        $this->assertSame(1, Product::count());
    }

    public function test_a_client_may_still_sell(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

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
            'quantity' => 10,
        ]);

        $this->postJson(route('pos.checkout'), [
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'net_total' => 10,
            'amount_received' => 10,
            'discount' => 0,
            'payment_method' => 'Cash',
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
        ])->assertStatus(201);

        $this->assertSame(1, Sale::count());
    }

    public function test_a_client_sells_in_the_store_the_master_assigned(): void
    {
        $this->asClient();
        $this->cashier();

        $store = Store::create([
            'name' => 'Assigned Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'AS',
            'current_sale_number' => 0,
        ]);

        // The master assigned this counter to that store.
        config(['pos.store_id' => $store->id]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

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
            'quantity' => 10,
        ]);

        // The request asks for another store - the assignment wins.
        $this->postJson(route('pos.checkout'), [
            'store_id' => 999,
            'contact_id' => $contact->id,
            'net_total' => 10,
            'amount_received' => 10,
            'discount' => 0,
            'payment_method' => 'Cash',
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
        ])->assertStatus(201);

        $this->assertSame($store->id, Sale::first()->store_id);
    }

    public function test_a_client_may_read_the_products(): void
    {
        $this->asClient();
        $this->cashier();

        $this->get('/products')->assertStatus(200);
    }

    public function test_the_pages_know_the_mode(): void
    {
        $this->asClient();
        $this->cashier();

        $page = $this->get('/products')->viewData('page');

        $this->assertSame('client', $page['props']['posMode']);
        $this->assertTrue($page['props']['posConfigured']);
        $this->assertContains('settings', $page['props']['posMasterOnlySections']);

        // A counter looks its products up - the price on the shelf is the price
        // of the master - so the product page is not a section only a master
        // has: the counter shows it, read-only.
        $this->assertNotContains('products', $page['props']['posMasterOnlySections']);
    }

    public function test_a_client_without_a_master_is_reported_as_unconfigured(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => null,
            'pos.client_token' => null,
        ]);

        $this->cashier();

        $page = $this->get('/products')->viewData('page');

        $this->assertSame('client', $page['props']['posMode']);
        $this->assertFalse($page['props']['posConfigured']);
    }

    public function test_a_master_is_always_configured(): void
    {
        $this->asMaster();

        $this->cashier();

        $page = $this->get('/products')->viewData('page');

        $this->assertSame('master', $page['props']['posMode']);
        $this->assertTrue($page['props']['posConfigured']);
    }
}

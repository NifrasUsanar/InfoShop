<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\Sale;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The badge a counter puts on a sale in its list.
 *
 * The badge tells the cashier whether the master has the sale yet. A sale
 * only waits when the counter made it: a sale without a sync id is the
 * master's own - the counter holds a copy of it - and the master has it by
 * definition. The list therefore has to carry the sync id of every sale,
 * or the badge cannot tell the two apart.
 */
class SalesSyncBadgeTest extends TestCase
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
            'pos.register_no' => 3,
            'pos.store_id' => 1,
        ]);
    }

    private function cashier(): User
    {
        $role = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'user',
            'store_id' => 1,
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function sale(?string $syncId): Sale
    {
        $store = Store::first() ?: Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $contact = Contact::first() ?: Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
            'store_id' => $store->id,
        ]);

        return Sale::create([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'invoice_number' => '2026/03/'.($syncId ? '0001' : '0002'),
            'sale_date' => '2026-12-27',
            'sale_time' => '10:00:00',
            'total_amount' => 100,
            'discount' => 0,
            'amount_received' => 100,
            'profit_amount' => 20,
            'payment_status' => 'completed',
            'status' => 'completed',
            'sync_id' => $syncId,
        ]);
    }

    public function test_the_list_of_a_counter_carries_the_sync_id_of_every_sale(): void
    {
        $this->asClient();

        $this->sale('local-1');
        $this->sale(null);

        $this->actingAs($this->cashier())
            ->get('/sales')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Sale/Sale')
                ->has('sales.data', 2)
                // The newest sale is the one without a sync id: the copy of
                // a sale the master made.
                ->where('sales.data.0.sync_id', null)
                ->where('sales.data.1.sync_id', 'local-1')
            );
    }

    public function test_a_sale_the_counter_only_holds_a_copy_of_is_not_waiting(): void
    {
        $this->asClient();

        // The master made this sale: the counter holds a copy of it. There is
        // nothing on its way up, so the sync page does not wait for it.
        $this->sale(null);

        $this->actingAs($this->cashier())
            ->get('/sync')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('status.pending_sales', 0)
                ->has('pending', 0)
            );
    }

    public function test_a_sale_the_counter_made_is_waiting_until_the_master_has_it(): void
    {
        $this->asClient();

        $this->sale('local-1');

        $this->actingAs($this->cashier())
            ->get('/sync')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('status.pending_sales', 1)
                ->has('pending', 1)
            );
    }
}

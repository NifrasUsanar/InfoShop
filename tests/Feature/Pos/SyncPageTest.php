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
 * Phase 4 - the counter's own page on the replication.
 *
 * What is still waiting to go up, what the master refused and why, and what
 * the rounds did. The page is for counters only - a master has nothing to sync
 * with.
 */
class SyncPageTest extends TestCase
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

    private function sale(array $attributes = []): Sale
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

        $attributes = array_merge([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'invoice_number' => '2026/03/0001',
            'sale_date' => '2026-12-27',
            'sale_time' => '10:00:00',
            'total_amount' => 100,
            'discount' => 0,
            'amount_received' => 100,
            'profit_amount' => 20,
            'payment_status' => 'completed',
            'status' => 'completed',
            'sync_state' => 'pending',
        ], $attributes);

        // Every sale of a counter has its own id - the master uses it to know
        // that a sale has not come up yet.
        $attributes['sync_id'] = $attributes['sync_id'] ?? 'local-'.($attributes['invoice_number']);

        return Sale::create($attributes);
    }

    public function test_the_counter_sees_its_own_sync_page(): void
    {
        $this->asClient();

        $this->actingAs($this->cashier())
            ->get('/sync')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Sync/Index')
                ->where('status.mode', 'client')
                ->where('status.master_url', 'http://master.test')
                ->where('status.configured', true)
                ->where('status.pending_sales', 0)
            );
    }

    public function test_a_master_has_no_sync_page(): void
    {
        config(['pos.mode' => 'master']);

        $this->actingAs($this->cashier())
            ->get('/sync')
            ->assertStatus(302);
    }

    public function test_the_counter_sees_what_is_waiting_and_what_was_refused(): void
    {
        $this->asClient();

        $this->sale(['invoice_number' => '2026/03/0001', 'sync_state' => 'pending']);
        $this->sale([
            'invoice_number' => '2026/03/0002',
            'sync_state' => 'failed',
            'sync_error' => 'The master did not know the product.',
            'sync_attempts' => 3,
        ]);

        $this->actingAs($this->cashier())
            ->get('/sync')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Sync/Index')
                ->where('status.pending_sales', 1)
                ->where('status.failed_sales', 1)
                ->has('pending', 1)
                ->where('pending.0.invoice_number', '2026/03/0001')
                ->has('failed', 1)
                ->where('failed.0.invoice_number', '2026/03/0002')
                ->where('failed.0.error', 'The master did not know the product.')
                ->where('failed.0.attempts', 3)
            );
    }

    public function test_the_refused_sales_can_be_given_another_try(): void
    {
        $this->asClient();

        $sale = $this->sale([
            'invoice_number' => '2026/03/0002',
            'sync_state' => 'failed',
            'sync_error' => 'The master did not know the product.',
        ]);

        $this->actingAs($this->cashier())
            ->postJson('/sync/retry')
            ->assertStatus(200)
            ->assertJson(['status' => 'success', 'count' => 1]);

        $sale->refresh();

        $this->assertSame('pending', $sale->sync_state);
        $this->assertNull($sale->sync_error);
    }

    public function test_a_master_may_not_retry_anything(): void
    {
        config(['pos.mode' => 'master']);

        $this->actingAs($this->cashier())
            ->postJson('/sync/retry')
            ->assertStatus(400);
    }
}

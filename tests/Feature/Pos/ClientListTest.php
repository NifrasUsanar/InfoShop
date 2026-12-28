<?php

namespace Tests\Feature\Pos;

use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The counters of a shop, listed for the setup of a counter.
 *
 * The launcher asks the master which counters there are before it registers, so
 * the shop owner can put a counter on an existing counter - which keeps its
 * invoice numbers - instead of always allocating a new one.
 */
class ClientListTest extends TestCase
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

    private function store(string $name = 'Main Store'): Store
    {
        $store = Store::create([
            'name' => $name,
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        // Every store owns a counter of its own. It is not a counter: it has no
        // client id.
        Register::createForStore($store);

        return $store;
    }

    private function admin(?Store $store = null): User
    {
        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store?->id,
        ]);

        $user->assignRole($role);

        return $user;
    }

    private function cashier(?Store $store = null): User
    {
        $role = Role::firstOrCreate(['name' => 'user', 'guard_name' => 'web']);

        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'user',
            'store_id' => $store?->id,
        ]);

        $user->assignRole($role);

        return $user;
    }

    public function test_an_administrator_sees_the_counters_of_the_shop(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $registered = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $registered->assertStatus(200);

        $response = $this->postJson('/api/clients/tills', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200)->assertJson([
            'success' => true,
            'store_id' => $store->id,
            'store_name' => 'Main Store',
        ]);

        $counters = $response->json('tills');

        $this->assertCount(1, $counters);
        $this->assertSame('Counter 1', $counters[0]['label']);
        $this->assertSame($registered->json('client_id'), $counters[0]['client_id']);
        $this->assertSame($registered->json('register_no'), $counters[0]['register_no']);
        $this->assertTrue($counters[0]['has_token']);
        $this->assertSame('active', $counters[0]['status']);
    }

    public function test_the_counter_of_the_shop_itself_is_not_a_counter(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $response = $this->postJson('/api/clients/tills', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200);

        $this->assertCount(0, $response->json('tills'));
    }

    public function test_the_counters_of_another_store_are_not_shown(): void
    {
        $store = $this->store('Main Store');
        $other = $this->store('Second Store');

        $admin = $this->admin($store);

        $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $counter = Register::where('label', 'Counter 1')->first();
        $counter->update(['store_id' => $other->id]);

        $response = $this->postJson('/api/clients/tills', [
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200);

        $this->assertCount(0, $response->json('tills'));
    }

    public function test_a_cashier_may_not_see_the_counters(): void
    {
        $store = $this->store();
        $cashier = $this->cashier($store);

        $response = $this->postJson('/api/clients/tills', [
            'email' => $cashier->email,
            'password' => 'password',
        ]);

        $response->assertStatus(403);
    }

    public function test_the_wrong_password_is_refused(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $response = $this->postJson('/api/clients/tills', [
            'email' => $admin->email,
            'password' => 'not the password',
        ]);

        $response->assertStatus(401);
    }

    public function test_a_counter_that_picks_an_existing_counter_keeps_its_register(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $registered = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $clientId = $registered->json('client_id');
        $registerNo = $registered->json('register_no');

        // The counter is provisioned a second time - a new counter on the same
        // counter of the shop. It keeps the register it had.
        $again = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
            'client_id' => $clientId,
        ]);

        $again->assertStatus(200);

        $this->assertSame($clientId, $again->json('client_id'));
        $this->assertSame($registerNo, $again->json('register_no'));

        // The shop has still one counter, not two.
        $this->assertSame(1, Register::whereNotNull('sync_uuid')->count());
    }
}

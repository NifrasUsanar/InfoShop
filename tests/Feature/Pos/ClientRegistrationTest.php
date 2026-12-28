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
 * Phase 1b - a counter registers itself with its master.
 *
 * The launcher calls POST /api/clients/register once and stores what it gets
 * back in the generated .env: the counter's client id, the register it invoices
 * under, the store it sells in and the token that authenticates the sync.
 */
class ClientRegistrationTest extends TestCase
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

    private function store(): Store
    {
        return Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);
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

    public function test_a_counter_registers_with_the_master(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $response = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $response->assertStatus(200)->assertJson([
            'success' => true,
            'store_id' => $store->id,
            'store_name' => 'Main Store',
        ]);

        $this->assertNotEmpty($response->json('client_id'));
        $this->assertNotEmpty($response->json('token'));

        // The counter is a register on the master, next to the store's own one.
        $register = Register::where('sync_uuid', $response->json('client_id'))->first();

        $this->assertNotNull($register);
        $this->assertSame('Counter 1', $register->label);
        $this->assertSame($store->id, $register->store_id);
        $this->assertSame($register->register_no, $response->json('register_no'));
    }

    public function test_the_token_the_master_hands_out_works_on_the_sync_api(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $registered = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ]);

        $token = $registered->json('token');
        $clientId = $registered->json('client_id');

        // A counter proves itself with its token and its id.
        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', $clientId)
            ->getJson('/api/sync/verify')
            ->assertStatus(200)
            ->assertJson(['status' => 'success'])
            ->assertJsonPath('client_id', $clientId)
            ->assertJsonPath('user.email', $admin->email);
    }

    public function test_a_token_may_not_stand_in_for_another_counter(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $token = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', '00000000-0000-0000-0000-000000000000')
            ->getJson('/api/sync/verify')
            ->assertStatus(403)
            ->assertJson(['message' => 'This token belongs to another counter.']);
    }

    public function test_wrong_credentials_are_refused(): void
    {
        $admin = $this->admin($this->store());

        $registers = Register::count();

        $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'not-the-password',
        ])->assertStatus(401);

        $this->assertSame($registers, Register::count());
    }

    public function test_a_cashier_may_not_register_a_counter(): void
    {
        $cashier = $this->cashier($this->store());

        $registers = Register::count();

        $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $cashier->email,
            'password' => 'password',
        ])->assertStatus(403);

        $this->assertSame($registers, Register::count());
    }

    public function test_an_inactive_account_may_not_register_a_counter(): void
    {
        $admin = $this->admin($this->store());
        $admin->update(['is_active' => 0]);

        $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->assertStatus(403);
    }

    public function test_a_counter_that_registers_again_keeps_its_identity(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $registers = Register::count();

        $first = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        // The counter was reinstalled and registers again with the client id it
        // still remembers.
        $second = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
            'client_id' => $first['client_id'],
        ])->json();

        $this->assertSame($first['client_id'], $second['client_id']);
        $this->assertSame($first['register_no'], $second['register_no']);
        $this->assertSame($registers + 1, Register::count());
    }

    public function test_a_new_token_replaces_the_old_one(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $first = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $second = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
            'client_id' => $first['client_id'],
        ])->json();

        $this->assertNotSame($first['token'], $second['token']);

        // The old token no longer works.
        $this->withHeader('Authorization', 'Bearer '.$first['token'])
            ->getJson('/api/sync/verify')
            ->assertStatus(401);
    }

    public function test_two_counters_get_two_registers(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $registers = Register::count();

        $first = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $second = $this->postJson('/api/clients/register', [
            'name' => 'Counter 2',
            'email' => $admin->email,
            'password' => 'password',
        ])->json();

        $this->assertNotSame($first['client_id'], $second['client_id']);
        $this->assertNotSame($first['register_no'], $second['register_no']);
        $this->assertSame($registers + 2, Register::count());
    }
}

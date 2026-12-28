<?php

namespace Tests\Feature\Pos;

use App\Models\Register;
use App\Models\Setting;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Phase 4 - the master's page of its counters.
 *
 * The page adds a counter, hands out its token (once) and takes it away again
 * when a counter is lost. The token is what the counter proves itself with, so
 * the tests follow it all the way to the sync API.
 */
class ClientsPageTest extends TestCase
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

    private function asClient(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
        ]);
    }

    public function test_the_master_sees_its_counters(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        Register::createForTill($store, 'Counter 1');
        Register::createForTill($store, 'Counter 2');

        $this->actingAs($admin)
            ->get('/clients')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Clients/Index')
                ->has('tills', 3)
                ->where('tills.0.label', 'Main Store')
                ->where('tills.0.store_name', 'Main Store')
                ->where('tills.0.editable', false)
                ->where('tills.0.has_token', false)
                ->where('tills.1.label', 'Counter 1')
                ->where('tills.1.store_name', 'Main Store')
                ->where('tills.1.editable', true)
                ->has('stores', 1)
            );
    }

    public function test_the_store_own_register_is_read_only_in_the_counters_list(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $own = Register::where('store_id', $store->id)
            ->whereNull('sync_uuid')
            ->firstOrFail();

        foreach (['rename' => ['label' => 'Changed'], 'rotate' => [], 'revoke' => [], 'restore' => []] as $action => $payload) {
            $this->actingAs($admin)
                ->postJson('/clients/'.$own->id.'/'.$action, $payload)
                ->assertStatus(404);
        }

        $this->assertSame('Main Store', $own->fresh()->label);
        $this->assertSame('active', $own->fresh()->status);
    }

    public function test_a_cashier_may_not_look_after_the_counters(): void
    {
        $this->actingAs($this->cashier($this->store()))
            ->get('/clients')
            ->assertStatus(403);
    }

    public function test_a_counter_has_no_counters(): void
    {
        $this->asClient();

        $this->actingAs($this->admin($this->store()))
            ->get('/clients')
            ->assertStatus(403);
    }

    public function test_the_administrator_adds_a_counter_and_gets_its_token(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $response = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $response->assertStatus(200)->assertJson(['status' => 'success']);

        $this->assertNotEmpty($response->json('token'));
        $this->assertNotEmpty($response->json('till.client_id'));

        // The counter is a register of the store, next to the store's own one.
        $register = Register::where('sync_uuid', $response->json('till.client_id'))->first();

        $this->assertNotNull($register);
        $this->assertSame('Counter 1', $register->label);
        $this->assertSame($store->id, $register->store_id);
        $this->assertSame('active', $register->status);

        // The token is the counter's own: with it the counter may reach the master.
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$response->json('token'))
            ->withHeader('X-Client-Id', $response->json('till.client_id'))
            ->getJson('/api/sync/verify')
            ->assertStatus(200)
            ->assertJsonPath('client_id', $response->json('till.client_id'));
    }

    public function test_a_counter_needs_a_name_and_a_store(): void
    {
        $admin = $this->admin($this->store());

        $this->actingAs($admin)
            ->postJson('/clients', ['label' => '', 'store_id' => null])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['label', 'store_id']);
    }

    public function test_a_new_token_replaces_the_old_one(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $first = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $oldToken = $first->json('token');
        $clientId = $first->json('till.client_id');

        $second = $this->actingAs($admin)->postJson('/clients/'.$first->json('till.id').'/rotate');

        $second->assertStatus(200)->assertJson(['status' => 'success']);

        $newToken = $second->json('token');

        $this->assertNotEmpty($newToken);
        $this->assertNotSame($oldToken, $newToken);

        // The token is the counter's own - the session of the administrator must
        // not stand in for it.
        $this->app['auth']->forgetGuards();

        // The old token stops working at once.
        $this->withHeader('Authorization', 'Bearer '.$oldToken)
            ->withHeader('X-Client-Id', $clientId)
            ->getJson('/api/sync/verify')
            ->assertStatus(401);

        // The new one works.
        $this->withHeader('Authorization', 'Bearer '.$newToken)
            ->withHeader('X-Client-Id', $clientId)
            ->getJson('/api/sync/verify')
            ->assertStatus(200);
    }

    public function test_a_taken_counter_loses_its_access(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $added = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $token = $added->json('token');
        $clientId = $added->json('till.client_id');
        $id = $added->json('till.id');

        $this->actingAs($admin)
            ->postJson('/clients/'.$id.'/revoke')
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertSame('revoked', Register::find($id)->status);

        // The counter keeps selling, but it cannot reach the master any more.
        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->withHeader('X-Client-Id', $clientId)
            ->getJson('/api/sync/verify')
            ->assertStatus(401);

        // Putting it back on the books gives it a token again.
        $this->actingAs($admin)
            ->postJson('/clients/'.$id.'/restore')
            ->assertStatus(200);

        $this->assertSame('active', Register::find($id)->status);

        $this->actingAs($admin)
            ->postJson('/clients/'.$id.'/rotate')
            ->assertStatus(200);
    }

    public function test_a_counter_can_be_renamed(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $added = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $this->actingAs($admin)
            ->postJson('/clients/'.$added->json('till.id').'/rename', ['label' => 'Front counter'])
            ->assertStatus(200)
            ->assertJson(['status' => 'success']);

        $this->assertSame('Front counter', Register::find($added->json('till.id'))->label);
    }

    public function test_the_administrator_sets_the_invoice_code_of_a_counter(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $added = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
            'code' => 'c1',
        ]);

        $added->assertStatus(200)->assertJsonPath('till.code', 'C1');

        $id = $added->json('till.id');
        $this->assertSame('C1', Register::find($id)->code);

        $this->actingAs($admin)
            ->postJson('/clients/'.$id.'/rename', ['label' => 'Front counter', 'code' => 'FRONT'])
            ->assertStatus(200);

        $this->assertSame('Front counter', Register::find($id)->label);
        $this->assertSame('FRONT', Register::find($id)->code);

        // Codes are unique and must be invoice-safe (no slashes).
        $other = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 2',
            'store_id' => $store->id,
            'code' => 'C2',
        ])->json('till.id');

        $this->actingAs($admin)
            ->postJson('/clients/'.$other.'/rename', ['label' => 'Counter 2', 'code' => 'FRONT'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);

        $this->actingAs($admin)
            ->postJson('/clients/'.$other.'/rename', ['label' => 'Counter 2', 'code' => 'bad/code'])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['code']);
    }

    /**
     * The setup code is infoshop://setup?m=...&c=...&t=...&r=...&s=...&n=...
     *
     * @return array<string, string>
     */
    private function decodeSetupCode(string $code): array
    {
        $this->assertStringStartsWith('infoshop://setup?', $code);

        parse_str((string) parse_url($code, PHP_URL_QUERY), $parts);

        return array_map('strval', $parts);
    }

    public function test_the_token_answer_includes_a_setup_code(): void
    {
        config(['pos.shop_url' => 'http://192.168.1.10:8080']);

        $store = $this->store();
        $admin = $this->admin($store);

        $response = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $response->assertStatus(200);

        $token = $response->json('token');
        $parts = $this->decodeSetupCode($response->json('setup_code'));

        $this->assertSame('http://192.168.1.10:8080', $parts['m']);
        $this->assertSame($response->json('till.client_id'), $parts['c']);
        $this->assertSame($token, $parts['t']);
        $this->assertSame((string) $response->json('till.register_no'), $parts['r']);
        $this->assertSame((string) $store->id, $parts['s']);
        $this->assertSame('Counter 1', $parts['n']);

        // Rotating gives a new token and a setup code that carries it.
        $rotated = $this->actingAs($admin)
            ->postJson('/clients/'.$response->json('till.id').'/rotate')
            ->assertStatus(200);

        $this->assertNotSame($token, $rotated->json('token'));

        $rotatedParts = $this->decodeSetupCode($rotated->json('setup_code'));

        $this->assertSame($rotated->json('token'), $rotatedParts['t']);
        $this->assertSame($parts['c'], $rotatedParts['c']);
        $this->assertSame($parts['r'], $rotatedParts['r']);
    }

    public function test_the_setup_code_carries_the_public_address_when_one_is_set(): void
    {
        config(['pos.shop_url' => 'http://192.168.1.10:8080']);

        $store = $this->store();
        $admin = $this->admin($store);

        Setting::setShopUrl('https://shop.example.com/');

        $this->actingAs($admin)
            ->get('/clients')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('shop_url', 'https://shop.example.com')
                ->where('shop_url_saved', true)
            );

        $response = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $parts = $this->decodeSetupCode($response->json('setup_code'));

        $this->assertSame('https://shop.example.com', $parts['m']);
    }

    public function test_the_setup_code_falls_back_to_the_local_address(): void
    {
        config(['pos.shop_url' => 'http://192.168.1.10:8080']);

        $this->actingAs($this->admin($this->store()))
            ->get('/clients')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->where('shop_url', 'http://192.168.1.10:8080')
                ->where('shop_url_saved', false)
            );
    }

    public function test_the_shop_address_can_be_changed_on_the_counters_page(): void
    {
        config(['pos.shop_url' => 'http://192.168.1.10:8080']);

        $admin = $this->admin($this->store());

        $this->actingAs($admin)
            ->postJson('/clients/shop-url', ['shop_url' => 'https://shop.example.com/'])
            ->assertStatus(200)
            ->assertJson(['status' => 'success', 'shop_url' => 'https://shop.example.com']);

        $this->assertSame('https://shop.example.com', Setting::getShopUrl());

        // A value that is not an http(s) address is refused.
        $this->actingAs($admin)
            ->postJson('/clients/shop-url', ['shop_url' => 'shop.example.com'])
            ->assertStatus(422);

        $this->assertSame('https://shop.example.com', Setting::getShopUrl());

        // An empty value falls back to the local address of the master.
        $this->actingAs($admin)
            ->postJson('/clients/shop-url', ['shop_url' => ''])
            ->assertStatus(200)
            ->assertJson(['shop_url' => 'http://192.168.1.10:8080']);

        $this->assertNull(Setting::getShopUrl());
    }

    public function test_only_the_administrator_changes_the_shop_address(): void
    {
        $this->actingAs($this->cashier($this->store()))
            ->postJson('/clients/shop-url', ['shop_url' => 'https://shop.example.com'])
            ->assertStatus(403);
    }

    public function test_the_master_notes_when_a_counter_reached_it(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $added = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $this->app['auth']->forgetGuards();

        $this->withHeader('Authorization', 'Bearer '.$added->json('token'))
            ->withHeader('X-Client-Id', $added->json('till.client_id'))
            ->getJson('/api/sync/verify')
            ->assertStatus(200);

        $register = Register::find($added->json('till.id'));

        $this->assertNotNull($register->last_seen_at);
    }

    public function test_the_master_notes_what_a_counter_pulled_and_pushed(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);

        $added = $this->actingAs($admin)->postJson('/clients', [
            'label' => 'Counter 1',
            'store_id' => $store->id,
        ]);

        $this->app['auth']->forgetGuards();

        $headers = [
            'Authorization' => 'Bearer '.$added->json('token'),
            'X-Client-Id' => $added->json('till.client_id'),
        ];

        $this->withHeaders($headers)
            ->postJson('/api/sync/sales', ['sales' => [], 'store_id' => $store->id])
            ->assertStatus(200);

        $register = Register::find($added->json('till.id'));

        $this->assertNotNull($register->last_seen_at);
        $this->assertNotNull($register->last_push_at);
        $this->assertNull($register->last_pull_at);

        $this->withHeaders($headers)
            ->getJson('/api/sync?table=stores')
            ->assertStatus(200);

        $this->assertNotNull($register->fresh()->last_pull_at);

        // The Counters page must receive the times as readable values, not
        // "never" because a raw database string was handed to optional().
        $page = $this->actingAs($admin)->get('/clients');
        $page->assertStatus(200);

        $tills = collect($page->viewData('page')['props']['tills']);

        $till = $tills->firstWhere('id', $register->id);

        $this->assertNotNull($till, 'The counter is missing from the Counters page.');
        $this->assertIsString($till['last_seen_at']);
        $this->assertIsString($till['last_pull_at']);
        $this->assertIsString($till['last_push_at']);
    }
}

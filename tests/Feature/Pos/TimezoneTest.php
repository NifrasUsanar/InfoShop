<?php

namespace Tests\Feature\Pos;

use App\Helpers\Pos;
use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use App\Services\Pos\ClientSyncService;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * The clock of the shop.
 *
 * A counter and its master have to agree on the timezone and on the time:
 * otherwise the same sale lands on a different day in their reports. The
 * replication itself does not depend on a clock - it works on ids - but the
 * reports do, so the difference is looked at on every round and said out
 * loud.
 */
class TimezoneTest extends TestCase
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

    private function asClient(): void
    {
        config([
            'pos.mode' => 'client',
            'pos.master_url' => 'http://master.test',
            'pos.client_token' => 'token',
            'pos.client_id' => 'till-01',
            'pos.register_no' => 7,
            'pos.store_id' => 1,
        ]);
    }

    /**
     * A master that answers with a timezone and a time of its own.
     */
    private function fakeMaster(string $timezone = 'Asia/Colombo', ?Carbon $serverTime = null): void
    {
        Http::fake(function ($request) use ($timezone, $serverTime) {
            if (str_contains($request->url(), '/api/sync/health')) {
                return Http::response([
                    'status' => 'ok',
                    'timestamp' => ($serverTime ?? now())->toIso8601String(),
                    'timezone' => $timezone,
                ]);
            }

            return Http::response(['status' => 'success', 'data' => []]);
        });
    }

    public function test_the_shop_runs_in_one_timezone(): void
    {
        config(['app.timezone' => 'Asia/Colombo']);

        $this->assertSame('Asia/Colombo', Pos::timezone());
    }

    public function test_the_health_endpoint_says_which_timezone_the_shop_runs_in(): void
    {
        config(['app.timezone' => 'Asia/Colombo']);

        $this->getJson('/api/sync/health')
            ->assertOk()
            ->assertJson(['timezone' => 'Asia/Colombo']);
    }

    public function test_the_verify_endpoint_says_the_same(): void
    {
        config(['app.timezone' => 'Asia/Colombo']);

        $user = User::factory()->create();
        $token = $user->createToken('infopos-flutter')->plainTextToken;

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->getJson('/api/sync/verify')
            ->assertOk()
            ->assertJson(['timezone' => 'Asia/Colombo']);
    }

    public function test_the_counter_remembers_the_timezone_of_its_master(): void
    {
        $this->asClient();
        config(['app.timezone' => 'UTC']);

        $this->fakeMaster('Asia/Colombo');

        app(ClientSyncService::class)->pull();

        $this->assertSame('Asia/Colombo', Cache::get('pos.master_timezone'));

        $status = app(ClientSyncService::class)->status();

        $this->assertSame('UTC', $status['timezone']);
        $this->assertSame('Asia/Colombo', $status['master_timezone']);
    }

    public function test_the_clock_of_the_counter_is_compared_with_the_clock_of_the_master(): void
    {
        $this->asClient();
        config(['app.timezone' => 'UTC']);

        // The master's clock is five minutes ahead of this counter.
        $this->fakeMaster('UTC', now()->addMinutes(5));

        app(ClientSyncService::class)->pull();

        $this->assertEquals(-300, Cache::get('pos.clock_skew_seconds'));
        $this->assertSame(-300, app(ClientSyncService::class)->status()['clock_skew_seconds']);
    }

    public function test_the_clocks_agree_and_nothing_is_wrong(): void
    {
        $this->asClient();
        config(['app.timezone' => 'UTC']);

        $this->fakeMaster('UTC', now());

        app(ClientSyncService::class)->pull();

        $this->assertSame(0, Cache::get('pos.clock_skew_seconds'));
        $this->assertSame('UTC', Cache::get('pos.master_timezone'));
    }

    public function test_an_old_master_that_says_nothing_about_its_clock_is_left_alone(): void
    {
        $this->asClient();
        config(['app.timezone' => 'UTC']);

        // A master without a timezone in its answer: there is nothing to
        // compare with, and the counter keeps selling.
        Http::fake(function () {
            return Http::response(['status' => 'ok', 'timestamp' => now()->toIso8601String()]);
        });

        app(ClientSyncService::class)->pull();

        $this->assertNull(Cache::get('pos.master_timezone'));
    }

    public function test_the_master_remembers_the_clock_a_counter_reported(): void
    {
        config(['pos.mode' => 'master', 'app.timezone' => 'UTC']);

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $clientId = (string) \Illuminate\Support\Str::uuid();
        $register = Register::createForTill($store, 'Counter 1', $clientId);

        $user = User::factory()->create([
            'user_name' => 'cashier'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $token = $user->createToken('till-'.$clientId);
        $token->accessToken->forceFill(['client_id' => $clientId])->save();

        $this->withHeader('Authorization', 'Bearer '.$token->plainTextToken)
            ->withHeader('X-Client-Id', $clientId)
            ->withHeader('X-Timezone', 'Asia/Colombo')
            ->withHeader('X-Clock-Time', now()->addMinutes(3)->toIso8601String())
            ->postJson('/api/sync/contacts', ['contacts' => []])
            ->assertOk();

        $health = Cache::get('pos.till_health.'.$register->sync_uuid);

        $this->assertNotNull($health, 'The master did not note the clock of the counter.');
        $this->assertSame('Asia/Colombo', $health['timezone']);
        // The counter is three minutes ahead of the master.
        $this->assertEquals(-180, $health['clock_skew_seconds']);
    }

    public function test_the_clients_page_shows_the_clock_of_every_counter(): void
    {
        config(['pos.mode' => 'master', 'app.timezone' => 'UTC']);

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $clientId = (string) \Illuminate\Support\Str::uuid();
        $register = Register::createForTill($store, 'Counter 1', $clientId);

        Cache::put('pos.till_health.'.$register->sync_uuid, [
            'timezone' => 'Asia/Colombo',
            'clock_skew_seconds' => -180,
            'checked_at' => now()->toIso8601String(),
        ], now()->addDays(30));

        $role = Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']);
        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
        $admin->assignRole($role);

        $this->actingAs($admin)
            ->get('/clients')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Clients/Index')
                ->where('master_timezone', 'UTC')
                ->where('tills.1.timezone', 'Asia/Colombo')
                ->where('tills.1.timezone_matches', false)
                ->where('tills.1.clock_skew_seconds', -180)
            );
    }
}

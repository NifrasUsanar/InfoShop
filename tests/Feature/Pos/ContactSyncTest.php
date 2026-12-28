<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * The customers of a counter.
 *
 * What the cashier changes has to reach the master at once, and what the
 * master changes has to reach the counter - but a change that is still on its
 * way up may not be lost on the way down.
 */
class ContactSyncTest extends TestCase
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
            'foreign_key_constraints' => true,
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
            'pos.store_id' => null,
        ]);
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

    /**
     * The master takes every customer the counter sends and names it.
     */
    private function fakeMaster(): void
    {
        Http::fake(function ($request) {
            $contacts = $request->data()['contacts'] ?? [];

            $synced = [];

            foreach ($contacts as $contact) {
                $synced[] = [
                    'sync_id' => $contact['sync_id'],
                    'contact_id' => 55,
                    'duplicate' => false,
                ];
            }

            return Http::response([
                'status' => 'success',
                'synced' => $synced,
                'errors' => [],
            ]);
        });
    }

    public function test_a_customer_the_cashier_created_waits_for_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $this->postJson('/contact', ['name' => 'Walk-in', 'type' => 'customer'])
            ->assertStatus(201);

        $contact = Contact::first();

        $this->assertNotNull($contact->sync_id);
        $this->assertGreaterThanOrEqual(1000000000, $contact->id);
        $this->assertNull($contact->master_id);

        // The master has not heard of it yet, so it waits.
        $this->assertNull($contact->synced_at);
    }

    public function test_the_customer_the_cashier_created_goes_up_at_once(): void
    {
        $this->asClient();
        $this->cashier();

        $this->postJson('/contact', ['name' => 'Walk-in', 'type' => 'customer'])
            ->assertStatus(201);

        $contact = Contact::first();

        $this->fakeMaster();

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pushWaitingContacts();

        $this->assertSame(1, $answer['contacts']['pushed']);

        $contact->refresh();

        $this->assertNotNull($contact->synced_at);
        $this->assertSame(55, (int) $contact->master_id);
    }

    public function test_a_customer_the_cashier_changed_goes_up_again(): void
    {
        $this->asClient();
        $this->cashier();

        // The customer is already in the master's books.
        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
        $contact->master_id = 55;
        $contact->synced_at = now();
        $contact->saveQuietly();

        // The cashier changes the phone number.
        $contact->update(['phone' => '0400 111 222']);

        $contact->refresh();

        // The change waits for the master.
        $this->assertNull($contact->synced_at);

        $this->fakeMaster();

        $answer = app(\App\Services\Pos\ClientSyncService::class)->pushWaitingContacts();

        $this->assertSame(1, $answer['contacts']['pushed']);

        // The master is told about the change, and told which customer it is
        // about: the id the master knows it by.
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sync/contacts')) {
                return false;
            }

            $contact = $request->data()['contacts'][0];

            return $contact['contact_id'] === 55
                && $contact['phone'] === '0400 111 222';
        });

        $this->assertNotNull($contact->fresh()->synced_at);
    }

    public function test_the_balance_of_a_customer_does_not_wait_for_the_master(): void
    {
        $this->asClient();
        $this->cashier();

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
        $contact->master_id = 55;
        $contact->synced_at = now();
        $contact->saveQuietly();

        // The balance is the counter's own bookkeeping until the sales have gone
        // up, so it is nobody's business but the counter's.
        $contact->update(['balance' => 25]);

        $this->assertNotNull($contact->fresh()->synced_at);
    }

    public function test_a_customer_the_master_made_and_the_counter_changed_goes_up(): void
    {
        $this->asClient();
        $this->cashier();

        // A customer the master made: the counter keeps the master's id, and
        // the master has it, so there is nothing to push.
        DB::table('contacts')->insert([
            'id' => 42,
            'name' => 'Walk-in',
            'type' => 'customer',
            'balance' => 0,
            'sync_id' => null,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $contact = Contact::find(42);

        $this->assertNotNull($contact->synced_at);

        // The cashier changes it.
        $contact->update(['email' => 'walk-in@example.test']);

        $contact->refresh();

        $this->assertNull($contact->synced_at);
        $this->assertNotNull($contact->sync_id);

        $this->fakeMaster();

        app(\App\Services\Pos\ClientSyncService::class)->pushWaitingContacts();

        // The master is told which customer it is about - the one the counter
        // took over from it.
        Http::assertSent(function ($request) {
            if (! str_contains($request->url(), '/api/sync/contacts')) {
                return false;
            }

            $contact = $request->data()['contacts'][0];

            return $contact['contact_id'] === 42
                && $contact['email'] === 'walk-in@example.test';
        });
    }

    public function test_the_pull_leaves_the_counters_own_change_alone(): void
    {
        $this->asClient();
        $this->cashier();

        DB::table('contacts')->insert([
            'id' => 42,
            'name' => 'Walk-in',
            'type' => 'customer',
            'balance' => 0,
            'sync_id' => 'sync-1',
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        // The cashier changes the customer, and the change has not gone up
        // yet.
        $contact = Contact::find(42);
        $contact->update(['phone' => '0400 TILL']);
        $contact->update(['phone' => '0400 TILL']);

        $this->assertNull($contact->fresh()->synced_at);

        Http::fake(function ($request) {
            $table = $request->data()['table'] ?? null;

            if ($table !== 'contacts') {
                return Http::response(['status' => 'success', 'data' => [], 'count' => 0]);
            }

            // The master has a different phone number for this customer.
            return Http::response([
                'status' => 'success',
                'data' => [[
                    'id' => 42,
                    'sync_id' => 'sync-1',
                    'name' => 'Walk-in',
                    'email' => null,
                    'phone' => '0400 MASTER',
                    'whatsapp' => null,
                    'address' => null,
                    'type' => 'customer',
                    'balance' => 0,
                    'updated_at' => now()->toDateTimeString(),
                ]],
                'count' => 1,
            ]);
        });

        app(\App\Services\Pos\ClientSyncService::class)->pull();

        // The cashier's work stands until the master has taken it.
        $this->assertSame('0400 TILL', Contact::find(42)->phone);
    }

    public function test_the_master_applies_the_change_of_a_customer_it_already_has(): void
    {
        // The other end of the wire: the master receives what a counter sends.
        config(['pos.mode' => 'master']);

        $this->cashier();

        $contact = Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
            'sync_id' => 'sync-1',
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $token = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json('token');

        $response = $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/sync/contacts', [
                'contacts' => [[
                    'sync_id' => 'sync-1',
                    'contact_id' => $contact->id,
                    'name' => 'Walk-in',
                    'phone' => '0400 111 222',
                    'type' => 'customer',
                ]],
            ]);

        $response->assertStatus(200);

        $this->assertSame(1, $response->json('synced_count'));
        $this->assertSame(0, $response->json('error_count'));

        // The master did not call it a duplicate and leave it alone: the
        // change is on the customer.
        $contact->refresh();

        $this->assertSame('0400 111 222', $contact->phone);
        $this->assertSame(1, Contact::count());
    }

    public function test_the_master_keeps_the_balance_of_a_customer(): void
    {
        // The balance belongs to the counter that sells on account.
        config(['pos.mode' => 'master']);

        $this->cashier();

        $contact = Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
            'sync_id' => 'sync-1',
            'balance' => 40,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => 1,
        ]);

        $admin->assignRole(\Spatie\Permission\Models\Role::firstOrCreate(['name' => 'admin', 'guard_name' => 'web']));

        $token = $this->postJson('/api/clients/register', [
            'name' => 'Counter 1',
            'email' => $admin->email,
            'password' => 'password',
        ])->json('token');

        $this->withHeader('Authorization', 'Bearer '.$token)
            ->postJson('/api/sync/contacts', [
                'contacts' => [[
                    'sync_id' => 'sync-1',
                    'contact_id' => $contact->id,
                    'name' => 'Walk-in',
                    'phone' => '0400 111 222',
                    'type' => 'customer',
                ]],
            ])->assertStatus(200);

        $this->assertEquals(40, (float) $contact->fresh()->balance);
    }

    public function test_the_count_of_what_waits_tells_the_truth(): void
    {
        $this->asClient();
        $this->cashier();

        // A customer the counter made and the master has not taken.
        $this->postJson('/contact', ['name' => 'Walk-in', 'type' => 'customer'])
            ->assertStatus(201);

        // A customer the master made and the counter took over from it.
        DB::table('contacts')->insert([
            'id' => 42,
            'name' => 'Regular',
            'type' => 'customer',
            'balance' => 0,
            'sync_id' => null,
            'synced_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $status = app(\App\Services\Pos\ClientSyncService::class)->status();

        $this->assertSame(1, $status['pending_contacts']);
    }
}

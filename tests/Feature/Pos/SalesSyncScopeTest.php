<?php

namespace Tests\Feature\Pos;

use App\Models\Contact;
use App\Models\Register;
use App\Models\Store;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A counter reads its own book, not the whole shop's.
 *
 * A counter never pulls sales to sell with - it keeps the sales it made itself.
 * The sync api still lets a client read sales (the owner's phone, a report),
 * but a counter that asks is given only the sales of its own register: the
 * sales of the other counters are none of its business.
 */
class SalesSyncScopeTest extends TestCase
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

    private function store(): Store
    {
        return Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 0,
        ]);
    }

    private function counterToken(User $user, string $clientId): string
    {
        $token = $user->createToken('till-'.$clientId);
        $token->accessToken->forceFill(['client_id' => $clientId])->save();

        return $token->plainTextToken;
    }

    public function test_a_counter_reading_sales_gets_only_its_own_register(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $clientA = (string) \Illuminate\Support\Str::uuid();
        $clientB = (string) \Illuminate\Support\Str::uuid();

        $counterA = Register::createForTill($store, 'Counter A', $clientA);
        $counterB = Register::createForTill($store, 'Counter B', $clientB);

        $owner = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $now = now();

        $saleA = DB::table('sales')->insertGetId([
            'invoice_number' => now()->year.'/'.str_pad($counterA->register_no, 2, '0', STR_PAD_LEFT).'/0001',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'register_id' => $counterA->id,
            'sale_date' => $now->toDateString(),
            'total_amount' => 10,
            'discount' => 0,
            'amount_received' => 10,
            'profit_amount' => 5,
            'status' => 'completed',
            'payment_status' => 'completed',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $saleB = DB::table('sales')->insertGetId([
            'invoice_number' => now()->year.'/'.str_pad($counterB->register_no, 2, '0', STR_PAD_LEFT).'/0001',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'register_id' => $counterB->id,
            'sale_date' => $now->toDateString(),
            'total_amount' => 20,
            'discount' => 0,
            'amount_received' => 20,
            'profit_amount' => 10,
            'status' => 'completed',
            'payment_status' => 'completed',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        $tokenA = $this->counterToken($owner, $clientA);

        $response = $this->withHeaders([
            'Authorization' => 'Bearer '.$tokenA,
            'X-Client-Id' => $clientA,
        ])
            ->getJson('/api/sync?table=sales')
            ->assertOk();

        $ids = collect($response->json('data'))->pluck('sale_id')->all();

        $this->assertSame([$saleA], $ids, 'The counter was given the sales of another counter.');
        $this->assertNotContains($saleB, $ids);
    }

    public function test_a_member_of_the_staff_keeps_the_whole_view(): void
    {
        config(['pos.mode' => 'master']);

        $store = $this->store();
        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);

        $counterA = Register::createForTill($store, 'Counter A', (string) \Illuminate\Support\Str::uuid());
        $counterB = Register::createForTill($store, 'Counter B', (string) \Illuminate\Support\Str::uuid());

        $owner = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $now = now();

        foreach ([$counterA, $counterB] as $index => $register) {
            DB::table('sales')->insert([
                'invoice_number' => now()->year.'/'.str_pad($register->register_no, 2, '0', STR_PAD_LEFT).'/0001',
                'store_id' => $store->id,
                'contact_id' => $contact->id,
                'register_id' => $register->id,
                'sale_date' => $now->toDateString(),
                'total_amount' => 10 * ($index + 1),
                'discount' => 0,
                'amount_received' => 10 * ($index + 1),
                'profit_amount' => 5,
                'status' => 'completed',
                'payment_status' => 'completed',
                'created_at' => $now,
                'updated_at' => $now,
            ]);
        }

        // The owner's phone: a staff token, not a counter.
        $staffToken = $owner->createToken('infopos-flutter')->plainTextToken;

        $response = $this->withHeader('Authorization', 'Bearer '.$staffToken)
            ->getJson('/api/sync?table=sales')
            ->assertOk();

        $this->assertCount(2, $response->json('data'));
    }
}

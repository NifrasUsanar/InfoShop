<?php

namespace Tests\Feature\Pos;

use App\Models\CashLog;
use App\Models\Contact;
use App\Models\Product;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * A fresh counter clears the demo books it inherited from the portable bundle.
 *
 * The demo rows never had a sync id, so they never reach the master. If they
 * stay, the counter's daily reports show sales the master has never heard of.
 */
class PrepareCounterTest extends TestCase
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

    private function seedDemoBooks(): array
    {
        $store = Store::create([
            'name' => 'Test Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'TS',
            'current_sale_number' => 1,
        ]);

        $contact = Contact::create([
            'name' => 'Walk-in',
            'type' => 'customer',
        ]);

        $product = Product::create([
            'name' => 'Cola',
            'sku' => 'COLA-'.uniqid(),
            'unit' => 'pcs',
        ]);

        $sale = Sale::create([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'invoice_number' => '2026/01/0001',
            'sale_date' => '2026-12-28',
            'sale_time' => '10:00:00',
            'total_amount' => 100,
            'discount' => 0,
            'amount_received' => 100,
            'profit_amount' => 20,
            'payment_status' => 'completed',
            'status' => 'completed',
        ]);

        Transaction::create([
            'sales_id' => $sale->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-28',
            'amount' => 100,
            'payment_method' => 'Cash',
            'transaction_type' => 'sale',
        ]);

        return [$store, $contact, $product];
    }

    private function asClient(): void
    {
        config(['pos.mode' => 'client']);
    }

    public function test_a_fresh_counter_clears_the_demo_books_but_keeps_the_catalog(): void
    {
        $this->asClient();
        [$store, $contact, $product] = $this->seedDemoBooks();

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, Transaction::count());
        $this->assertSame(1, CashLog::count());

        $this->artisan('pos:prepare-counter', ['--force' => true])
            ->assertSuccessful();

        $this->assertSame(0, Sale::count());
        $this->assertSame(0, Transaction::count());
        $this->assertSame(0, CashLog::count());

        $this->assertSame(1, Store::count());
        $this->assertSame(1, Contact::count());
        $this->assertSame(1, Product::count());
    }

    public function test_the_command_refuses_a_master(): void
    {
        config(['pos.mode' => 'master']);
        $this->seedDemoBooks();

        $this->artisan('pos:prepare-counter', ['--force' => true])
            ->assertSuccessful();

        $this->assertSame(1, Sale::count());
        $this->assertSame(1, CashLog::count());
    }

    public function test_the_command_needs_force(): void
    {
        $this->asClient();
        $this->seedDemoBooks();

        $this->artisan('pos:prepare-counter')
            ->assertFailed();

        $this->assertSame(1, Sale::count());
    }
}

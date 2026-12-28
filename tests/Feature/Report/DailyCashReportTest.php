<?php

namespace Tests\Feature\Report;

use App\Models\CashLog;
use App\Models\Contact;
use App\Models\Register;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DailyCashReportTest extends TestCase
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

    public function test_the_daily_cash_report_shows_the_register_code_of_a_sale(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $contact = Contact::create(['name' => 'Walk-in', 'type' => 'customer']);
        $register = Register::where('store_id', $store->id)->orderBy('register_no')->firstOrFail();
        $register->update(['code' => 'C1']);

        $sale = Sale::create([
            'invoice_number' => now()->year.'/C1/0001',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'register_id' => $register->id,
            'sale_date' => '2026-12-28',
            'sale_time' => '10:00:00',
            'total_amount' => 100,
            'discount' => 0,
            'amount_received' => 100,
            'profit_amount' => 0,
            'status' => 'completed',
            'payment_status' => 'completed',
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

        CashLog::create([
            'transaction_date' => '2026-12-28',
            'transaction_type' => 'cash_in',
            'amount' => 50,
            'source' => 'deposit',
            'description' => 'Float',
            'store_id' => $store->id,
        ]);

        $response = $this->actingAs($admin)->get('/reports/dailycash?transaction_date=2026-12-28&user=All&store_id=All');

        $response->assertStatus(200);

        $logs = collect($response->viewData('page')['props']['logs']);

        $saleLog = $logs->firstWhere('source', 'sales');
        $manualLog = $logs->firstWhere('source', 'deposit');

        $this->assertNotNull($saleLog, 'The sale cash movement is missing from the report.');
        $this->assertSame('C1', $saleLog['register_code']);
        $this->assertSame((int) $register->register_no, (int) $saleLog['register_no']);

        $this->assertNotNull($manualLog, 'The manual cash movement is missing from the report.');
        $this->assertSame('C1', $manualLog['register_code']);
    }

    public function test_a_manual_entry_can_be_put_on_a_counter(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        $counter = Register::createForTill($store, 'Counter 1', null, 'C2');

        $this->actingAs($admin)
            ->postJson('/reports/dailycash', [
                'amount' => 25,
                'transaction_date' => '2026-12-28',
                'transaction_type' => 'deposit',
                'description' => 'Float',
                'store_id' => $store->id,
                'register_id' => $counter->id,
            ])
            ->assertStatus(200);

        $log = CashLog::latest('id')->firstOrFail();

        $this->assertSame((int) $counter->id, (int) $log->register_id);

        $response = $this->actingAs($admin)->get('/reports/dailycash?transaction_date=2026-12-28&user=All&store_id=All');
        $response->assertStatus(200);

        $logs = collect($response->viewData('page')['props']['logs']);
        $row = $logs->firstWhere('description', 'Float');

        $this->assertNotNull($row);
        $this->assertSame('C2', $row['register_code']);
    }

    public function test_a_counter_manual_entry_uses_its_own_register(): void
    {
        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $counter = Register::createForTill($store, 'Counter 1', null, 'C2');

        config([
            'pos.mode' => 'client',
            'pos.register_no' => $counter->register_no,
        ]);

        $log = CashLog::create([
            'transaction_date' => '2026-12-28',
            'transaction_type' => 'cash_in',
            'amount' => 25,
            'source' => 'deposit',
            'description' => 'Float',
            'store_id' => $store->id,
        ]);

        $this->assertSame((int) $counter->id, (int) $log->register_id);
    }
}

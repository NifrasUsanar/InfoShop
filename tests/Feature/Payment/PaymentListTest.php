<?php

namespace Tests\Feature\Payment;

use App\Models\Contact;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentListTest extends TestCase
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

    public function test_the_payments_list_shows_the_invoice_number_of_the_sale(): void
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

        $sale = Sale::create([
            'invoice_number' => now()->year.'/M01/0042',
            'store_id' => $store->id,
            'contact_id' => $contact->id,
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

        $response = $this->actingAs($admin)->get('/payments/sales');

        $response->assertStatus(200);

        $payments = collect($response->viewData('page')['props']['payments']['data']);

        $row = $payments->first();

        $this->assertNotNull($row);
        $this->assertSame($sale->id, (int) $row['reference_id']);
        $this->assertSame($sale->invoice_number, $row['reference_number']);
    }
}

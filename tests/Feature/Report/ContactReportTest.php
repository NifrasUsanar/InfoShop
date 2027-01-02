<?php

namespace Tests\Feature\Report;

use App\Models\Contact;
use App\Models\Purchase;
use App\Models\PurchaseTransaction;
use App\Models\Sale;
use App\Models\Store;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ContactReportTest extends TestCase
{
    use RefreshDatabase;

    private function store(string $name = 'Main Store'): Store
    {
        return Store::create([
            'name' => $name,
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => strtoupper(substr($name, 0, 2)),
            'current_sale_number' => 0,
        ]);
    }

    private function admin(Store $store): User
    {
        return User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);
    }

    public function test_customer_report_separates_all_time_and_period_totals_and_reconciles_previous_balance(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $contact = Contact::create([
            'name' => 'Report Customer',
            'type' => 'customer',
            'balance' => -1300,
        ]);

        $saleBefore = Sale::create([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2026-12-01',
            'sale_time' => '10:00:00',
            'total_amount' => 1000,
            'discount' => 0,
            'amount_received' => 200,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);

        // Sale-linked balance movement (ignored as a cash credit) and a
        // later card payment (counted as credit).
        Transaction::create([
            'sales_id' => $saleBefore->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-01',
            'amount' => 1000,
            'payment_method' => 'Credit',
            'transaction_type' => 'sale',
        ]);
        Transaction::create([
            'sales_id' => $saleBefore->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-10',
            'amount' => 200,
            'payment_method' => 'Card',
            'transaction_type' => 'sale',
        ]);

        // Independent transactions before the period: negative Account
        // Balance must count as a previous debit, positive Card as credit.
        Transaction::create([
            'sales_id' => null,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-05',
            'amount' => -500,
            'payment_method' => 'Account Balance',
            'transaction_type' => 'account',
        ]);
        Transaction::create([
            'sales_id' => null,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2026-12-06',
            'amount' => 300,
            'payment_method' => 'Card',
            'transaction_type' => 'account',
        ]);

        $salePeriod = Sale::create([
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'sale_date' => '2027-01-10',
            'sale_time' => '10:00:00',
            'total_amount' => 400,
            'discount' => 0,
            'amount_received' => 150,
            'status' => 'pending',
            'payment_status' => 'pending',
        ]);
        Transaction::create([
            'sales_id' => $salePeriod->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2027-01-10',
            'amount' => 250,
            'payment_method' => 'Credit',
            'transaction_type' => 'sale',
        ]);
        Transaction::create([
            'sales_id' => $salePeriod->id,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2027-01-10',
            'amount' => 150,
            'payment_method' => 'Card',
            'transaction_type' => 'sale',
        ]);
        Transaction::create([
            'sales_id' => null,
            'store_id' => $store->id,
            'contact_id' => $contact->id,
            'transaction_date' => '2027-01-15',
            'amount' => -50,
            'payment_method' => 'Account Balance',
            'transaction_type' => 'account',
        ]);

        $response = $this->actingAs($admin)
            ->get('/reports/'.$contact->id.'/customer?start_date=2027-01-01&end_date=2027-01-31')
            ->assertOk();

        $props = $response->viewData('page')['props'];
        $summary = $props['summary'];

        $this->assertEqualsWithDelta(1500, $summary['opening_debit'], 0.001);
        $this->assertEqualsWithDelta(500, $summary['opening_credit'], 0.001);
        $this->assertEqualsWithDelta(1000, $summary['opening_balance'], 0.001);

        $this->assertEqualsWithDelta(450, $summary['period_debit'], 0.001);
        $this->assertEqualsWithDelta(150, $summary['period_credit'], 0.001);
        $this->assertEqualsWithDelta(300, $summary['period_net'], 0.001);

        $this->assertEqualsWithDelta(1950, $summary['all_time_debit'], 0.001);
        $this->assertEqualsWithDelta(650, $summary['all_time_credit'], 0.001);
        $this->assertEqualsWithDelta(1300, $summary['closing_balance'], 0.001);
        $this->assertEqualsWithDelta(-1300, $summary['contact_balance'], 0.001);

        $previous = collect($props['report'])->firstWhere('description', 'Previous Balance');
        $this->assertEqualsWithDelta(1500, $previous['debit'], 0.001);
        $this->assertEqualsWithDelta(500, $previous['credit'], 0.001);

        $independentPeriodRow = collect($props['report'])
            ->firstWhere('debit', 50);
        $this->assertNotNull($independentPeriodRow, 'The negative account transaction is shown as a debit.');
    }

    public function test_customer_report_applies_the_store_filter(): void
    {
        $storeA = $this->store('Store A');
        $storeB = $this->store('Store B');
        $admin = $this->admin($storeA);
        $contact = Contact::create([
            'name' => 'Filtered Customer',
            'type' => 'customer',
            'balance' => 0,
        ]);

        foreach ([$storeA, $storeB] as $index => $store) {
            Sale::create([
                'store_id' => $store->id,
                'contact_id' => $contact->id,
                'sale_date' => '2026-12-01',
                'sale_time' => '10:00:00',
                'total_amount' => ($index + 1) * 100,
                'discount' => 0,
                'amount_received' => 0,
                'status' => 'pending',
                'payment_status' => 'pending',
            ]);

            Transaction::create([
                'sales_id' => null,
                'store_id' => $store->id,
                'contact_id' => $contact->id,
                'transaction_date' => '2026-12-05',
                'amount' => ($index + 1) * 10,
                'payment_method' => 'Card',
                'transaction_type' => 'account',
            ]);
        }

        $all = $this->actingAs($admin)
            ->get('/reports/'.$contact->id.'/customer?start_date=2027-01-01&end_date=2027-01-31')
            ->viewData('page')['props']['summary'];

        $this->assertEqualsWithDelta(300, $all['all_time_debit'], 0.001);
        $this->assertEqualsWithDelta(30, $all['all_time_credit'], 0.001);
        $this->assertFalse($all['store_filtered']);

        $filtered = $this->actingAs($admin)
            ->get('/reports/'.$contact->id.'/customer?start_date=2027-01-01&end_date=2027-01-31&store='.$storeA->id)
            ->viewData('page')['props']['summary'];

        $this->assertEqualsWithDelta(100, $filtered['all_time_debit'], 0.001);
        $this->assertEqualsWithDelta(10, $filtered['all_time_credit'], 0.001);
        $this->assertTrue($filtered['store_filtered']);
    }

    public function test_vendor_report_uses_the_same_summary_calculation(): void
    {
        $store = $this->store();
        $admin = $this->admin($store);
        $vendor = Contact::create([
            'name' => 'Report Vendor',
            'type' => 'vendor',
            'balance' => -450,
        ]);

        $purchase = Purchase::create([
            'store_id' => $store->id,
            'contact_id' => $vendor->id,
            'purchase_date' => '2026-12-01',
            'total_amount' => 500,
            'discount' => 0,
            'amount_paid' => 100,
            'payment_status' => 'pending',
            'status' => 'pending',
            'reference_no' => 'P-REPORT-1',
        ]);
        PurchaseTransaction::create([
            'store_id' => $store->id,
            'purchase_id' => $purchase->id,
            'contact_id' => $vendor->id,
            'transaction_date' => '2026-12-05',
            'amount' => 100,
            'payment_method' => 'Card',
            'transaction_type' => 'sale',
        ]);
        PurchaseTransaction::create([
            'store_id' => $store->id,
            'purchase_id' => null,
            'contact_id' => $vendor->id,
            'transaction_date' => '2026-12-06',
            'amount' => -50,
            'payment_method' => 'Account Balance',
            'transaction_type' => 'account',
        ]);

        $props = $this->actingAs($admin)
            ->get('/reports/'.$vendor->id.'/vendor?start_date=2027-01-01&end_date=2027-01-31')
            ->assertOk()
            ->viewData('page')['props'];

        $summary = $props['summary'];
        $this->assertEqualsWithDelta(550, $summary['opening_debit'], 0.001);
        $this->assertEqualsWithDelta(100, $summary['opening_credit'], 0.001);
        $this->assertEqualsWithDelta(450, $summary['opening_balance'], 0.001);
        $this->assertEqualsWithDelta(0, $summary['period_debit'], 0.001);
        $this->assertEqualsWithDelta(0, $summary['period_credit'], 0.001);
        $this->assertEqualsWithDelta(450, $summary['closing_balance'], 0.001);
        $this->assertEqualsWithDelta(-450, $summary['contact_balance'], 0.001);
    }
}

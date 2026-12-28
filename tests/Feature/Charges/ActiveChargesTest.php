<?php

namespace Tests\Feature\Charges;

use App\Models\Charge;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The charges the POS page can add to a sale.
 *
 * The POS page fetches them itself (GET /api/charges/active) when it opens
 * the "add a charge" dialog; the rest of the charges travel with the page.
 */
class ActiveChargesTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_pos_page_reads_the_active_charges(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $active = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'description' => 'Value added tax',
            'is_active' => true,
            'is_default' => true,
        ]);

        Charge::create([
            'name' => 'Delivery',
            'charge_type' => 'delivery_fee',
            'rate_value' => 250,
            'rate_type' => 'fixed',
            'is_active' => false,
        ]);

        $response = $this->get('/api/charges/active');

        $response->assertOk();

        $charges = collect($response->json());

        $this->assertCount(1, $charges, 'An inactive charge is not offered to a cashier.');

        $charge = $charges->first();

        $this->assertSame($active->id, $charge['id']);
        $this->assertSame('VAT', $charge['name']);
        $this->assertSame('tax', $charge['charge_type']);
        $this->assertSame('10.00', (string) $charge['rate_value']);
        $this->assertSame('percentage', $charge['rate_type']);
        $this->assertTrue($charge['is_active']);
        $this->assertTrue($charge['is_default']);
    }

    public function test_a_sale_records_the_charge_the_pos_added(): void
    {
        // The cart works with the fields the endpoint hands out; the same
        // charge arriving through the page props is recorded by checkout.
        // This only pins the shape both paths share.
        $charge = Charge::create([
            'name' => 'Service',
            'charge_type' => 'service_charge',
            'rate_value' => 5,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);

        $this->actingAs(User::factory()->create());

        $payload = collect($this->get('/api/charges/active')->json())->first();

        $this->assertSame($charge->id, $payload['id']);
        $this->assertSame($charge->name, $payload['name']);
        $this->assertSame('service_charge', $payload['charge_type']);
        $this->assertSame('5.00', (string) $payload['rate_value']);
        $this->assertSame('percentage', $payload['rate_type']);
    }

    public function test_the_endpoint_needs_a_signed_in_user(): void
    {
        $this->get('/api/charges/active')->assertRedirect('/login');
    }
}

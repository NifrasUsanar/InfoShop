<?php

namespace Tests\Feature\Contact;

use App\Models\Contact;
use App\Models\Store;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The balance strip above the contacts list.
 *
 * It must be the total of everything the search matches, not only the rows
 * of the current page.
 */
class ContactBalanceTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $store = Store::create([
            'name' => 'Main Store',
            'address' => 'Somewhere',
            'contact_number' => '0000',
            'sale_prefix' => 'MS',
            'current_sale_number' => 0,
        ]);

        $this->admin = User::factory()->create([
            'user_name' => 'admin'.uniqid(),
            'user_role' => 'admin',
            'store_id' => $store->id,
        ]);

        // Id 1 is the walk-in customer; the list leaves it out.
        Contact::create(['name' => 'Walk-in', 'type' => 'customer', 'balance' => 0]);
    }

    private function contact(string $type, string $name, float $balance): Contact
    {
        return Contact::create(['name' => $name, 'type' => $type, 'balance' => $balance]);
    }

    public function test_the_customer_total_covers_the_whole_filtered_set_not_the_page(): void
    {
        $this->contact('customer', 'John Silva', -3140);
        $this->contact('customer', 'Mary Fernando', -3370);
        $this->contact('customer', 'Nilufar Rashid', 1200);
        $this->contact('vendor', 'Tech Supplies Co', -15000);

        // One row per page: the total must still add up all three customers.
        $response = $this->actingAs($this->admin)->get('/customers?per_page=1');

        $response->assertStatus(200);
        $props = $response->viewData('page')['props'];

        $this->assertCount(1, $props['contacts']['data']);
        $this->assertEqualsWithDelta(-3140 - 3370 + 1200, $props['total_balance'], 0.001);
    }

    public function test_the_total_follows_the_search(): void
    {
        $this->contact('customer', 'John Silva', -3140);
        $this->contact('customer', 'Mary Fernando', -3370);

        $response = $this->actingAs($this->admin)->get('/customers?search_query=John');

        $response->assertStatus(200);
        $props = $response->viewData('page')['props'];

        $this->assertCount(1, $props['contacts']['data']);
        $this->assertEqualsWithDelta(-3140, $props['total_balance'], 0.001);
    }

    public function test_the_vendor_total_lists_only_vendors(): void
    {
        $this->contact('customer', 'John Silva', -3140);
        $this->contact('vendor', 'Tech Supplies Co', -15000);
        $this->contact('vendor', 'Fresh Foods Ltd', -8500);

        $response = $this->actingAs($this->admin)->get('/vendors');

        $response->assertStatus(200);
        $props = $response->viewData('page')['props'];

        $this->assertCount(2, $props['contacts']['data']);
        $this->assertEqualsWithDelta(-23500, $props['total_balance'], 0.001);
    }
}

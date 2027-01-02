<?php

namespace Tests\Feature\Charges;

use App\Enums\ChargeKind;
use App\Enums\RateType;
use App\Models\Charge;
use App\Models\User;
use Database\Seeders\ChargeSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ChargeEnumConfigTest extends TestCase
{
    use RefreshDatabase;

    public function test_enums_and_config_are_the_source_of_truth(): void
    {
        $this->assertSame(ChargeKind::values(), array_column(ChargeKind::options(), 'value'));
        $this->assertSame(RateType::values(), array_column(RateType::options(), 'value'));

        $defaults = config('charges.defaults');

        $this->assertNotEmpty($defaults);

        foreach ($defaults as $default) {
            $this->assertContains($default['charge_type'], ChargeKind::values());
            $this->assertContains($default['rate_type'], RateType::values());
        }

        $this->seed(ChargeSeeder::class);

        $this->assertSame(count($defaults), Charge::count());
        foreach ($defaults as $default) {
            $this->assertDatabaseHas('charges', [
                'name' => $default['name'],
                'charge_type' => $default['charge_type'],
                'rate_type' => $default['rate_type'],
            ]);
        }
    }

    public function test_charge_validation_uses_the_enum_values(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        $this->post('/charges', [
            'name' => 'Bad Type',
            'charge_type' => 'not-a-kind',
            'rate_value' => 5,
            'rate_type' => 'percentage',
        ])->assertSessionHasErrors('charge_type');

        $this->post('/charges', [
            'name' => 'Bad Rate',
            'charge_type' => ChargeKind::Tax->value,
            'rate_value' => 5,
            'rate_type' => 'not-a-rate',
        ])->assertSessionHasErrors('rate_type');

        $this->post('/charges', [
            'name' => 'Good Tax',
            'charge_type' => ChargeKind::Tax->value,
            'rate_value' => 5,
            'rate_type' => RateType::Percentage->value,
        ])->assertRedirect('/charges');

        $this->assertDatabaseHas('charges', [
            'name' => 'Good Tax',
            'charge_type' => ChargeKind::Tax->value,
            'rate_type' => RateType::Percentage->value,
        ]);
    }

    public function test_charges_page_receives_enum_options(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get('/charges')
            ->assertStatus(200)
            ->assertInertia(fn ($page) => $page
                ->component('Charges/Index')
                ->has('chargeTypes', count(ChargeKind::cases()))
                ->where('chargeTypes.0.value', ChargeKind::Tax->value)
                ->where('chargeTypes.0.label', ChargeKind::Tax->label())
                ->has('rateTypes', count(RateType::cases()))
                ->where('rateTypes.0.value', RateType::Percentage->value)
            );
    }
}

<?php

namespace Tests\Feature\Charges;

use App\Models\Charge;
use App\Services\SaleAdjustmentCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SaleAdjustmentCalculatorFeatureTest extends TestCase
{
    use RefreshDatabase;

    public function test_local_sales_use_the_configured_charge_values(): void
    {
        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);

        $result = app(SaleAdjustmentCalculator::class)->normalSaleRows([
            [
                'id' => $vat->id,
                'name' => 'VAT',
                'charge_type' => 'tax',
                'rate_value' => 99,
                'rate_type' => 'percentage',
            ],
        ], 100, false);

        $this->assertSame(10.0, $result['total']);
        $this->assertSame($vat->id, $result['rows'][0]['charge_id']);
        $this->assertSame(10.0, $result['rows'][0]['rate_value']);
        $this->assertSame(100.0, $result['rows'][0]['base_amount']);
        $this->assertSame(10.0, $result['rows'][0]['amount']);
    }

    public function test_counter_push_resolves_charge_by_name_and_keeps_snapshot_amount(): void
    {
        $vat = Charge::create([
            'name' => 'VAT',
            'charge_type' => 'tax',
            'rate_value' => 10,
            'rate_type' => 'percentage',
            'is_active' => true,
        ]);

        $result = app(SaleAdjustmentCalculator::class)->normalSaleRows([
            [
                'id' => 999,
                'charge_id' => 999,
                'kind' => 'tax',
                'name' => 'VAT',
                'description' => 'VAT',
                'rate_value' => 12,
                'rate_type' => 'percentage',
                'base_amount' => 100,
                'amount' => 12.34,
                'sort_order' => 4,
            ],
        ], 100, true);

        $row = $result['rows'][0];

        $this->assertSame(12.34, $result['total']);
        $this->assertSame($vat->id, $row['charge_id']);
        $this->assertSame('VAT', $row['name']);
        $this->assertSame(12.0, $row['rate_value']);
        $this->assertSame(12.34, $row['amount']);
        $this->assertSame(100.0, $row['base_amount']);
        $this->assertSame(4, $row['sort_order']);
    }
}

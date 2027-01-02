<?php

namespace Tests\Unit;

use App\Enums\RateType;
use App\Services\SaleAdjustmentCalculator;
use PHPUnit\Framework\TestCase;

class SaleAdjustmentCalculatorTest extends TestCase
{
    public function test_percentage_fixed_and_snapshot_amounts(): void
    {
        $calculator = new SaleAdjustmentCalculator();

        $this->assertSame(3.33, $calculator->calculateAmount(RateType::Percentage->value, 10, 33.33));
        $this->assertSame(50.0, $calculator->calculateAmount(RateType::Fixed->value, 50, 999));
        $this->assertSame(
            12.35,
            $calculator->calculateAmount(RateType::Percentage->value, 10, 100, 12.345, true),
            'A counter snapshot amount wins over local recalculation.'
        );
    }

    public function test_held_cart_totals_include_discount_and_charges(): void
    {
        $calculator = new SaleAdjustmentCalculator();

        $totals = $calculator->heldCartTotals([
            [
                'quantity' => 2,
                'price' => 100,
                'discount' => 5,
                'flat_discount' => 10,
            ],
        ], 10, [
            ['rate_type' => RateType::Percentage->value, 'rate_value' => 10],
            ['rate_type' => RateType::Fixed->value, 'rate_value' => 5],
        ]);

        // (100 - 5) * 2 - 10 = 180; discount 10 -> base 170;
        // VAT 10% = 17; fixed fee 5; total = 180 - 10 + 22 = 192.
        $this->assertSame(180.0, $totals['product_total']);
        $this->assertSame(2.0, $totals['item_count']);
        $this->assertSame(22.0, $totals['charge_total']);
        $this->assertSame(192.0, $totals['total']);
    }
}

<?php

namespace App\Support\Charges;

use App\Enums\ChargeKind;
use App\Enums\RateType;
use App\Models\SaleAdjustment;

final class SaleAdjustmentPresenter
{
    /**
     * The stored sale adjustment shape used by receipts and sale APIs.
     *
     * @return array<string, mixed>
     */
    public static function forSale(SaleAdjustment $adjustment): array
    {
        return [
            'id' => $adjustment->id,
            'charge_id' => $adjustment->charge_id,
            'parent_adjustment_id' => $adjustment->parent_adjustment_id,
            'kind' => $adjustment->kind,
            'name' => $adjustment->name,
            'description' => $adjustment->description ?: $adjustment->name,
            'rate_type' => $adjustment->rate_type,
            'rate_value' => (float) ($adjustment->rate_value ?? 0),
            'base_amount' => (float) ($adjustment->base_amount ?? 0),
            'amount' => (float) $adjustment->amount,
            'is_taxable' => (bool) $adjustment->is_taxable,
            'is_tax_inclusive' => (bool) $adjustment->is_tax_inclusive,
            'sort_order' => (int) $adjustment->sort_order,
            'notes' => $adjustment->notes,
        ];
    }

    /**
     * The shape the POS cart uses when loading a sale for edit or return.
     *
     * @return array<string, mixed>
     */
    public static function asDefaultCharge(SaleAdjustment $adjustment): array
    {
        return [
            'id' => $adjustment->charge_id ?? $adjustment->id,
            'name' => $adjustment->name,
            'charge_type' => $adjustment->kind ?: ChargeKind::Custom->value,
            'rate_value' => (float) ($adjustment->rate_value ?? 0),
            'rate_type' => $adjustment->rate_type ?? RateType::Fixed->value,
            'is_active' => true,
            'amount' => (float) $adjustment->amount,
        ];
    }

    /**
     * The modern counter-to-master sale push shape.
     *
     * @return array<string, mixed>
     */
    public static function forCounterPush(SaleAdjustment $adjustment): array
    {
        return [
            'id' => $adjustment->charge_id,
            'charge_id' => $adjustment->charge_id,
            'kind' => $adjustment->kind,
            'name' => $adjustment->name,
            'description' => $adjustment->description,
            'charge_type' => $adjustment->kind,
            'rate_value' => (float) ($adjustment->rate_value ?? 0),
            'rate_type' => $adjustment->rate_type,
            'base_amount' => (float) ($adjustment->base_amount ?? 0),
            'amount' => (float) $adjustment->amount,
            'is_taxable' => (bool) $adjustment->is_taxable,
            'is_tax_inclusive' => (bool) $adjustment->is_tax_inclusive,
            'sort_order' => (int) $adjustment->sort_order,
            'notes' => $adjustment->notes,
        ];
    }

    /**
     * The legacy charges array older masters still read.
     *
     * @return array<string, mixed>
     */
    public static function legacyChargeForCounterPush(SaleAdjustment $adjustment): array
    {
        return [
            'id' => $adjustment->charge_id,
            'name' => $adjustment->name,
            'charge_type' => $adjustment->kind,
            'rate_value' => (float) ($adjustment->rate_value ?? 0),
            'rate_type' => $adjustment->rate_type,
        ];
    }

    /**
     * The charge row shape the receipt email template renders.
     *
     * @param  array<string, mixed>  $adjustment
     * @return array<string, mixed>
     */
    public static function forEmail(array $adjustment): array
    {
        return [
            'description' => $adjustment['name'] ?? ($adjustment['description'] ?? 'Charge'),
            'kind' => $adjustment['kind'] ?? ChargeKind::Custom->value,
            'rate_type' => $adjustment['rate_type'] ?? RateType::Fixed->value,
            'rate_value' => (float) ($adjustment['rate_value'] ?? 0),
            'amount' => (float) ($adjustment['amount'] ?? 0),
        ];
    }
}

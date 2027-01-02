<?php

namespace App\Services;

use App\Enums\ChargeKind;
use App\Enums\RateType;
use App\Models\Charge;
use App\Models\Sale;
use App\Models\SaleItem;

/**
 * Works out taxes and fees for sales, returns and held carts.
 *
 * Keeping the arithmetic in one place means checkout, held carts and returns
 * cannot drift from each other.
 */
class SaleAdjustmentCalculator
{
    public function calculateAmount(
        ?string $rateType,
        float $rateValue,
        float $baseAmount,
        ?float $snapshotAmount = null,
        bool $useSnapshot = false
    ): float {
        if ($useSnapshot && $snapshotAmount !== null) {
            return round($snapshotAmount, 2);
        }

        if ($rateType === RateType::Percentage->value) {
            return round(($baseAmount * $rateValue) / 100, 2);
        }

        return round($rateValue, 2);
    }

    /**
     * Build the sale_adjustments rows for a normal sale.
     *
     * @param  array<int, mixed>  $rows
     * @return array{rows: array<int, array<string, mixed>>, total: float}
     */
    public function normalSaleRows(array $rows, float $chargeBaseAmount, bool $fromSync): array
    {
        $adjustmentRows = [];
        $total = 0.0;
        $sortOrder = 0;

        foreach ($rows as $row) {
            if (! is_array($row)) {
                continue;
            }

            $rowKind = $row['kind'] ?? $row['charge_type'] ?? ChargeKind::Custom->value;
            $rowName = $row['name'] ?? $row['description'] ?? 'Charge';
            $rowRateType = $row['rate_type'] ?? RateType::Fixed->value;
            $rowRateValue = (float) ($row['rate_value'] ?? 0);
            $rowChargeId = $row['charge_id'] ?? $row['id'] ?? null;

            // Match the configured charge on this installation. A counter
            // resolves by name first because its local id can differ from the
            // master's; local sales resolve by id.
            $masterCharge = null;

            if ($fromSync && $rowName) {
                $masterCharge = Charge::where('name', $rowName)->first();
            }

            if (! $masterCharge && is_numeric($rowChargeId)) {
                $masterCharge = Charge::find((int) $rowChargeId);
            }

            if (! $masterCharge && $rowName) {
                $masterCharge = Charge::where('name', $rowName)->first();
            }

            $kind = $rowKind;
            $name = $rowName;
            $rateType = $rowRateType;
            $rateValue = $rowRateValue;

            if (! $fromSync && $masterCharge) {
                $kind = $masterCharge->charge_type ?: $rowKind;
                $name = $masterCharge->name ?: $rowName;
                $rateType = $masterCharge->rate_type ?: $rowRateType;
                $rateValue = (float) $masterCharge->rate_value;
            }

            $hasSnapshotAmount = $fromSync
                && array_key_exists('amount', $row)
                && $row['amount'] !== null
                && $row['amount'] !== '';

            $amount = $this->calculateAmount(
                $rateType,
                $rateValue,
                $chargeBaseAmount,
                $hasSnapshotAmount ? (float) $row['amount'] : null,
                $hasSnapshotAmount
            );

            $baseAmount = $hasSnapshotAmount
                && array_key_exists('base_amount', $row)
                && $row['base_amount'] !== null
                ? (float) $row['base_amount']
                : $chargeBaseAmount;

            $metaData = $this->normalizeMetaData($row['meta_data'] ?? null);

            $total += $amount;

            $adjustmentRows[] = [
                'charge_id' => $masterCharge?->id,
                'parent_adjustment_id' => null,
                'kind' => $kind ?: ChargeKind::Custom->value,
                'name' => $name ?: 'Charge',
                'description' => $row['description'] ?? $name,
                'rate_type' => $rateType,
                'rate_value' => $rateValue,
                'base_amount' => round($baseAmount, 2),
                'amount' => $amount,
                'is_taxable' => (bool) ($row['is_taxable'] ?? false),
                'is_tax_inclusive' => (bool) ($row['is_tax_inclusive'] ?? false),
                'sort_order' => (int) ($row['sort_order'] ?? $sortOrder),
                'notes' => $row['notes'] ?? null,
                'meta_data' => $metaData,
            ];

            $sortOrder++;
        }

        return [
            'rows' => $adjustmentRows,
            'total' => round($total, 2),
        ];
    }

    /**
     * The merchandise quantity of the original sale, used to proportionally
     * reverse fixed and percentage adjustments on a return.
     */
    public function originalQuantity(Sale $sale): float
    {
        $originalProducts = SaleItem::where('sale_id', $sale->id)
            ->where(function ($query) {
                $query->where('item_type', '!=', 'charge')
                    ->orWhereNull('item_type');
            })
            ->whereNotNull('product_id')
            ->get();

        return abs((float) $originalProducts->sum('quantity'));
    }

    /**
     * Build the negative reversal rows for a return.
     *
     * @return array{rows: array<int, array<string, mixed>>, proportion: float, total: float}
     */
    public function returnRows(Sale $originalSale, float $returnedQuantity, float $chargeBaseAmount): array
    {
        $originalQuantity = $this->originalQuantity($originalSale);
        $proportion = $originalQuantity > 0
            ? min(1, abs($returnedQuantity) / $originalQuantity)
            : 0;

        if ($proportion <= 0) {
            return ['rows' => [], 'proportion' => 0.0, 'total' => 0.0];
        }

        $originalAdjustments = $originalSale->adjustments()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get();

        $rows = [];
        $total = 0.0;

        foreach ($originalAdjustments as $originalAdjustment) {
            $reversalAmount = round(-1 * (float) $originalAdjustment->amount * $proportion, 2);

            if (abs($reversalAmount) < 0.005) {
                continue;
            }

            $total += $reversalAmount;

            $rows[] = [
                'charge_id' => $originalAdjustment->charge_id,
                'parent_adjustment_id' => $originalAdjustment->id,
                'kind' => $originalAdjustment->kind,
                'name' => $originalAdjustment->name.' (Reversal)',
                'description' => ($originalAdjustment->description ?: $originalAdjustment->name).' (Reversal)',
                'rate_type' => $originalAdjustment->rate_type,
                'rate_value' => $originalAdjustment->rate_value,
                'base_amount' => round($chargeBaseAmount, 2),
                'amount' => $reversalAmount,
                'is_taxable' => (bool) $originalAdjustment->is_taxable,
                'is_tax_inclusive' => (bool) $originalAdjustment->is_tax_inclusive,
                'sort_order' => $originalAdjustment->sort_order,
                'notes' => 'Proportional reversal: '.round($proportion * 100, 2).'% of original',
            ];
        }

        return [
            'rows' => $rows,
            'proportion' => $proportion,
            'total' => round($total, 2),
        ];
    }

    /**
     * Totals for a held cart: merchandise, discount and charges.
     *
     * @param  array<int, mixed>  $items
     * @param  array<int, mixed>  $charges
     * @return array{product_total: float, item_count: float, charge_total: float, total: float}
     */
    public function heldCartTotals(array $items, float $discount, array $charges): array
    {
        $productTotal = 0.0;
        $count = 0.0;

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $quantity = (float) ($item['quantity'] ?? 0);
            $price = (float) ($item['price'] ?? 0);
            $itemDiscount = (float) ($item['discount'] ?? 0);
            $flatDiscount = (float) ($item['flat_discount'] ?? 0);
            $productTotal += (($price - $itemDiscount) * $quantity) - $flatDiscount;
            $count += $quantity;
        }

        $chargeBase = max(abs($productTotal) - $discount, 0);
        $chargeTotal = 0.0;

        foreach ($charges as $charge) {
            if (! is_array($charge)) {
                continue;
            }

            $chargeTotal += $this->calculateAmount(
                $charge['rate_type'] ?? RateType::Fixed->value,
                (float) ($charge['rate_value'] ?? 0),
                $chargeBase
            );
        }

        $chargeTotal = round($chargeTotal, 2);

        return [
            'product_total' => round($productTotal, 2),
            'item_count' => $count,
            'charge_total' => $chargeTotal,
            'total' => round($productTotal - $discount + $chargeTotal, 2),
        ];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function normalizeMetaData(mixed $metaData): ?array
    {
        if (is_string($metaData)) {
            $decoded = json_decode($metaData, true);

            return is_array($decoded) ? $decoded : null;
        }

        return is_array($metaData) ? $metaData : null;
    }
}

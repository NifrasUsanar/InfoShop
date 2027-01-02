<?php

namespace App\Support\Charges;

use App\Models\Charge;

final class ChargePresenter
{
    /**
     * The shape the POS page and charges screen use for a configured charge.
     *
     * @return array<string, mixed>
     */
    public static function configured(Charge $charge): array
    {
        return [
            'id' => $charge->id,
            'name' => $charge->name,
            'charge_type' => $charge->charge_type,
            'rate_value' => $charge->rate_value,
            'rate_type' => $charge->rate_type,
            'description' => $charge->description,
            'is_active' => (bool) $charge->is_active,
            'is_default' => (bool) $charge->is_default,
        ];
    }

    /**
     * The shape the sync API serves to counters and mobile clients.
     *
     * @return array<string, mixed>
     */
    public static function sync(Charge $charge): array
    {
        return [
            'id' => $charge->id,
            'name' => $charge->name,
            'charge_type' => $charge->charge_type,
            'rate_value' => (float) $charge->rate_value,
            'rate_type' => $charge->rate_type,
            'description' => $charge->description,
            'is_active' => (bool) $charge->is_active,
            'is_default' => (bool) $charge->is_default,
            'updated_at' => $charge->updated_at?->toIso8601String(),
        ];
    }
}

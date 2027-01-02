<?php

use App\Enums\ChargeKind;
use App\Enums\RateType;

return [
    /*
    |--------------------------------------------------------------------------
    | Default charges
    |--------------------------------------------------------------------------
    |
    | The charges a fresh installation seeds. The values live here so the
    | seeder, validation and UI all read the same definitions.
    |
    */
    'defaults' => [
        [
            'name' => 'VAT',
            'charge_type' => ChargeKind::Tax->value,
            'rate_value' => 10.00,
            'rate_type' => RateType::Percentage->value,
            'description' => 'Value Added Tax (10%)',
            'is_active' => true,
            'is_default' => true,
        ],
        [
            'name' => 'Service Charge',
            'charge_type' => ChargeKind::ServiceCharge->value,
            'rate_value' => 5.00,
            'rate_type' => RateType::Percentage->value,
            'description' => 'Service charge (5%)',
            'is_active' => true,
            'is_default' => false,
        ],
        [
            'name' => 'Delivery Fee',
            'charge_type' => ChargeKind::DeliveryFee->value,
            'rate_value' => 300.00,
            'rate_type' => RateType::Fixed->value,
            'description' => 'Standard delivery fee',
            'is_active' => true,
            'is_default' => false,
        ],
    ],
];

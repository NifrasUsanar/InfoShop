<?php

namespace App\Enums;

enum ChargeKind: string
{
    case Tax = 'tax';
    case ServiceCharge = 'service_charge';
    case DeliveryFee = 'delivery_fee';
    case Discount = 'discount';
    case Gratuity = 'gratuity';
    case Rounding = 'rounding';
    case Custom = 'custom';

    public function label(): string
    {
        return match ($this) {
            self::Tax => 'Tax',
            self::ServiceCharge => 'Service charge',
            self::DeliveryFee => 'Delivery fee',
            self::Discount => 'Discount',
            self::Gratuity => 'Gratuity',
            self::Rounding => 'Rounding',
            self::Custom => 'Custom',
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $kind) => $kind->value, self::cases());
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $kind) => ['value' => $kind->value, 'label' => $kind->label()],
            self::cases()
        );
    }
}

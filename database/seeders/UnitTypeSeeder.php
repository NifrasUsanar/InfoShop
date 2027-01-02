<?php

namespace Database\Seeders;

use App\Models\UnitType;
use Illuminate\Database\Seeder;

class UnitTypeSeeder extends Seeder
{
    public function run(): void
    {
        $defaults = [
            ['code' => 'PC', 'name' => 'Piece', 'allow_decimal' => false, 'sort_order' => 10],
            ['code' => 'KG', 'name' => 'Kilogram', 'allow_decimal' => true, 'sort_order' => 20],
            ['code' => 'G', 'name' => 'Gram', 'allow_decimal' => true, 'sort_order' => 30],
            ['code' => 'Meter', 'name' => 'Meter', 'allow_decimal' => true, 'sort_order' => 40],
            ['code' => 'CM', 'name' => 'Centimeter', 'allow_decimal' => true, 'sort_order' => 50],
            ['code' => 'L', 'name' => 'Liter', 'allow_decimal' => true, 'sort_order' => 60],
            ['code' => 'ML', 'name' => 'Milliliter', 'allow_decimal' => true, 'sort_order' => 70],
            ['code' => 'Box', 'name' => 'Box', 'allow_decimal' => false, 'sort_order' => 80],
            ['code' => 'Pack', 'name' => 'Pack', 'allow_decimal' => false, 'sort_order' => 90],
            ['code' => 'Dozen', 'name' => 'Dozen', 'allow_decimal' => false, 'sort_order' => 100],
        ];

        foreach ($defaults as $unit) {
            UnitType::firstOrCreate(
                ['code' => $unit['code']],
                [
                    'name' => $unit['name'],
                    'allow_decimal' => $unit['allow_decimal'],
                    'is_active' => true,
                    'sort_order' => $unit['sort_order'],
                ]
            );
        }
    }
}

<?php

namespace Database\Seeders;

use App\Models\Charge;
use Illuminate\Database\Seeder;

class ChargeSeeder extends Seeder
{
    public function run(): void
    {
        foreach (config('charges.defaults', []) as $charge) {
            Charge::firstOrCreate(
                ['name' => $charge['name']],
                $charge
            );
        }
    }
}

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const DEFAULTS = [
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

    private const ALIASES = [
        'pc' => 'PC',
        'pcs' => 'PC',
        'piece' => 'PC',
        'pieces' => 'PC',
        'kg' => 'KG',
        'kgs' => 'KG',
        'kilogram' => 'KG',
        'g' => 'G',
        'gram' => 'G',
        'grams' => 'G',
        'meter' => 'Meter',
        'meters' => 'Meter',
        'm' => 'Meter',
        'mtr' => 'Meter',
        'cm' => 'CM',
        'centimeter' => 'CM',
        'l' => 'L',
        'liter' => 'L',
        'litre' => 'L',
        'ml' => 'ML',
        'milliliter' => 'ML',
        'millilitre' => 'ML',
        'box' => 'Box',
        'pack' => 'Pack',
        'dozen' => 'Dozen',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('unit_types')) {
            Schema::create('unit_types', function (Blueprint $table) {
                $table->id();
                $table->string('name', 100);
                $table->string('code', 10)->unique();
                $table->boolean('allow_decimal')->default(false);
                $table->boolean('is_active')->default(true);
                $table->integer('sort_order')->default(0);
                $table->timestamps();
            });
        }

        $now = now();
        foreach (self::DEFAULTS as $unit) {
            if (! DB::table('unit_types')->where('code', $unit['code'])->exists()) {
                DB::table('unit_types')->insert(array_merge($unit, [
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]));
            }
        }

        if (! Schema::hasColumn('products', 'unit_type_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->unsignedBigInteger('unit_type_id')->nullable()->index();
            });
        }

        if (! Schema::hasColumn('inventory_items', 'unit_type_id')) {
            Schema::table('inventory_items', function (Blueprint $table) {
                $table->unsignedBigInteger('unit_type_id')->nullable()->index();
            });
        }

        $this->backfill('products', 'unit');
        $this->backfill('inventory_items', 'unit_type');
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'unit_type_id')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('unit_type_id');
            });
        }

        if (Schema::hasColumn('inventory_items', 'unit_type_id')) {
            Schema::table('inventory_items', function (Blueprint $table) {
                $table->dropColumn('unit_type_id');
            });
        }

        Schema::dropIfExists('unit_types');
    }

    private function backfill(string $table, string $column): void
    {
        $cache = [];
        $now = now();
        $sort = 200;

        DB::table($table)->orderBy('id')->chunkById(500, function ($rows) use ($table, $column, &$cache, &$sort, $now) {
            foreach ($rows as $row) {
                $raw = trim((string) ($row->{$column} ?? ''));
                if ($raw === '') {
                    continue;
                }

                $key = mb_strtolower($raw);
                if (! isset($cache[$key])) {
                    $code = self::ALIASES[$key] ?? null;

                    if (! $code) {
                        $base = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $raw));
                        $base = substr($base, 0, 10) ?: 'UNIT';
                        $code = $base;
                        $suffix = 2;
                        while (DB::table('unit_types')->where('code', $code)->exists()) {
                            $tail = (string) $suffix++;
                            $code = substr($base, 0, 10 - strlen($tail)) . $tail;
                        }

                        DB::table('unit_types')->insert([
                            'name' => mb_substr($raw, 0, 100),
                            'code' => $code,
                            'allow_decimal' => false,
                            'is_active' => true,
                            'sort_order' => $sort += 10,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ]);
                    }

                    $unit = DB::table('unit_types')->where('code', $code)->first();
                    $cache[$key] = $unit->id;
                }

                $unitId = $cache[$key];
                $unit = DB::table('unit_types')->where('id', $unitId)->first();

                DB::table($table)->where('id', $row->id)->update([
                    'unit_type_id' => $unitId,
                    $column => $unit->code,
                ]);
            }
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('held_carts')) {
            return;
        }

        $addCharges = ! Schema::hasColumn('held_carts', 'charges');
        $addDiscount = ! Schema::hasColumn('held_carts', 'discount');

        if ($addCharges || $addDiscount) {
            Schema::table('held_carts', function (Blueprint $table) use ($addCharges, $addDiscount) {
                if ($addCharges) {
                    $table->longText('charges')->nullable();
                }

                if ($addDiscount) {
                    $table->decimal('discount', 15, 2)->default(0);
                }
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('held_carts')) {
            return;
        }

        $columns = array_values(array_filter(
            ['charges', 'discount'],
            fn ($column) => Schema::hasColumn('held_carts', $column)
        ));

        if ($columns !== []) {
            Schema::table('held_carts', function (Blueprint $table) use ($columns) {
                $table->dropColumn($columns);
            });
        }
    }
};

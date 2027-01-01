<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->decimal('loyalty_points_redeemed', 15, 2)->default(0)->after('discount');
            $table->decimal('loyalty_discount', 15, 2)->default(0)->after('loyalty_points_redeemed');
            $table->decimal('loyalty_points_earned', 15, 2)->default(0)->after('loyalty_discount');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['loyalty_points_redeemed', 'loyalty_discount', 'loyalty_points_earned']);
        });
    }
};

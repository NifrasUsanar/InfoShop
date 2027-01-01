<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('loyalty_point_transactions', function (Blueprint $table) {
            $table->string('sync_id', 64)->nullable()->unique()->after('reference_id');
            $table->timestamp('synced_at')->nullable()->index()->after('sync_id');
        });
    }

    public function down(): void
    {
        Schema::table('loyalty_point_transactions', function (Blueprint $table) {
            $table->dropColumn(['sync_id', 'synced_at']);
        });
    }
};

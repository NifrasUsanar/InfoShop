<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gives the cash logs of a counter the same sync treatment the sales have.
 *
 * A counter that cannot reach the master keeps taking cash in and out. Those
 * movements are written down locally with a sync id of their own and pushed
 * to the master later; the master keeps the sync id, so a retried push never
 * books the same movement twice.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('cash_logs', function (Blueprint $table) {
            $table->string('sync_id', 64)->nullable()->index();
            $table->timestamp('synced_at')->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('cash_logs', function (Blueprint $table) {
            $table->dropColumn(['sync_id', 'synced_at']);
        });
    }
};

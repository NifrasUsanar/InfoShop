<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lets a sale say where it stands with the master.
 *
 * A sale the counter made is `pending` until the master has taken it, `synced`
 * afterwards, and `failed` when the master refused it - with the reason in
 * `sync_error`, so the sync page can say what went wrong instead of only
 * that something did.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->string('sync_state', 20)->nullable()->after('synced_at')->index();
            $table->text('sync_error')->nullable()->after('sync_state');
            $table->unsignedSmallInteger('sync_attempts')->default(0)->after('sync_error');
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn(['sync_state', 'sync_error', 'sync_attempts']);
        });
    }
};

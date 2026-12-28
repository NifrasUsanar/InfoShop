<?php

use App\Models\Sale;
use Illuminate\Database\Migrations\Migration;

/**
 * Tells the sales that were made before the column existed where they stand.
 *
 * A sale the counter made carries a `sync_id`; the master stamps the day it
 * took the sale on `synced_at`. Between the two the sale is still on its way
 * up, and after it the master has it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Sale::query()
            ->whereNotNull('sync_id')
            ->whereNull('synced_at')
            ->whereNull('sync_state')
            ->update(['sync_state' => 'pending']);

        Sale::query()
            ->whereNotNull('synced_at')
            ->whereNull('sync_state')
            ->update(['sync_state' => 'synced']);
    }

    public function down(): void
    {
        // The column is only a note about the past; putting it back to
        // nothing loses nothing.
    }
};

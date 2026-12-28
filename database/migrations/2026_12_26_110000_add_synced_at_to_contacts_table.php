<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Gives a contact the same bookkeeping a sale already has.
     *
     * A sale carries the moment the master confirmed it, so a sale without
     * that moment is still waiting to go up. A contact needs the same: a
     * customer the counter created or changed is not in the master's books until
     * the master has taken it.
     *
     * Without this column a counter could only ever push a customer once - the
     * master answered, the contact was given the master's id, and every
     * change the counter made to it afterwards was dropped on the floor.
     */
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            // The moment the master confirmed this contact. A contact without
            // it still waits to go up.
            $table->timestamp('synced_at')->nullable()->after('master_id')->index();
        });

        // The contacts a counter already had are in the master's books: they
        // were pushed long ago, or they came down with the master's data.
        // Only the ones the counter made itself and the master has never
        // answered for are still waiting.
        DB::table('contacts')
            ->where(function ($query) {
                $query->whereNull('sync_id')->orWhereNotNull('master_id');
            })
            ->update(['synced_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['synced_at']);
        });
    }
};

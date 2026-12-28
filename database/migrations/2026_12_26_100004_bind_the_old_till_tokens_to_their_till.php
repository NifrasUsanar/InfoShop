<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * The tokens of the counters that registered before the column existed carry
     * the id of their counter in their name: "counter-<client id>".
     *
     * Without this, a counter that is already running would be told that its
     * token belongs to no counter, and it would have to register again.
     */
    public function up(): void
    {
        DB::table('personal_access_tokens')
            ->whereNull('client_id')
            ->where('name', 'like', 'till-%')
            ->update([
                'client_id' => DB::raw("SUBSTRING(name, 6)"),
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // The binding of a token is not taken back: a token that belongs to a
        // counter keeps belonging to it.
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the times of the last contact to the `registers` table.
 *
 * A counter is a register, so the register row is where the master's knowledge
 * about that counter lives: when it was seen last, when it last pulled the
 * shop's data down and when it last pushed its own sales up. The Clients
 * page shows these three, so an administrator can see at a glance which counter
 * has been silent.
 *
 * The times are written by the master only. A counter's own copy keeps its own
 * values - it never travels with the replication.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('registers')) {
            return;
        }

        Schema::table('registers', function (Blueprint $table) {
            $table->timestamp('last_seen_at')->nullable()->after('status');
            $table->timestamp('last_pull_at')->nullable()->after('last_seen_at');
            $table->timestamp('last_push_at')->nullable()->after('last_pull_at');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('registers')) {
            return;
        }

        Schema::table('registers', function (Blueprint $table) {
            $table->dropColumn(['last_seen_at', 'last_pull_at', 'last_push_at']);
        });
    }
};

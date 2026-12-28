<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Adds a `source` to the users.
 *
 * A counter has two kinds of member of staff: the ones the master sent down
 * (source is null) and the local admin - the one who can work on a counter that
 * has not reached its master yet (source is "local"). The replication never
 * overwrites a local row.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->string('source')->nullable()->after('user_role');
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('users')) {
            return;
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('source');
        });
    }
};

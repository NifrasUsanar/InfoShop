<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Creates the `sync_changes` table — the journal of the master.
 *
 * Every row that changes on the master is written down here, so a counter can
 * learn about the change without pulling the whole table again. The journal
 * is keyed by the master's own row id: a pulled row is known by the id the
 * master gave it, so no extra identity column is needed on the tables that
 * are mirrored.
 *
 * The journal id is the watermark of a counter: the counter remembers the last
 * entry it applied and asks for everything after it.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sync_changes')) {
            Schema::create('sync_changes', function (Blueprint $table) {
                $table->id();

                // Which table changed, in the name the sync api uses.
                $table->string('table_name', 100)->index();

                // The row's id in the master - the identity of every pulled row.
                $table->unsignedBigInteger('row_id')->index();

                // 'upsert' or 'delete'.
                $table->string('op', 10);

                // The row as it is now. Empty for a delete.
                $table->json('payload')->nullable();

                $table->timestamp('changed_at')->index();

                // The counter that caused the change, if a counter did.
                $table->string('client_id', 64)->nullable()->index();

                $table->timestamps();
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('sync_changes');
    }
};

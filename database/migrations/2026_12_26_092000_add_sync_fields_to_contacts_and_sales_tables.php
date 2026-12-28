<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            // A counter creates its own customers while the master cannot be
            // reached. The sync id ties such a contact to the copy the
            // master makes of it, so a pushed contact is never created twice.
            $table->string('sync_id', 64)->nullable()->after('public_token')->index();

            // The id the master gave the contact, once it has been pushed.
            $table->unsignedBigInteger('master_id')->nullable()->after('sync_id')->index();
        });

        Schema::table('sales', function (Blueprint $table) {
            // The moment the master confirmed this sale. A sale without it is
            // still waiting to go up.
            $table->timestamp('synced_at')->nullable()->after('sync_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('contacts', function (Blueprint $table) {
            $table->dropColumn(['sync_id', 'master_id']);
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('synced_at');
        });
    }
};

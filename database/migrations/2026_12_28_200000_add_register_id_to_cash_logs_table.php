<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ties a cash movement to the counter/register it belongs to.
 *
 * Sale cash logs could already be traced through the sale's register, but
 * manual entries (deposit, withdrawal, opening/closing cashier) had no
 * register at all. Keeping it on the cash log lets the Daily Cash Report show
 * the counter for every movement.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('cash_logs', 'register_id')) {
            return;
        }

        Schema::table('cash_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('register_id')
                ->nullable()
                ->after('store_id')
                ->index();
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('cash_logs', 'register_id')) {
            return;
        }

        Schema::table('cash_logs', function (Blueprint $table) {
            $table->dropColumn('register_id');
        });
    }
};

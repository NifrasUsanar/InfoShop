<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('shifts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->index();
            $table->unsignedBigInteger('store_id')->index();
            $table->unsignedBigInteger('register_id')->nullable()->index();
            $table->dateTime('opened_at');
            $table->dateTime('closed_at')->nullable();
            $table->decimal('opening_float', 15, 2)->default(0);
            $table->decimal('expected_cash', 15, 2)->nullable();
            $table->decimal('counted_cash', 15, 2)->nullable();
            $table->decimal('variance', 15, 2)->nullable();
            $table->text('closing_note')->nullable();
            $table->string('status', 20)->default('open')->index();
            $table->string('sync_id', 64)->nullable()->unique();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->unsignedBigInteger('shift_id')->nullable()->after('register_id')->index();
        });

        Schema::table('cash_logs', function (Blueprint $table) {
            $table->unsignedBigInteger('shift_id')->nullable()->after('register_id')->index();
        });
    }

    public function down(): void
    {
        Schema::table('cash_logs', function (Blueprint $table) {
            $table->dropColumn('shift_id');
        });

        Schema::table('sales', function (Blueprint $table) {
            $table->dropColumn('shift_id');
        });

        Schema::dropIfExists('shifts');
    }
};

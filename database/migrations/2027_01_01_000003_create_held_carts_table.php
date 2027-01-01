<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('held_carts', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('store_id')->nullable()->index();
            $table->unsignedBigInteger('register_id')->nullable()->index();
            $table->unsignedBigInteger('user_id')->nullable()->index();
            $table->unsignedBigInteger('contact_id')->nullable()->index();
            $table->string('label')->nullable();
            $table->text('note')->nullable();
            $table->longText('items');
            $table->integer('item_count')->default(0);
            $table->decimal('total', 15, 2)->default(0);
            $table->decimal('deposit', 15, 2)->default(0);
            $table->string('status', 20)->default('held')->index();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('resumed_at')->nullable();
            $table->string('sync_id', 64)->nullable()->unique();
            $table->timestamp('synced_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('held_carts');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Binds a token to the counter it belongs to.
 *
 * A token alone says: "I am somebody". The client id says: "I am *this*
 * counter". With both, the master can refuse a token that tries to stand in for
 * another counter, and it can stop a token of a counter that was taken off the
 * books.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->string('client_id', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('personal_access_tokens', function (Blueprint $table) {
            $table->dropColumn('client_id');
        });
    }
};

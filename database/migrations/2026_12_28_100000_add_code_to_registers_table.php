<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the counter code of a register (e.g. "C1" or "01").
 *
 * The invoice number is `{year}/{code}/{serial}`. Existing registers get their
 * old zero-padded register number as the code, so no invoice numbering changes
 * until the shop owner edits a code.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('registers', 'code')) {
            Schema::table('registers', function (Blueprint $table) {
                $table->string('code', 20)->nullable()->after('register_no');
            });
        }

        $registers = DB::table('registers')
            ->where(function ($query) {
                $query->whereNull('code')->orWhere('code', '');
            })
            ->orderBy('register_no')
            ->get(['id', 'register_no']);

        foreach ($registers as $register) {
            DB::table('registers')
                ->where('id', $register->id)
                ->update([
                    'code' => str_pad((string) $register->register_no, 2, '0', STR_PAD_LEFT),
                ]);
        }

        Schema::table('registers', function (Blueprint $table) {
            $table->unique('code');
        });
    }

    public function down(): void
    {
        if (Schema::hasColumn('registers', 'code')) {
            Schema::table('registers', function (Blueprint $table) {
                $table->dropUnique(['code']);
                $table->dropColumn('code');
            });
        }
    }
};

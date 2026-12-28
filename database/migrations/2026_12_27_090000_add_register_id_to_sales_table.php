<?php

use App\Models\Register;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Adds the register a sale was invoiced under to the sale itself.
 *
 * The invoice number already carries the register number
 * (`{year}/{register_no}/{serial}`), but a column is a fact and a string is a
 * guess: a report that asks "which counter made this sale" should not have to
 * take a number apart.
 *
 * The rows that are already there are filled from the invoice numbers they
 * carry. A number that does not name a register here (a counter the master does
 * not know, a number from an old installation) stays empty - the column may
 * be empty, it may never be wrong.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('sales', 'register_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->unsignedBigInteger('register_id')->nullable()->index('sales_register_id_foreign');
            });
        }

        $this->backfill();
    }

    /**
     * Gives every sale the register its invoice number names.
     */
    private function backfill(): void
    {
        if (! Schema::hasTable('registers')) {
            return;
        }

        $registers = DB::table('registers')->pluck('id', 'register_no');

        if ($registers->isEmpty()) {
            return;
        }

        // chunkById walks the rows by id, so a row that is filled in the
        // meantime cannot make the next page skip a row.
        DB::table('sales')
            ->whereNull('register_id')
            ->whereNotNull('invoice_number')
            ->chunkById(500, function ($sales) use ($registers) {
                foreach ($sales as $sale) {
                    $registerNo = Register::registerNoFromInvoiceNumber($sale->invoice_number);

                    if ($registerNo === null) {
                        continue;
                    }

                    $registerId = $registers->get($registerNo);

                    if (! $registerId) {
                        continue;
                    }

                    DB::table('sales')->where('id', $sale->id)->update(['register_id' => $registerId]);
                }
            });
    }

    public function down(): void
    {
        if (Schema::hasColumn('sales', 'register_id')) {
            Schema::table('sales', function (Blueprint $table) {
                $table->dropColumn('register_id');
            });
        }
    }
};

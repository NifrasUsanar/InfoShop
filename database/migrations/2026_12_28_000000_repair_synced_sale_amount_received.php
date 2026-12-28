<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Repairs the amount received of sales pushed by counters.
 *
 * An earlier master added the payment rows to the amount the counter had
 * already worked out (including the change handed back to the customer), so a
 * sale of 242 paid with 300 was booked as 542 received. The counter's own
 * figure is the stored amount minus the payments that were added twice.
 *
 * Only a master repaired its incoming sales; a counter's own sales already
 * carry the right amount and are left alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (config('pos.mode') !== 'master') {
            return;
        }

        $sales = DB::table('sales')
            ->whereNotNull('sync_id')
            ->whereNull('deleted_at')
            ->select('id', 'amount_received')
            ->get();

        foreach ($sales as $sale) {
            $payments = (float) DB::table('transactions')
                ->where('sales_id', $sale->id)
                ->where('payment_method', '!=', 'Credit')
                ->sum('amount');

            $received = (float) $sale->amount_received;

            // When the request carried no figure, the master stored exactly
            // the sum of the payments - that row is already right.
            if (abs($received - $payments) < 0.0001) {
                continue;
            }

            DB::table('sales')
                ->where('id', $sale->id)
                ->update(['amount_received' => $received - $payments]);
        }
    }

    public function down(): void
    {
        // The old, doubled figure is not worth restoring.
    }
};

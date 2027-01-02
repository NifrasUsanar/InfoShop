<?php

namespace App\Services;

use App\Models\CashLog;
use App\Models\Sale;
use App\Models\Shift;
use App\Models\Transaction;

class ShiftReportService
{
    /**
     * Build the X/Z report data for a shift.
     */
    public static function forShift(Shift $shift): array
    {
        $shift->loadMissing(['user:id,name', 'store:id,name', 'register:id,register_no,label,code']);

        $logs = CashLog::where('shift_id', $shift->id)
            ->orderBy('id')
            ->get();

        $cashIn = round((float) $logs->where('amount', '>', 0)->sum('amount'), 2);
        $cashOut = round(abs((float) $logs->where('amount', '<', 0)->sum('amount')), 2);

        $salesQuery = Sale::where('shift_id', $shift->id)->where('sale_type', 'sale');
        $salesIds = (clone $salesQuery)->pluck('id');
        $salesTotal = round((float) (clone $salesQuery)->sum('total_amount'), 2);
        $salesCount = (int) (clone $salesQuery)->count();

        $payments = Transaction::whereIn('sales_id', $salesIds)
            ->selectRaw('payment_method, COUNT(*) as count, SUM(amount) as amount')
            ->groupBy('payment_method')
            ->get()
            ->groupBy(fn ($row) => PaymentMethodService::keyFor($row->payment_method ?: 'Other'))
            ->map(fn ($rows, $key) => [
                'payment_method' => PaymentMethodService::labelFor($key),
                'count' => (int) $rows->sum('count'),
                'amount' => round((float) $rows->sum('amount'), 2),
            ])
            ->values()
            ->all();

        $expected = round((float) $shift->opening_float + $cashIn - $cashOut, 2);
        $counted = $shift->counted_cash !== null ? round((float) $shift->counted_cash, 2) : null;

        return [
            'shift' => [
                'id' => $shift->id,
                'status' => $shift->status,
                'is_open' => $shift->status === 'open',
                'cashier' => $shift->user?->name,
                'store' => $shift->store?->name,
                'register' => $shift->register ? ($shift->register->label ?: $shift->register->invoiceCode()) : null,
                'opened_at' => $shift->opened_at?->toDateTimeString(),
                'closed_at' => $shift->closed_at?->toDateTimeString(),
                'closing_note' => $shift->closing_note,
            ],
            'opening_float' => round((float) $shift->opening_float, 2),
            'cash_in' => $cashIn,
            'cash_out' => $cashOut,
            'expected_cash' => $expected,
            'counted_cash' => $counted,
            'variance' => $counted !== null ? round($counted - $expected, 2) : null,
            'sales_count' => $salesCount,
            'sales_total' => $salesTotal,
            'payments' => $payments,
            'cash_logs' => $logs->map(fn (CashLog $log) => [
                'id' => $log->id,
                'date' => $log->transaction_date,
                'source' => $log->source,
                'description' => $log->description,
                'amount' => round((float) $log->amount, 2),
            ])->all(),
        ];
    }
}

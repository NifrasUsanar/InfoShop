<?php

namespace App\Http\Controllers;

use App\Helpers\Pos;
use App\Models\Sale;
use App\Services\Pos\ClientSyncService;
use Illuminate\Http\Request;
use Inertia\Inertia;

/**
 * The counter's own page on the replication.
 *
 * A counter that sells while its master is unreachable has to be able to say so
 * plainly: what is still waiting to go up, what the master refused and why,
 * and what happened in the rounds before. The page is for counters only - a
 * master has nothing to sync with.
 */
class SyncStatusController extends Controller
{
    /**
     * How many sales the page lists at once.
     */
    private const LIST_LIMIT = 100;

    public function __construct(private readonly ClientSyncService $sync)
    {
    }

    /**
     * The page.
     */
    public function index()
    {
        if (! Pos::isClient()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Sync/Index', [
            'status' => $this->sync->status(),
            'rounds' => $this->sync->rounds(),
            'tables' => $this->sync->recentTables(),
            'pending' => $this->salesNeedingTheMaster(),
            'failed' => $this->refusedSales(),
            'pageLabel' => 'Sync',
        ]);
    }

    /**
     * Give the refused sales another try.
     */
    public function retry()
    {
        if (! Pos::isClient()) {
            return response()->json([
                'status' => 'error',
                'message' => 'This installation is a master - it has no master to sync with.',
            ], 400);
        }

        $count = $this->sync->retryFailed();

        return response()->json([
            'status' => 'success',
            'message' => $count === 0
                ? 'There was nothing to retry.'
                : $count.' sale(s) are in the queue again. The next round takes them.',
            'count' => $count,
        ]);
    }

    /**
     * The sales that are still on the counter, waiting for the master.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function salesNeedingTheMaster()
    {
        return Sale::query()
            ->whereNotNull('sync_id')
            ->whereNull('synced_at')
            // The refused ones have their own list, with the reason.
            ->where(function ($query) {
                $query->whereNull('sync_state')->orWhere('sync_state', '!=', 'failed');
            })
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'invoice_number', 'total_amount', 'created_at'])
            ->map(fn ($sale) => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'total_amount' => (float) $sale->total_amount,
                'created_at' => optional($sale->created_at)->toIso8601String(),
            ])
            ->values();
    }

    /**
     * The sales the master refused, with the reason.
     *
     * @return \Illuminate\Support\Collection<int, array<string, mixed>>
     */
    private function refusedSales()
    {
        return Sale::query()
            ->where('sync_state', 'failed')
            ->orderByDesc('id')
            ->limit(self::LIST_LIMIT)
            ->get(['id', 'invoice_number', 'total_amount', 'sync_error', 'sync_attempts', 'created_at'])
            ->map(fn ($sale) => [
                'id' => $sale->id,
                'invoice_number' => $sale->invoice_number,
                'total_amount' => (float) $sale->total_amount,
                'error' => $sale->sync_error,
                'attempts' => (int) $sale->sync_attempts,
                'created_at' => optional($sale->created_at)->toIso8601String(),
            ])
            ->values();
    }
}

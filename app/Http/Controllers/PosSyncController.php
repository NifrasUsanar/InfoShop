<?php

namespace App\Http\Controllers;

use App\Helpers\Pos;
use App\Services\Pos\ClientSyncService;
use Illuminate\Http\Request;

/**
 * The counter's own view on the replication.
 *
 * A cashier wants to know two things: is the counter up to date, and is there
 * anything still waiting to go up. The answer sits in the top bar of the POS.
 */
class PosSyncController extends Controller
{
    public function __construct(private readonly ClientSyncService $sync)
    {
    }

    /**
     * What the counter knows about the replication.
     */
    public function status()
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->sync->status(),
        ]);
    }

    /**
     * Sync now - the cashier does not have to wait for the next round.
     */
    public function sync(Request $request)
    {
        if (! Pos::isClient()) {
            return response()->json([
                'status' => 'error',
                'message' => 'This installation is a master - it has no master to sync with.',
            ], 400);
        }

        $onlyPull = $request->boolean('pull');
        $onlyPush = $request->boolean('push');

        $answer = $onlyPull
            ? ['pull' => $this->sync->pull()]
            : ($onlyPush ? ['push' => $this->sync->push()] : $this->sync->sync());

        return response()->json([
            'status' => 'success',
            'data' => $answer,
            'sync' => $this->sync->status(),
        ]);
    }
}

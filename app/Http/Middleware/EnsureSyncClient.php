<?php

namespace App\Http\Middleware;

use App\Models\Register;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Binds a request to the counter it claims to be.
 *
 * A token alone says "I am somebody". The client id says "I am *this*
 * counter".
 * With both, a token of one counter cannot stand in for another, and a counter
 * that was taken off the books loses its access at once.
 *
 * A token without a client id is a token of a member of the staff - the
 * mobile apps use those - and is left alone.
 */
class EnsureSyncClient
{
    public function handle(Request $request, Closure $next)
    {
        $token = $request->user()?->currentAccessToken();

        if (! $token instanceof PersonalAccessToken) {
            return $next($request);
        }

        $clientId = $token->getAttribute('client_id');
        $claimed = $request->header('X-Client-Id');

        // A token of a member of the staff - the mobile apps use those - is
        // not a counter. It may not stand in for one either.
        if (! $clientId) {
            if ($claimed !== null && $claimed !== '') {
                Log::warning('Pos sync: a token that is not a counter tried to claim one', [
                    'claimed' => $claimed,
                ]);

                return response()->json([
                    'status' => 'error',
                    'message' => 'This token does not belong to a counter.',
                ], 403);
            }

            return $next($request);
        }

        // The counter that owns the token must be the counter the request claims.
        if ($claimed !== $clientId) {
            Log::warning('Pos sync: a token tried to stand in for another counter', [
                'token_client_id' => $clientId,
                'claimed' => $claimed,
            ]);

            return response()->json([
                'status' => 'error',
                'message' => 'This token belongs to another counter.',
            ], 403);
        }

        $register = Register::where('sync_uuid', $clientId)->first();

        if (! $register || $register->status !== 'active') {
            return response()->json([
                'status' => 'error',
                'message' => 'This counter is not on the books of the master any more.',
            ], 401);
        }

        $this->stamp($request, $register);

        return $next($request);
    }

    /**
     * Note when this counter was seen, and what it came for.
     *
     * The Counters page shows these times, so an administrator can see which
     * counters are working and which have gone quiet.
     */
    private function stamp(Request $request, Register $register): void
    {
        $times = ['last_seen_at' => now()];

        $path = ltrim($request->path(), '/');

        // What the counter comes for: the data of the shop, or its own sales.
        if (str_starts_with($path, 'api/sync/sales')
            || str_starts_with($path, 'api/sync/contacts')
            || str_starts_with($path, 'api/sync/cash-logs')
            || str_starts_with($path, 'api/sync/shifts')
            || str_starts_with($path, 'api/sync/held-carts')
            || str_starts_with($path, 'api/sync/loyalty-transactions')) {
            $times['last_push_at'] = now();
        } elseif (str_starts_with($path, 'api/sync/changes')
            || str_starts_with($path, 'api/sync/files')
            || str_starts_with($path, 'api/sync/file')
            || $path === 'api/sync') {
            $times['last_pull_at'] = now();
        }

        $register->forceFill($times)->saveQuietly();
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;

/**
 * Only an administrator may look after the counters of a shop.
 *
 * The Counters page hands out the token of a counter - that token is the
 * counter's
 * way into the shop's data - so it is not for every signed-in member of the
 * staff. The shop's administrators may; a cashier may not.
 */
class RequireTillAdmin
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (! $user || ! ($user->hasRole(['super-admin', 'admin']) || $user->can('stores'))) {
            abort(403, 'You may not manage the counters of this shop.');
        }

        return $next($request);
    }
}

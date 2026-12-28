<?php

namespace App\Http\Middleware;

use App\Helpers\Pos;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Refuses a write to a master-owned table while the app runs as a client.
 *
 * A client mirrors the master: it shows the master's products, charges,
 * settings, users, purchases, expenses and collections, but it may not
 * change them - the master owns that data and the next pull would
 * overwrite whatever the counter wrote.
 *
 * Two things stay writable on a client: sales, the one thing a counter
 * creates, and contacts, because a counter creates its own customers and
 * vendors - a walk-in customer of a sale - and they go up to the master
 * with the sale.
 *
 * Reading is always allowed; only the write routes carry the middleware.
 */
class RequireMasterMode
{
    public function handle(Request $request, Closure $next): Response
    {
        if (Pos::isMaster()) {
            return $next($request);
        }

        abort(403, 'This installation is a client: it mirrors the master and may not change it.');
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only an administrator (admin or super-admin) may reach the route.
 *
 * Backups, maintenance tools, and user/role management expose the whole shop
 * or let a caller change who may enter it, so an ordinary signed-in cashier
 * must not reach them.
 */
class RequireAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isAdmin()) {
            abort(403, 'Only an administrator may perform this action.');
        }

        return $next($request);
    }
}

<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Only a super administrator may reach the route.
 *
 * Used for application update/upload routes that replace PHP files or run
 * migrations.
 */
class RequireSuperAdmin
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->isSuperAdmin()) {
            abort(403, 'Only a super administrator may perform this action.');
        }

        return $next($request);
    }
}

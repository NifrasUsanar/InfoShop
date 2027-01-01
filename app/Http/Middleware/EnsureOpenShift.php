<?php

namespace App\Http\Middleware;

use App\Models\Shift;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureOpenShift
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user || ! $user->requiresOpenShift()) {
            return $next($request);
        }

        if (Shift::activeForUser($user->id)) {
            return $next($request);
        }

        $message = 'Open a shift before using the POS.';

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'message' => $message,
                'code' => 'shift_required',
            ], 403);
        }

        return redirect()->route('shifts.index', ['open' => 1])
            ->with('error', $message);
    }
}

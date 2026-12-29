<?php

namespace App\Http\Middleware;

use App\Services\Installer\InstallerState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstallerNotInstalled
{
    public function __construct(private InstallerState $state)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->state->isInstalled()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Application is already installed.',
                ], 403);
            }

            return redirect()->route('login')->with('error', 'Application is already installed.');
        }

        return $next($request);
    }
}

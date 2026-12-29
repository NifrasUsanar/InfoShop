<?php

namespace App\Http\Middleware;

use App\Services\Installer\InstallerState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureInstalled
{
    public function __construct(private InstallerState $state)
    {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if (
            $request->is('install') ||
            $request->is('install/*') ||
            $request->is('up') ||
            $request->is('api/*')
        ) {
            return $next($request);
        }

        // Existing feature tests boot an installed-looking application from
        // phpunit.xml without running the wizard. Installer tests opt in to
        // the gate explicitly.
        if (app()->runningUnitTests() && ! config('installer.gate_in_tests', false)) {
            return $next($request);
        }

        if (! $this->state->isInstalled()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Application is not installed yet.',
                    'install_url' => route('installer.welcome'),
                ], 503);
            }

            return redirect()->route('installer.welcome');
        }

        return $next($request);
    }
}

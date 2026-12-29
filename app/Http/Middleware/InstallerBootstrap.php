<?php

namespace App\Http\Middleware;

use App\Services\Installer\EnvFileWriter;
use App\Services\Installer\InstallerState;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Prepares the environment before the web middleware group starts the
 * session. In particular a fresh release has no APP_KEY yet, and Laravel
 * cannot encrypt the session cookie without one. Generating the key here
 * means the first installer page works instead of failing with
 * "No application encryption key has been specified".
 */
class InstallerBootstrap
{
    public function __construct(
        private EnvFileWriter $env,
        private InstallerState $state
    ) {
    }

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->is('install') || $request->is('install/*')) {
            // Make the installer usable on plain HTTP as well as HTTPS: the
            // example env defaults to Secure cookies and SameSite=None.
            config([
                'session.secure' => $request->isSecure(),
                'session.same_site' => 'lax',
                'session.cookie' => config('installer.session_cookie', 'infoshop_installer_session'),
            ]);
        }

        if (\Illuminate\Support\Str::of((string) config('app.key'))->trim()->isEmpty() && ! $this->state->isInstalled()) {
            try {
                $key = $this->env->ensureAppKey();
                if ($key !== null) {
                    config(['app.key' => $key]);
                }
            } catch (\Throwable $e) {
                logger()->error('Installer: unable to generate APP_KEY: '.$e->getMessage());
            }
        }

        return $next($request);
    }
}

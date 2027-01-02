<?php

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->web(
            append: [
                \App\Http\Middleware\HandleInertiaRequests::class,
                \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
            ],
            prepend: [
                // Runs before EncryptCookies/StartSession: generates APP_KEY
                // on a fresh release and makes installer cookies work on HTTP.
                \App\Http\Middleware\InstallerBootstrap::class,
                \App\Http\Middleware\EnsureInstalled::class,
            ],
        );

        // Master-only writes: a client mirrors these tables and may not
        // change them.
        $middleware->alias([
            'pos.master' => \App\Http\Middleware\RequireMasterMode::class,
            // A counter proves which counter it is: the token and the header
            // have to say the same thing.
            'pos.sync-client' => \App\Http\Middleware\EnsureSyncClient::class,
            // Administrator-only sections (backups, maintenance, users/roles).
            'pos.admin' => \App\Http\Middleware\RequireAdmin::class,
            // Application update/upload routes.
            'pos.super-admin' => \App\Http\Middleware\RequireSuperAdmin::class,
            // The counters of a shop are the administrator's business: the page
            // hands out their tokens.
            'pos.till-admin' => \App\Http\Middleware\RequireTillAdmin::class,
            // A role that requires an open shift cannot sell without one.
            'shift.required' => \App\Http\Middleware\EnsureOpenShift::class,
        ]);

        // Exclude API routes from CSRF (offline-first sync)
        $middleware->validateCsrfTokens(except: [
            '/api/*',
            '/automation/backup/run',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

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
        $middleware->web(append: [
            \App\Http\Middleware\HandleInertiaRequests::class,
            \Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets::class,
        ]);

        // Master-only writes: a client mirrors these tables and may not
        // change them.
        $middleware->alias([
            'pos.master' => \App\Http\Middleware\RequireMasterMode::class,
            // A counter proves which counter it is: the token and the header
            // have to say the same thing.
            'pos.sync-client' => \App\Http\Middleware\EnsureSyncClient::class,
            // The counters of a shop are the administrator's business: the page
            // hands out their tokens.
            'pos.till-admin' => \App\Http\Middleware\RequireTillAdmin::class,
        ]);

        // Exclude API routes from CSRF (offline-first sync)
        $middleware->validateCsrfTokens(except: [
            '/api/*',
            '/install/*',
            '/automation/backup/run',
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        //
    })->create();

<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordPageVisit;
use App\Http\Middleware\SyncTimezone;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->trustProxies(at: '*');

        // Stripe's webhook (registered by Cashier) is verified by its signature instead.
        $middleware->validateCsrfTokens(except: ['stripe/*']);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'tz']);

        $middleware->web(append: [
            HandleAppearance::class,
            HandleInertiaRequests::class,
            // Capped: the full list (one entry per JS chunk, ~3 KB on /dashboard) pushed
            // full-page responses past nginx's 4 KB fastcgi_buffer_size, so nginx answered
            // 502 (seen on the full-page load after impersonating). The HTML already has
            // a modulepreload tag for every chunk; the header only gives early hints.
            AddLinkHeadersForPreloadedAssets::using(10),
            RecordPageVisit::class,
            SyncTimezone::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();

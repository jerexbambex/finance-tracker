<?php

use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\RecordPageVisit;
use App\Http\Middleware\SyncTimezone;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;
use Illuminate\Support\Facades\Route;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        apiPrefix: 'api/v1',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
        then: fn () => Route::group([], __DIR__.'/../routes/app-links.php'),
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Only the forwarded client IP, scheme and port are taken from the proxy.
        // Not X-Forwarded-Host or -Prefix: a client can send those, and links
        // built from them (password resets) would point at another site.
        $middleware->trustProxies(
            at: '*',
            headers: Request::HEADER_X_FORWARDED_FOR | Request::HEADER_X_FORWARDED_PORT | Request::HEADER_X_FORWARDED_PROTO,
        );

        // Stripe's webhook (registered by Cashier) is verified by its signature instead.
        $middleware->validateCsrfTokens(except: ['stripe/*']);

        $middleware->encryptCookies(except: ['appearance', 'sidebar_state', 'tz']);

        $middleware->web(append: [
            // Ends every other browser session when the password changes (in the
            // app, by reset or on another device): sessions keep the hash they
            // started with, and the remember-me cookie carries it too.
            AuthenticateSession::class,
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

        $middleware->api(prepend: [ForceJsonResponse::class]);
        $middleware->throttleApi();
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // The mobile API answers every error in its { success: false, message, errors? } envelope.
        $exceptions->render(function (Throwable $e, Request $request) {
            if (! $request->is('api/*')) {
                return null;
            }

            return match (true) {
                $e instanceof ValidationException => response()->apiError($e->getMessage(), $e->status, $e->errors()),
                $e instanceof AuthenticationException => response()->apiError('Unauthenticated.', 401),
                // Laravel's 404 text names the route or model; the client only needs to know it's missing.
                $e instanceof HttpExceptionInterface && $e->getStatusCode() === 404 => response()->apiError('Not found.', 404),
                $e instanceof HttpExceptionInterface => response()
                    ->apiError($e->getMessage() ?: (Response::$statusTexts[$e->getStatusCode()] ?? 'Request failed.'), $e->getStatusCode())
                    ->withHeaders($e->getHeaders()),
                default => response()->apiError(config('app.debug') ? ($e->getMessage() ?: 'Server error.') : 'Server error.', 500),
            };
        });
    })->create();

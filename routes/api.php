<?php

use App\Http\Controllers\Api\AuthController;
use Illuminate\Support\Facades\Route;

/*
| Mobile API, served under /api/v1. Every response uses the envelope
| { success, data, message?, pagination?, errors? }: build it with
| response()->apiSuccess() and response()->apiError(). Keys are camelCase.
*/

Route::get('/health', fn () => response()->apiSuccess([
    'status' => 'ok',
    'time' => now()->toIso8601String(),
]))->name('api.health');

Route::prefix('auth')->name('api.auth.')->group(function () {
    Route::middleware('throttle:api-auth')->group(function () {
        Route::post('/register', [AuthController::class, 'register'])->name('register');
        Route::post('/login', [AuthController::class, 'login'])->name('login');
        Route::post('/two-factor-challenge', [AuthController::class, 'twoFactorChallenge'])->name('two-factor');
        Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')
            ->name('verification.send');
    });
});

// Finance data: signed in, with a verified email, as on the web.
Route::middleware(['auth:sanctum', 'verified'])->group(function () {
    //
});

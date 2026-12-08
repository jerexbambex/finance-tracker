<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ForecastController;
use App\Http\Controllers\Api\GoalController;
use App\Http\Controllers\Api\InsightsController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\RecurringTransactionController;
use App\Http\Controllers\Api\StatementController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\TransferController;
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
Route::middleware(['auth:sanctum', 'verified'])->name('api.')->group(function () {
    Route::apiResource('accounts', AccountController::class);
    Route::apiResource('categories', CategoryController::class)->except('show');

    Route::get('/transactions/suggest-category', [TransactionController::class, 'suggestCategory'])
        ->name('transactions.suggest-category');
    Route::post('/transactions/bulk-delete', [TransactionController::class, 'bulkDestroy'])
        ->name('transactions.bulk-delete');
    Route::apiResource('transactions', TransactionController::class);
    Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');

    Route::post('/budgets/copy', [BudgetController::class, 'copy'])->name('budgets.copy');
    Route::apiResource('budgets', BudgetController::class);

    Route::post('/goals/{goal}/contributions', [GoalController::class, 'contribute'])->name('goals.contribute');
    Route::apiResource('goals', GoalController::class);

    Route::post('/recurring-transactions/{recurring_transaction}/toggle', [RecurringTransactionController::class, 'toggle'])
        ->name('recurring-transactions.toggle');
    Route::apiResource('recurring-transactions', RecurringTransactionController::class);

    Route::post('/statements', [StatementController::class, 'store'])->name('statements.store');
    Route::post('/statements/{statement}/preview', [StatementController::class, 'preview'])->name('statements.preview');
    Route::post('/statements/{statement}/import', [StatementController::class, 'import'])->name('statements.import');
    Route::delete('/statements/{statement}', [StatementController::class, 'destroy'])->name('statements.destroy');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/chats', [ChatController::class, 'index'])->name('chats.index');
    Route::post('/chats', [ChatController::class, 'store'])->name('chats.store');
    Route::get('/chats/current', [ChatController::class, 'current'])->name('chats.current');
    Route::get('/chats/{chat}', [ChatController::class, 'show'])->name('chats.show');
    Route::get('/net-worth', [ForecastController::class, 'netWorth'])->name('net-worth');
    Route::get('/cash-flow', [ForecastController::class, 'cashFlow'])->name('cash-flow');
    Route::get('/insights', [InsightsController::class, 'index'])->name('insights.index');
    Route::post('/insights/ai', [InsightsController::class, 'generateAi'])->name('insights.ai.generate');
    Route::get('/insights/ai', [InsightsController::class, 'aiStatus'])->name('insights.ai.status');
    Route::get('/plan', [PlanController::class, 'show'])->name('plan.show');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::post('/notifications/{notification}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
});

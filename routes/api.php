<?php

use App\Http\Controllers\Api\AccountController;
use App\Http\Controllers\Api\AccountSettingsController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\BackupController;
use App\Http\Controllers\Api\BudgetController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ChatController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\ForecastController;
use App\Http\Controllers\Api\GoalController;
use App\Http\Controllers\Api\IncomeController;
use App\Http\Controllers\Api\InsightsController;
use App\Http\Controllers\Api\NotificationController;
use App\Http\Controllers\Api\OnboardingAnswersController;
use App\Http\Controllers\Api\OnboardingController;
use App\Http\Controllers\Api\PhoneController;
use App\Http\Controllers\Api\PinController;
use App\Http\Controllers\Api\PinLoginController;
use App\Http\Controllers\Api\PlanController;
use App\Http\Controllers\Api\ReceiptController;
use App\Http\Controllers\Api\RecurringTransactionController;
use App\Http\Controllers\Api\ReminderController;
use App\Http\Controllers\Api\ReportController;
use App\Http\Controllers\Api\SavedFilterController;
use App\Http\Controllers\Api\SearchController;
use App\Http\Controllers\Api\StatementController;
use App\Http\Controllers\Api\TestimonialController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\TransferController;
use App\Http\Controllers\Api\TwoFactorController;
use App\Http\Controllers\Api\YearWrapController;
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

        // Logging in with the PIN: a phone the account trusts sends it straight
        // away, any other phone after a code. PinLogin limits codes and PINs further.
        Route::post('/login/start', [PinLoginController::class, 'start'])->name('login.start');
        Route::post('/login/code', [PinLoginController::class, 'code'])->name('login.code');
        Route::post('/login/pin', [PinLoginController::class, 'pin'])->name('login.pin');
        Route::post('/refresh', [AuthController::class, 'refresh'])->name('refresh');
        Route::post('/forgot-password', [AccountSettingsController::class, 'forgotPassword'])->name('forgot-password');
        Route::post('/reset-password', [AccountSettingsController::class, 'resetPassword'])->name('reset-password');
    });

    Route::middleware('auth:sanctum')->group(function () {
        Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
        Route::get('/me', [AuthController::class, 'me'])->name('me');
        Route::patch('/profile', [AccountSettingsController::class, 'updateProfile'])->name('profile.update');
        Route::get('/devices', [AccountSettingsController::class, 'devices'])->name('devices.index');
        Route::delete('/devices/{device}', [AccountSettingsController::class, 'revokeDevice'])->name('devices.destroy');
        Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm')->middleware('throttle:10,1');

        // Each of these checks the password, so guesses are limited.
        Route::middleware('throttle:10,1')->group(function () {
            Route::put('/password', [AccountSettingsController::class, 'updatePassword'])->name('password.update');
            Route::put('/pin', [PinController::class, 'update'])->name('pin.update');
            Route::post('/pin/check', [PinController::class, 'check'])->name('pin.check');
            Route::delete('/account', [AccountSettingsController::class, 'destroy'])->name('account.destroy');
            Route::post('/two-factor', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
            Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
            Route::post('/two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])->name('two-factor.recovery-codes');
            Route::post('/two-factor/recovery-codes/regenerate', [TwoFactorController::class, 'regenerateRecoveryCodes'])->name('two-factor.recovery-codes.regenerate');

            // A phone number to log in with. Texts cost money, so only verified
            // accounts get them; they're limited further in PhoneVerification.
            Route::post('/phone', [PhoneController::class, 'store'])->name('phone.store')->middleware('verified');
            Route::post('/phone/verify', [PhoneController::class, 'verify'])->name('phone.verify')->middleware('verified');
            Route::delete('/phone', [PhoneController::class, 'destroy'])->name('phone.destroy');
        });
        Route::post('/email/verification-notification', [AuthController::class, 'resendVerification'])
            ->middleware('throttle:6,1')
            ->name('verification.send');
        Route::post('/email/verify', [AuthController::class, 'verifyEmail'])
            ->middleware('throttle:6,1')
            ->name('verification.verify');
    });
});

// Finance data: signed in, with a verified email, as on the web.
Route::middleware(['auth:sanctum', 'verified'])->name('api.')->group(function () {
    Route::apiResource('accounts', AccountController::class);
    Route::put('/accounts/{account}/opening-balance', [AccountController::class, 'openingBalance'])->name('accounts.opening-balance');
    Route::apiResource('categories', CategoryController::class)->except('show');

    // Bills a transaction may pay (or may already be recorded as): asked before saving.
    Route::get('/transactions/bill-matches', [TransactionController::class, 'billMatches'])->name('transactions.bill-matches');
    Route::get('/transactions/suggest-category', [TransactionController::class, 'suggestCategory'])
        ->name('transactions.suggest-category');
    Route::post('/transactions/bulk-categorize', [TransactionController::class, 'bulkCategorize'])
        ->name('transactions.bulk-categorize');
    Route::post('/transactions/bulk-delete', [TransactionController::class, 'bulkDestroy'])
        ->name('transactions.bulk-delete');
    Route::apiResource('transactions', TransactionController::class);
    Route::post('/transactions/{transaction}/receipt', [TransactionController::class, 'receipt'])->name('transactions.receipt');
    Route::post('/transactions/{transaction}/bill', [TransactionController::class, 'bill'])->name('transactions.bill');
    // Reads a receipt into a transaction draft; one AI call each.
    Route::post('/receipts/scan', [ReceiptController::class, 'scan'])->middleware('throttle:20,1')->name('receipts.scan');
    Route::post('/transfers', [TransferController::class, 'store'])->name('transfers.store');

    Route::get('/budgets/recommendations', [BudgetController::class, 'recommendations'])->name('budgets.recommendations');
    Route::post('/budgets/recommendations/apply', [BudgetController::class, 'applyRecommendation'])->name('budgets.recommendations.apply');
    Route::post('/budgets/copy', [BudgetController::class, 'copy'])->name('budgets.copy');
    Route::apiResource('budgets', BudgetController::class);

    Route::post('/goals/{goal}/contributions', [GoalController::class, 'contribute'])->name('goals.contribute');
    Route::post('/goals/{goal}/withdrawals', [GoalController::class, 'withdraw'])->name('goals.withdraw');
    Route::put('/goals/{goal}/contributions/{contribution}', [GoalController::class, 'updateContribution'])->name('goals.contributions.update');
    Route::delete('/goals/{goal}/contributions/{contribution}', [GoalController::class, 'destroyContribution'])->name('goals.contributions.destroy');
    Route::apiResource('goals', GoalController::class);

    Route::post('/recurring-transactions/{recurring_transaction}/toggle', [RecurringTransactionController::class, 'toggle'])
        ->name('recurring-transactions.toggle');
    Route::apiResource('recurring-transactions', RecurringTransactionController::class);

    Route::post('/statements', [StatementController::class, 'store'])->name('statements.store');
    Route::post('/statements/{statement}/preview', [StatementController::class, 'preview'])->name('statements.preview');
    Route::post('/statements/{statement}/import', [StatementController::class, 'import'])->name('statements.import');
    Route::delete('/statements/{statement}', [StatementController::class, 'destroy'])->name('statements.destroy');

    Route::get('/income', [IncomeController::class, 'show'])->name('income.show');
    Route::put('/income', [IncomeController::class, 'update'])->name('income.update');
    Route::post('/income/confirm', [IncomeController::class, 'confirm'])->name('income.confirm');

    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/wrap', YearWrapController::class)->name('wrap');
    Route::apiResource('saved-filters', SavedFilterController::class)->only(['index', 'store', 'destroy']);
    Route::get('/reports', [ReportController::class, 'index'])->name('reports.index');
    Route::get('/reports/pdf', [ReportController::class, 'pdf'])->name('reports.pdf');
    Route::get('/exports/transactions', [ReportController::class, 'transactionsCsv'])->name('exports.transactions');
    Route::get('/exports/statement', [ReportController::class, 'statementPdf'])->name('exports.statement');
    Route::get('/exports/all-data', [ReportController::class, 'allData'])->name('exports.all-data')->middleware('throttle:6,1');
    Route::get('/onboarding', [OnboardingController::class, 'show'])->name('onboarding.show');
    Route::post('/onboarding/dismiss', [OnboardingController::class, 'dismiss'])->name('onboarding.dismiss');
    Route::get('/onboarding/answers', [OnboardingAnswersController::class, 'show'])->name('onboarding.answers.show');
    Route::put('/onboarding/answers', [OnboardingAnswersController::class, 'update'])->name('onboarding.answers.update');
    Route::post('/backups/restore', [BackupController::class, 'restore'])->name('backups.restore')->middleware('throttle:6,1');
    Route::apiResource('testimonials', TestimonialController::class)->only(['index', 'store', 'destroy']);
    Route::get('/search', [SearchController::class, 'index'])->name('search');

    Route::apiResource('reminders', ReminderController::class);
    Route::post('/reminders/{reminder}/complete', [ReminderController::class, 'complete'])->name('reminders.complete');
    Route::get('/reminders/{reminder}/matches', [ReminderController::class, 'matches'])->name('reminders.matches');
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

<?php

use App\Http\Controllers\DataManagementController;
use App\Http\Controllers\Settings\BillingController;
use App\Http\Controllers\Settings\PasswordController;
use App\Http\Controllers\Settings\PhoneController;
use App\Http\Controllers\Settings\ProfileController;
use App\Http\Controllers\Settings\TwoFactorAuthenticationController;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::middleware(['auth'])->group(function () {
    // Not Route::redirect(): that registers every verb, and Laravel 13 added
    // QUERY to the list, which Wayfinder's generated types don't know yet.
    Route::get('settings', fn () => redirect('/settings/profile'));

    Route::get('settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('settings/profile', [ProfileController::class, 'update'])->name('profile.update');

    // A phone number to log in with: texted a code, added once it comes back.
    Route::middleware('throttle:10,1')->group(function () {
        // Texts cost money, so only verified accounts get them.
        Route::post('settings/phone', [PhoneController::class, 'store'])->name('phone.store')->middleware('verified');
        Route::post('settings/phone/verify', [PhoneController::class, 'verify'])->name('phone.verify')->middleware('verified');
        Route::delete('settings/phone', [PhoneController::class, 'destroy'])->name('phone.destroy');
    });

    Route::get('settings/data-management', [DataManagementController::class, 'index'])->name('settings.data-management');
    Route::post('settings/data-management/import', [DataManagementController::class, 'import'])->name('settings.data-management.import');
});

Route::middleware(['auth', 'verified'])->group(function () {
    Route::delete('settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    Route::get('settings/password', [PasswordController::class, 'edit'])->name('user-password.edit');

    Route::put('settings/password', [PasswordController::class, 'update'])
        ->middleware('throttle:6,1')
        ->name('user-password.update');

    Route::get('settings/appearance', function () {
        return Inertia::render('settings/appearance');
    })->name('appearance.edit');

    Route::get('settings/two-factor', [TwoFactorAuthenticationController::class, 'show'])
        ->name('two-factor.show');

    Route::get('settings/billing', [BillingController::class, 'index'])->name('billing.index');
    Route::post('settings/billing/checkout', [BillingController::class, 'checkout'])
        ->middleware('throttle:10,1')
        ->name('billing.checkout');
    Route::post('settings/billing/portal', [BillingController::class, 'portal'])->name('billing.portal');
});

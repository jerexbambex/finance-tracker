<?php

use App\Http\Controllers\AppLinksController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| App link files
|--------------------------------------------------------------------------
|
| Fetched by Apple's CDN, Android's verifier and devices so the mobile app
| can open penniepal.com links (password reset, email verification, the
| notification emails' pages) itself. Loaded outside the
| web group: no session or CSRF cookies on a publicly cached file, and no
| page-visit counting.
*/

Route::get('/.well-known/apple-app-site-association', [AppLinksController::class, 'apple'])->name('app-links.apple');
Route::get('/.well-known/assetlinks.json', [AppLinksController::class, 'android'])->name('app-links.android');

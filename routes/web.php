<?php

use App\Http\Controllers\Auth\SocialAccountController;
use App\Http\Controllers\LocaleController;
use App\Models\SocialAccount;
use Illuminate\Support\Facades\Route;

Route::inertia('/', 'welcome')->name('home');

Route::put('locale', [LocaleController::class, 'update'])
    ->middleware('throttle:30,1')
    ->name('locale.update');

Route::middleware('throttle:10,1')
    ->whereIn('provider', SocialAccount::PROVIDERS)
    ->group(function () {
        Route::get('auth/{provider}/redirect', [SocialAccountController::class, 'redirect'])->name('social.redirect');
        Route::get('auth/{provider}/callback', [SocialAccountController::class, 'callback'])->name('social.callback');
    });

Route::middleware(['auth', 'verified'])->group(function () {
    Route::inertia('dashboard', 'dashboard')->name('dashboard');

    Route::delete('settings/social/{provider}', [SocialAccountController::class, 'destroy'])
        ->whereIn('provider', SocialAccount::PROVIDERS)
        ->name('social.destroy');
});

require __DIR__.'/settings.php';

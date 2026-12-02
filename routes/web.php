<?php

use App\Http\Controllers\Auth\SocialAccountController;
use App\Http\Controllers\LocaleController;
use App\Models\SocialAccount;
use App\Modules\Workspace\Http\Controllers\WorkspaceController;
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
    Route::get('dashboard', [WorkspaceController::class, 'open'])->name('dashboard');

    // Every workspace-scoped route lives under this prefix and inherits the membership check.
    Route::prefix('w/{workspace}')
        ->middleware('can:view,workspace')
        ->group(function () {
            Route::get('/', [WorkspaceController::class, 'show'])->name('workspaces.show');

            Route::middleware('can:update,workspace')->group(function () {
                Route::get('settings', [WorkspaceController::class, 'edit'])->name('workspaces.edit');
                Route::patch('settings', [WorkspaceController::class, 'update'])->name('workspaces.update');
            });
        });

    Route::delete('settings/social/{provider}', [SocialAccountController::class, 'destroy'])
        ->whereIn('provider', SocialAccount::PROVIDERS)
        ->name('social.destroy');
});

require __DIR__.'/settings.php';

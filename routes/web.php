<?php

use App\Http\Controllers\Auth\SocialAccountController;
use App\Http\Controllers\LocaleController;
use App\Models\SocialAccount;
use App\Modules\Content\Http\Controllers\ContentController;
use App\Modules\Project\Http\Controllers\ProjectController;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Http\Controllers\WorkItemController;
use App\Modules\WorkItem\Models\WorkItem;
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

            // {project} resolves only through Workspace::projects(), so another workspace's id is a 404.
            Route::scopeBindings()->controller(ProjectController::class)->group(function () {
                Route::get('projects', 'index')->name('projects.index');
                Route::post('projects', 'store')
                    ->middleware('can:create,'.Project::class.',workspace')
                    ->name('projects.store');
                Route::get('projects/{project}', 'show')->middleware('can:view,project')->name('projects.show');

                Route::middleware('can:update,project')->group(function () {
                    Route::get('projects/{project}/edit', 'edit')->name('projects.edit');
                    Route::patch('projects/{project}', 'update')->name('projects.update');
                    Route::post('projects/{project}/archive', 'archive')->name('projects.archive');
                    Route::delete('projects/{project}/archive', 'unarchive')->name('projects.unarchive');
                    Route::delete('projects/{project}', 'destroy')->name('projects.destroy');
                    Route::post('projects/{project}/restore', 'restore')->withTrashed()->name('projects.restore');
                });
            });

            // Editor content and private uploads (M06). {file} resolves only through
            // Workspace::files(), {item} through Project::items().
            Route::scopeBindings()->controller(ContentController::class)->group(function () {
                Route::get('files/{file}', 'download')->middleware('can:view,file')->name('files.show');
                Route::post('projects/{project}/files', 'upload')
                    ->middleware(['can:editContent,project', 'throttle:30,1'])
                    ->name('files.store');
                Route::put('projects/{project}/notes', 'saveNotes')
                    ->middleware('can:editContent,project')
                    ->name('projects.notes.update');
                Route::put('projects/{project}/items/{item}/description', 'saveDescription')
                    ->middleware('can:update,item')
                    ->name('items.description.update');
            });

            // {item} resolves only through Project::items() under the scoped project.
            Route::scopeBindings()->controller(WorkItemController::class)->prefix('projects/{project}')->group(function () {
                Route::get('items', 'index')->middleware('can:view,project')->name('items.index');
                Route::get('board', 'board')->middleware('can:view,project')->name('items.board');
                Route::post('items', 'store')
                    ->middleware('can:create,'.WorkItem::class.',project')
                    ->name('items.store');
                Route::post('bugs', 'storeBug')
                    ->middleware('can:createBug,'.WorkItem::class.',project')
                    ->name('bugs.store');
                Route::get('items/{item}', 'show')->middleware('can:view,item')->name('items.show');

                Route::middleware('can:update,item')->group(function () {
                    Route::patch('items/{item}', 'update')->name('items.update');
                    Route::patch('items/{item}/move', 'move')->name('items.move');
                    Route::delete('items/{item}', 'destroy')->name('items.destroy');
                    Route::post('items/{item}/restore', 'restore')->withTrashed()->name('items.restore');
                    // {link} resolves only through the item's own links (WorkItem::links()).
                    Route::post('items/{item}/links', 'link')->name('items.links.store');
                    Route::delete('items/{item}/links/{link}', 'unlink')->name('items.links.destroy');
                });
            });
        });

    Route::delete('settings/social/{provider}', [SocialAccountController::class, 'destroy'])
        ->whereIn('provider', SocialAccount::PROVIDERS)
        ->name('social.destroy');
});

require __DIR__.'/settings.php';

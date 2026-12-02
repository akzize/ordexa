<?php

use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\AuthenticateSession;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Set by client-side scripts; HandleAppearance allowlists their values.
        $middleware->encryptCookies(except: ['appearance', 'density', 'sidebar_state']);

        // Editor autosaves carry document text verbatim: trimming would eat the spaces
        // between styled runs, and BlockNote uses "" (not null) for empty props.
        // Global middleware runs before routing, so match the save paths directly.
        $editorSave = fn (Request $request): bool => $request->isMethod('PUT')
            && $request->is('w/*/projects/*/notes', 'w/*/projects/*/items/*/description');
        $middleware->trimStrings(except: [$editorSave]);
        $middleware->convertEmptyStringsToNull(except: [$editorSave]);

        $middleware->web(append: [
            // Logs out sessions whose stored password hash is stale (after "sign out other sessions").
            AuthenticateSession::class,
            HandleAppearance::class,
            SetLocale::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();

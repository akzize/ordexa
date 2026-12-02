<?php

namespace App\Providers;

use App\Models\User;
use App\Modules\Audit\Listeners\AuthAuditSubscriber;
use App\Modules\Workspace\Models\Workspace;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureTenantBindings();

        Event::subscribe(AuthAuditSubscriber::class);
    }

    /**
     * {workspace} resolves only among the signed-in user's memberships, so guessing
     * another tenant's ID is indistinguishable from a missing record (404).
     */
    protected function configureTenantBindings(): void
    {
        Route::bind('workspace', function (string $value): Workspace {
            $user = Auth::user();

            if (! $user instanceof User || ! ctype_digit($value)) {
                throw (new ModelNotFoundException)->setModel(Workspace::class, [$value]);
            }

            return $user->workspaces()->whereKey((int) $value)->firstOrFail();
        });
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

<?php

namespace App\Http\Middleware;

use App\Modules\Workspace\Models\Workspace;
use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that's loaded on the first page visit.
     *
     * @see https://inertiajs.com/server-side-setup#root-template
     *
     * @var string
     */
    protected $rootView = 'app';

    /**
     * Determines the current asset version.
     *
     * @see https://inertiajs.com/asset-versioning
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @see https://inertiajs.com/shared-data
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        return [
            ...parent::share($request),
            'name' => config('app.name'),
            'auth' => [
                'user' => $request->user(),
            ],
            'sidebarOpen' => ! $request->hasCookie('sidebar_state') || $request->cookie('sidebar_state') === 'true',
            'currentWorkspace' => fn () => ($workspace = $request->route('workspace')) instanceof Workspace
                ? [...$workspace->only('id', 'name'), 'canUpdate' => (bool) $request->user()?->can('update', $workspace)]
                : null,
            'locale' => app()->getLocale(),
            'locales' => config('app.supported_locales'),
            'translations' => $this->translations(),
        ];
    }

    /**
     * Interface strings for the current locale, with fallback-locale strings for missing keys.
     *
     * @return array<string, string>
     */
    private function translations(): array
    {
        // lean-ctx: sends every key on each visit; switch to a versioned cache or once-prop when lang/*.json grows large.
        $loader = app('translator')->getLoader();
        $fallback = $loader->load(config('app.fallback_locale'), '*', '*');

        return [...$fallback, ...$loader->load(app()->getLocale(), '*', '*')];
    }
}

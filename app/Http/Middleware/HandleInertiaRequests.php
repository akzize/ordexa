<?php

namespace App\Http\Middleware;

use App\Modules\Project\Models\Project;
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

    /** Projects listed in the sidebar tree; the projects page lists them all. */
    private const NAV_PROJECT_LIMIT = 50;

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
            // Sidebar project tree and "New project" action for the bound workspace only.
            'workspaceNav' => fn () => ($workspace = $request->route('workspace')) instanceof Workspace
                ? [
                    'projects' => $workspace->projects()
                        ->whereNull('archived_at')
                        ->orderBy('name')
                        ->limit(self::NAV_PROJECT_LIMIT)
                        ->get(['id', 'parent_id', 'name', 'icon', 'color'])
                        ->map(fn (Project $project): array => [
                            'id' => $project->id,
                            'parentId' => $project->parent_id,
                            'name' => $project->name,
                            'icon' => $project->icon,
                            'color' => $project->color,
                        ])
                        ->all(),
                    'canCreateProject' => (bool) $request->user()?->can('create', [Project::class, $workspace]),
                ]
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

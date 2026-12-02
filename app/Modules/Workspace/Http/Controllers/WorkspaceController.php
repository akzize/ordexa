<?php

namespace App\Modules\Workspace\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Project\Models\Project;
use App\Modules\Workspace\Actions\EnsurePersonalWorkspace;
use App\Modules\Workspace\Models\Workspace;
use App\Modules\Workspace\Queries\WorkspaceDashboard;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Routes bind {workspace} only among the signed-in user's memberships (see
 * AppServiceProvider) and also pass through WorkspacePolicy via `can:` middleware.
 */
class WorkspaceController extends Controller
{
    /**
     * Fortify's home: open the user's workspace.
     */
    public function open(Request $request, EnsurePersonalWorkspace $ensure): RedirectResponse
    {
        return redirect()->route('workspaces.show', $ensure->handle($request->user()));
    }

    public function show(Request $request, Workspace $workspace, WorkspaceDashboard $dashboard): Response
    {
        return Inertia::render('workspaces/show', [
            'workspace' => $workspace->only('id', 'name'),
            'canUpdate' => $request->user()->can('update', $workspace),
            'canCreateProject' => $request->user()->can('create', [Project::class, $workspace]),
            ...$dashboard->for($workspace),
        ]);
    }

    public function edit(Workspace $workspace): Response
    {
        return Inertia::render('workspaces/settings', [
            'workspace' => $workspace->only('id', 'name'),
        ]);
    }

    public function update(Request $request, Workspace $workspace): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
        ]);

        $previousName = $workspace->name;
        $workspace->update(['name' => $validated['name']]);

        if ($workspace->wasChanged('name')) {
            AuditLog::record('workspace.renamed', $request->user(), $workspace, $workspace, [
                'from' => $previousName,
                'to' => $workspace->name,
            ]);
        }

        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.workspace_updated')]);

        return back();
    }
}

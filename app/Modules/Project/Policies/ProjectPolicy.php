<?php

namespace App\Modules\Project\Policies;

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;

/**
 * Workspace members see projects; the workspace owner manages them. Checked in
 * addition to the scoped {workspace}/{project} binding.
 */
class ProjectPolicy
{
    public function view(User $user, Project $project): bool
    {
        return $project->workspace->roleOf($user) !== null;
    }

    public function create(User $user, Workspace $workspace): bool
    {
        return $workspace->roleOf($user) === WorkspaceRole::Owner;
    }

    public function update(User $user, Project $project): bool
    {
        return $project->workspace->roleOf($user) === WorkspaceRole::Owner;
    }
}

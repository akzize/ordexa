<?php

namespace App\Modules\WorkItem\Policies;

use App\Models\User;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Enums\WorkspaceRole;

/**
 * Members read; the workspace owner writes. Archived projects are read-only, and
 * new tasks and bugs need the project's tasks or bugs module. Checked on top of
 * scoped bindings.
 */
class WorkItemPolicy
{
    public function view(User $user, WorkItem $item): bool
    {
        return $item->project->workspace->roleOf($user) !== null;
    }

    public function create(User $user, Project $project): bool
    {
        return $this->canWrite($user, $project) && $project->hasModule(ProjectModule::Tasks);
    }

    /** Reporting a bug needs the project's bugs module, as tasks need theirs. */
    public function createBug(User $user, Project $project): bool
    {
        return $this->canWrite($user, $project) && $project->hasModule(ProjectModule::Bugs);
    }

    public function update(User $user, WorkItem $item): bool
    {
        return $this->canWrite($user, $item->project);
    }

    /** Whether the user may edit the project's items, e.g. inline in the table view. */
    public function updateAny(User $user, Project $project): bool
    {
        return $this->canWrite($user, $project);
    }

    private function canWrite(User $user, Project $project): bool
    {
        return ! $project->isArchived() && $project->workspace->roleOf($user) === WorkspaceRole::Owner;
    }
}

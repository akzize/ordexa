<?php

namespace App\Modules\Project\Actions;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Project\Models\Project;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Archive and trash transitions. A project with live subprojects can't be archived
 * or trashed, and one can't come back while its parent is archived or trashed, so
 * the visible tree never has orphans. Trash and restore are audited (PRD §11).
 */
class ProjectLifecycle
{
    public function archive(Project $project, User $actor): void
    {
        DB::transaction(function () use ($project): void {
            if ($project->children()->whereNull('archived_at')->exists()) {
                throw ValidationException::withMessages(['project' => __('projects.errors.has_active_children')]);
            }

            $project->forceFill(['archived_at' => now()])->save();
        });

        AuditLog::record('project.archived', $actor, $project->workspace, $project);
    }

    public function unarchive(Project $project, User $actor): void
    {
        if ($project->parent?->isArchived()) {
            throw ValidationException::withMessages(['project' => __('projects.errors.parent_unavailable')]);
        }

        $project->forceFill(['archived_at' => null])->save();

        AuditLog::record('project.unarchived', $actor, $project->workspace, $project);
    }

    public function trash(Project $project, User $actor): void
    {
        DB::transaction(function () use ($project): void {
            if ($project->children()->exists()) {
                throw ValidationException::withMessages(['project' => __('projects.errors.has_children')]);
            }

            $project->delete();
        });

        AuditLog::record('project.trashed', $actor, $project->workspace, $project);
    }

    public function restore(Project $project, User $actor): void
    {
        $parent = $project->parent_id === null ? null : Project::withTrashed()->find($project->parent_id);

        if ($parent && ($parent->trashed() || $parent->isArchived())) {
            throw ValidationException::withMessages(['project' => __('projects.errors.parent_unavailable')]);
        }

        $project->restore();

        AuditLog::record('project.restored', $actor, $project->workspace, $project);
    }
}

<?php

namespace App\Actions;

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\StoredFile;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Permanently deletes a user and the workspaces they own (PRD §11).
 *
 * Owned workspaces hold only memberships so far. Later modules add workspace data
 * with RESTRICT foreign keys, so a case this action misses fails loudly instead of
 * leaving orphaned rows; extend it when those modules land.
 */
class DeleteAccount
{
    public function handle(User $user): void
    {
        DB::transaction(function () use ($user): void {
            // Recorded first; actor_id becomes NULL when the user row goes, the id stays in metadata.
            AuditLog::record('account.deleted', $user, metadata: [
                'user_id' => $user->id,
                'workspace_ids' => $user->ownedWorkspaces()->pluck('id')->all(),
            ]);

            $workspaceIds = $user->ownedWorkspaces()->pluck('id')->all();

            $projectIds = Project::withTrashed()->whereIn('workspace_id', $workspaceIds)->pluck('id')->all();

            // Detach nesting and editor documents first so neither self-references nor the
            // projects <-> contents references block the delete order. Item history,
            // statuses, modules, activity, bug details, links and attachments cascade.
            WorkItem::withTrashed()->whereIn('project_id', $projectIds)->update(['parent_id' => null, 'content_id' => null]);
            Project::withTrashed()->whereIn('workspace_id', $workspaceIds)->update(['notes_content_id' => null]);
            Content::query()->whereIn('workspace_id', $workspaceIds)->delete();

            // Private uploads: rows here, bytes after the transaction commits.
            $files = StoredFile::query()->whereIn('workspace_id', $workspaceIds)->get(['id', 'disk', 'path']);
            StoredFile::query()->whereKey($files->modelKeys())->delete();
            DB::afterCommit(fn () => $files->each(fn (StoredFile $file) => Storage::disk($file->disk)->delete($file->path)));

            WorkItem::withTrashed()->whereIn('project_id', $projectIds)->update(['parent_id' => null]);
            WorkItem::withTrashed()->whereIn('project_id', $projectIds)->forceDelete();
            Project::withTrashed()->whereIn('workspace_id', $workspaceIds)->update(['parent_id' => null]);
            Project::withTrashed()->whereIn('workspace_id', $workspaceIds)->forceDelete();

            $user->ownedWorkspaces()->each(fn (Workspace $workspace) => $workspace->delete());
            $user->delete();
        });
    }
}

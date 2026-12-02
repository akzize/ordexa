<?php

namespace App\Modules\Workspace\Actions;

use App\Models\User;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Facades\DB;

/**
 * Returns the user's first workspace, creating their personal workspace (with owner
 * membership) if they have none. Idempotent and safe under concurrent requests:
 * unique(owner_id, slug) plus createOrFirst means at most one personal workspace.
 */
class EnsurePersonalWorkspace
{
    public const SLUG = 'personal';

    public function handle(User $user): Workspace
    {
        $existing = $user->workspaces()->orderBy('workspaces.id')->first();

        if ($existing) {
            return $existing;
        }

        return DB::transaction(function () use ($user): Workspace {
            $workspace = $user->ownedWorkspaces()->createOrFirst(
                ['slug' => self::SLUG],
                ['name' => __('workspace.personal_name'), 'kind' => Workspace::KIND_PERSONAL],
            );

            $workspace->members()->syncWithoutDetaching([
                $user->id => ['role' => WorkspaceRole::Owner->value],
            ]);

            return $workspace;
        });
    }
}

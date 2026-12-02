<?php

namespace App\Actions;

use App\Models\User;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Facades\DB;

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
            $user->ownedWorkspaces()->each(fn (Workspace $workspace) => $workspace->delete());
            $user->delete();
        });
    }
}

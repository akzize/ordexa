<?php

namespace App\Modules\Workspace\Policies;

use App\Models\User;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;

/**
 * Enforced independently of the membership-scoped route binding, so a missed
 * binding scope still cannot expose another tenant's workspace.
 */
class WorkspacePolicy
{
    public function view(User $user, Workspace $workspace): bool
    {
        return $workspace->roleOf($user) !== null;
    }

    public function update(User $user, Workspace $workspace): bool
    {
        return $workspace->roleOf($user) === WorkspaceRole::Owner;
    }
}

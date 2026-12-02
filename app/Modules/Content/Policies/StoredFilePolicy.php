<?php

namespace App\Modules\Content\Policies;

use App\Models\User;
use App\Modules\Content\Models\StoredFile;
use App\Modules\Workspace\Models\Workspace;

/**
 * Workspace members may download its files. Checked on top of the scoped
 * {workspace}/{file} binding, which already hides other workspaces' files.
 */
class StoredFilePolicy
{
    public function view(User $user, StoredFile $file): bool
    {
        return Workspace::query()->find($file->workspace_id)?->roleOf($user) !== null;
    }
}

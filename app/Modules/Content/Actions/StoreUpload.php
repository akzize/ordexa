<?php

namespace App\Modules\Content\Actions;

use App\Models\User;
use App\Modules\Content\Models\StoredFile;
use App\Modules\Project\Models\Project;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/**
 * Stores a validated upload on the private disk under a random name. The type is
 * taken from the file's content (finfo), not from the name the browser sent.
 */
class StoreUpload
{
    private const EXTENSIONS = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/gif' => 'gif', 'image/webp' => 'webp'];

    public function store(Project $project, User $uploader, UploadedFile $upload): StoredFile
    {
        $mime = (string) $upload->getMimeType();
        $disk = config('filesystems.default');
        $path = $upload->storeAs(
            "files/w{$project->workspace_id}/p{$project->id}",
            Str::uuid()->toString().'.'.self::EXTENSIONS[$mime],
            ['disk' => $disk],
        );

        $file = new StoredFile([
            'workspace_id' => $project->workspace_id,
            'project_id' => $project->id,
            'uploader_id' => $uploader->id,
            'disk' => $disk,
            'path' => $path,
            // Keep only a display name: no directories, control characters or overlong names.
            'original_name' => Str::limit(preg_replace('/[\x00-\x1F\x7F]/u', '', basename($upload->getClientOriginalName())) ?: 'image', 200, ''),
            'mime' => $mime,
            'size_bytes' => (int) $upload->getSize(),
            'sha256' => (string) hash_file('sha256', $upload->getRealPath()),
        ]);
        $file->save();

        return $file;
    }
}

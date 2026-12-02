<?php

namespace App\Modules\Content\Models;

use App\Modules\Content\Policies\StoredFilePolicy;
use Illuminate\Database\Eloquent\Attributes\UsePolicy;
use Illuminate\Database\Eloquent\Model;

/**
 * A private upload (images only for now). The bytes live on a private disk and
 * are served only through FileController, never from a public path.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $project_id
 * @property int|null $uploader_id
 * @property string $disk
 * @property string $path
 * @property string $original_name
 * @property string $mime
 * @property int $size_bytes
 * @property string $sha256
 */
#[UsePolicy(StoredFilePolicy::class)]
class StoredFile extends Model
{
    protected $table = 'files';

    protected $guarded = ['id'];

    /** Image types accepted for upload (owner decision, M06). SVG is excluded. */
    public const IMAGE_MIMES = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];

    /** Upload size limit in kilobytes (10 MB). */
    public const MAX_KB = 10240;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }

    /**
     * The authorized download path, as stored in editor image blocks.
     */
    public function url(): string
    {
        return route('files.show', ['workspace' => $this->workspace_id, 'file' => $this->id], absolute: false);
    }
}

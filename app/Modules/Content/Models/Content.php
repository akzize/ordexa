<?php

namespace App\Modules\Content\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

/**
 * An editor document, owned by exactly one record that points at it (a work item's
 * description or a project's notes). Written only through SaveContent.
 *
 * @property int $id
 * @property int $workspace_id
 * @property int|null $project_id
 * @property list<array<string, mixed>> $blocks
 * @property string $plain_text
 * @property int $schema_version
 * @property int $revision
 * @property CarbonImmutable|null $updated_at
 */
class Content extends Model
{
    protected $guarded = ['id'];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['blocks' => 'array', 'schema_version' => 'integer', 'revision' => 'integer'];
    }

    /**
     * Uploads referenced by the document's image blocks.
     *
     * @return BelongsToMany<StoredFile, $this>
     */
    public function files(): BelongsToMany
    {
        return $this->belongsToMany(StoredFile::class, 'attachments', 'content_id', 'file_id');
    }

    /**
     * What the editor needs to resume: the blocks and the revision they belong to.
     *
     * @return array{blocks: list<array<string, mixed>>, revision: int}
     */
    public function editorState(): array
    {
        return ['blocks' => $this->blocks, 'revision' => $this->revision];
    }
}

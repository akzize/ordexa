<?php

namespace App\Modules\Content\Actions;

use App\Modules\Content\BlockDocument;
use App\Modules\Content\Exceptions\ContentConflict;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\StoredFile;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Models\WorkItem;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Saves an editor document for its owning record. Each save names the revision it
 * started from; a mismatch raises ContentConflict instead of overwriting (optimistic
 * concurrency). The owner row is locked so the first save creates exactly one
 * document. Blocks are validated by BlockDocument, whose image resolver only
 * accepts uploads from the same workspace and project.
 */
class SaveContent
{
    /**
     * @param  array<mixed>  $blocks
     */
    public function forItem(WorkItem $item, array $blocks, int $baseRevision): Content
    {
        return $this->save($item, 'content_id', $item->project->workspace_id, $item->project_id, $blocks, $baseRevision);
    }

    /**
     * @param  array<mixed>  $blocks
     */
    public function forProjectNotes(Project $project, array $blocks, int $baseRevision): Content
    {
        return $this->save($project, 'notes_content_id', $project->workspace_id, $project->id, $blocks, $baseRevision);
    }

    /**
     * @param  array<mixed>  $blocks
     */
    private function save(Model $owner, string $column, int $workspaceId, int $projectId, array $blocks, int $baseRevision): Content
    {
        return DB::transaction(function () use ($owner, $column, $workspaceId, $projectId, $blocks, $baseRevision): Content {
            $owner = $owner->newQuery()->whereKey($owner->getKey())->lockForUpdate()->firstOrFail();
            $contentId = $owner->getAttribute($column);
            $content = $contentId === null ? null : Content::query()->whereKey($contentId)->lockForUpdate()->firstOrFail();

            if ($baseRevision !== ($content->revision ?? 0)) {
                throw new ContentConflict($content);
            }

            $document = BlockDocument::normalize($blocks, fn (string $url): ?int => $this->resolveImage($url, $workspaceId, $projectId));

            $content ??= new Content(['workspace_id' => $workspaceId, 'project_id' => $projectId, 'revision' => 0]);
            $content->fill([
                'blocks' => $document['blocks'],
                'plain_text' => $document['text'],
                'schema_version' => BlockDocument::SCHEMA_VERSION,
                'revision' => $content->revision + 1,
            ])->save();

            $content->files()->sync($document['fileIds']);

            if ($contentId === null) {
                // Point the owner at its new document without touching its own timestamps.
                $owner->newQuery()->toBase()->where($owner->getKeyName(), $owner->getKey())->update([$column => $content->id]);
            }

            return $content;
        });
    }

    /**
     * The file id for an image URL that is this project's own upload, else null.
     */
    private function resolveImage(string $url, int $workspaceId, int $projectId): ?int
    {
        if (! preg_match('#/files/(\d+)$#', $url, $match)) {
            return null;
        }

        $file = StoredFile::query()
            ->whereKey((int) $match[1])
            ->where('workspace_id', $workspaceId)
            ->where('project_id', $projectId)
            ->first();

        // Only the canonical relative URL counts, never an absolute or foreign one.
        return $file !== null && $file->url() === $url ? $file->id : null;
    }
}

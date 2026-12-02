<?php

namespace App\Modules\WorkItem\Actions;

use App\Models\User;
use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\BugSeverity;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Models\BugDetail;
use App\Modules\WorkItem\Models\ItemLink;
use App\Modules\WorkItem\Models\Status;
use App\Modules\WorkItem\Models\WorkItem;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Task and bug writes and their invariants: default status and position,
 * completed_at (and a bug's resolved_at) following the Done category, no subtask
 * cycles, one history row per changed tracked field, and an activity entry.
 * Each write is one transaction.
 */
class SaveWorkItem
{
    private const MAX_DEPTH = 64;

    /** Smallest position gap kept before renumbering; decimal(20,8) has 8 decimals. */
    private const MIN_GAP = 0.000001;

    /** Fields whose changes are recorded in item_history. */
    private const TRACKED = ['title', 'status_id', 'priority', 'category', 'due_at', 'estimated_minutes', 'parent_id', 'severity'];

    /** Bug text fields: a change counts as an update but is not kept in history. */
    private const BUG_TEXT = ['steps', 'expected', 'actual', 'affected_version', 'environment', 'resolution'];

    /**
     * @param  array<string, mixed>  $data  validated WorkItemRequest input
     */
    public function create(Project $project, User $actor, array $data, string $type = WorkItem::TYPE_TASK): WorkItem
    {
        return DB::transaction(function () use ($project, $actor, $data, $type): WorkItem {
            $isBug = $type === WorkItem::TYPE_BUG;
            $status = isset($data['status_id'])
                ? $project->statuses()->findOrFail((int) $data['status_id'])
                : ($project->statuses()->where('category', StatusCategory::Todo)->first() ?? $project->statuses()->firstOrFail());

            $item = new WorkItem([
                'title' => $data['title'],
                'parent_id' => $data['parent_id'] ?? null,
                'category' => $data['category'] ?? ($isBug ? WorkItemCategory::BugFix : WorkItemCategory::Feature),
                'priority' => $data['priority'] ?? WorkItemPriority::Medium,
                'due_at' => $data['due_date'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null,
            ]);
            $item->project_id = $project->id;
            $item->creator_id = $actor->id;
            $item->type = $type;
            $this->applyStatus($item, $status);
            $item->position = $this->endOfColumn($item);
            $item->save();

            if ($isBug) {
                $detail = new BugDetail(['severity' => BugSeverity::Minor, ...Arr::only($data, BugDetail::FIELDS)]);
                $detail->resolved_at = $item->completed_at;
                $item->bug()->save($detail);
            }

            Activity::record("{$type}.created", $project, $actor, $item, ['title' => $item->title]);

            return $item;
        });
    }

    /**
     * @param  array<string, mixed>  $data  validated WorkItemRequest input (any subset)
     */
    public function update(WorkItem $item, User $actor, array $data): WorkItem
    {
        return DB::transaction(function () use ($item, $actor, $data): WorkItem {
            $item = WorkItem::query()->lockForUpdate()->findOrFail($item->id);
            $before = $this->snapshot($item);

            // Bug fields live on bug_details; the request only accepts them for bugs.
            $bugData = Arr::only($data, BugDetail::FIELDS);
            $data = Arr::except($data, BugDetail::FIELDS);

            if (array_key_exists('due_date', $data)) {
                $data['due_at'] = $data['due_date'];
                unset($data['due_date']);
            }

            if (array_key_exists('parent_id', $data) && $data['parent_id'] !== $item->parent_id) {
                $this->assertNoCycle($item, $data['parent_id'] === null ? null : (int) $data['parent_id']);
            }

            $item->fill($data);

            if ($item->isDirty('status_id')) {
                $this->applyStatus($item, $item->project->statuses()->findOrFail($item->status_id));
                $item->position = $this->endOfColumn($item);
            }

            $item->save();

            if ($item->isBug() && $bugData !== []) {
                $item->bug?->fill($bugData)->save();
            }

            $this->syncResolution($item);
            $this->recordChanges($item, $actor, $before);

            return $item;
        });
    }

    /**
     * Board move: into $statusId, directly after $afterId (null = top of the column).
     * A status change is recorded once, like any other edit; reordering within a
     * column changes only the position and records nothing.
     */
    public function move(WorkItem $item, User $actor, int $statusId, ?int $afterId): WorkItem
    {
        return DB::transaction(function () use ($item, $actor, $statusId, $afterId): WorkItem {
            $item = WorkItem::query()->lockForUpdate()->findOrFail($item->id);
            $status = $item->project->statuses()->findOrFail($statusId);

            // Lock the target column so concurrent moves see the same order.
            $column = WorkItem::query()
                ->where('project_id', $item->project_id)
                ->where('status_id', $status->id)
                ->whereKeyNot($item->id)
                ->orderBy('position')
                ->orderBy('id')
                ->lockForUpdate()
                ->get(['id', 'position'])
                ->values();

            $index = 0;

            if ($afterId !== null) {
                $found = $column->search(fn (WorkItem $card): bool => $card->id === $afterId);

                if ($found === false) {
                    // The neighbour moved or vanished since the board was loaded.
                    throw ValidationException::withMessages(['after_id' => __('tasks.errors.stale_move')]);
                }

                $index = $found + 1;
            }

            $before = $this->snapshot($item);

            if ($status->id !== $item->status_id) {
                $this->applyStatus($item, $status);
            }

            $item->position = $this->positionAt($column, $index);
            $item->save();
            $this->syncResolution($item);
            $this->recordChanges($item, $actor, $before);

            return $item;
        });
    }

    public function trash(WorkItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            if ($item->children()->exists()) {
                throw ValidationException::withMessages(['item' => __('tasks.errors.has_children')]);
            }

            $item->delete();
            Activity::record("{$item->type}.trashed", $item->project, $actor, $item, ['title' => $item->title]);
        });
    }

    public function restore(WorkItem $item, User $actor): void
    {
        DB::transaction(function () use ($item, $actor): void {
            $parent = $item->parent_id === null ? null : WorkItem::withTrashed()->find($item->parent_id);

            if ($parent?->trashed()) {
                throw ValidationException::withMessages(['item' => __('tasks.errors.parent_trashed')]);
            }

            $item->restore();
            Activity::record("{$item->type}.restored", $item->project, $actor, $item, ['title' => $item->title]);
        });
    }

    /**
     * Relates a bug to another item of its project; repeating a link changes nothing.
     * The request scopes the target to the project, and item_links' composite foreign
     * keys reject a cross-project target in the database as well.
     */
    public function link(WorkItem $source, int $targetId): ItemLink
    {
        if (! $source->isBug()) {
            throw ValidationException::withMessages(['target_id' => __('bugs.errors.links_from_bugs')]);
        }

        if ($targetId === $source->id) {
            throw ValidationException::withMessages(['target_id' => __('bugs.errors.self_link')]);
        }

        return ItemLink::query()->firstOrCreate(
            ['source_id' => $source->id, 'target_id' => $targetId, 'kind' => ItemLink::KIND_RELATES],
            ['project_id' => $source->project_id],
        );
    }

    public function unlink(ItemLink $link): void
    {
        $link->delete();
    }

    /**
     * One history row per changed tracked field, then one activity entry.
     *
     * @param  array<string, mixed>  $before  snapshot taken before the change
     */
    private function recordChanges(WorkItem $item, User $actor, array $before): void
    {
        $after = $this->snapshot($item->refresh());
        $changed = array_values(array_filter(
            self::TRACKED,
            fn (string $field): bool => $before[$field] !== $after[$field],
        ));

        foreach ($changed as $field) {
            $item->history()->create([
                'actor_id' => $actor->id,
                'field' => $field,
                'old_value' => $before[$field],
                'new_value' => $after[$field],
                'occurred_at' => now(),
            ]);
        }

        if ($before['status_id'] !== $after['status_id']) {
            Activity::record("{$item->type}.status_changed", $item->project, $actor, $item, [
                'title' => $item->title,
                'from' => $before['status_id']['name'] ?? null,
                'to' => $after['status_id']['name'] ?? null,
            ]);
        } elseif ($changed !== [] || $before['bug_text'] !== $after['bug_text']) {
            Activity::record("{$item->type}.updated", $item->project, $actor, $item, ['title' => $item->title]);
        }
    }

    private function endOfColumn(WorkItem $item): string
    {
        return (string) ((float) WorkItem::withTrashed()
            ->where('project_id', $item->project_id)
            ->where('status_id', $item->status_id)
            ->whereKeyNot($item->id ?? 0)
            ->max('position') + 1);
    }

    /**
     * A position between the neighbours at $index. When repeated halving has made the
     * gap too small for decimal(20,8), the column is renumbered 1..n first.
     *
     * @param  Collection<int, WorkItem>  $column  ordered, without the moving item
     */
    private function positionAt(Collection $column, int $index): string
    {
        $previous = $index > 0 ? (float) $column[$index - 1]->position : null;
        $next = isset($column[$index]) ? (float) $column[$index]->position : null;

        if ($previous === null) {
            return $next === null ? '1' : (string) ($next - 1);
        }

        if ($next === null) {
            return (string) ($previous + 1);
        }

        if ($next - $previous < self::MIN_GAP) {
            foreach ($column as $offset => $card) {
                WorkItem::query()->whereKey($card->id)->update(['position' => $offset + 1]);
            }

            // Neighbours are now at $index and $index + 1.
            return number_format($index + 0.5, 8, '.', '');
        }

        return number_format(($previous + $next) / 2, 8, '.', '');
    }

    /**
     * A bug's resolved_at mirrors completed_at: set when it enters Done, cleared
     * when it is reopened (PRD §9 measures bug resolution by this timestamp).
     */
    private function syncResolution(WorkItem $item): void
    {
        $detail = $item->isBug() ? $item->bug : null;

        if ($detail === null) {
            return;
        }

        $detail->resolved_at = $item->completed_at;

        if ($detail->isDirty('resolved_at')) {
            $detail->save();
        }
    }

    /**
     * Sets the status and keeps completed_at in step with the Done category.
     */
    private function applyStatus(WorkItem $item, Status $status): void
    {
        $wasDone = $item->exists && $item->getOriginal('status_id') !== null
            && Status::query()->whereKey($item->getOriginal('status_id'))->value('category') === StatusCategory::Done->value;

        $item->status_id = $status->id;

        if ($status->category === StatusCategory::Done && ! $wasDone) {
            $item->completed_at = now();
        } elseif ($status->category !== StatusCategory::Done) {
            $item->completed_at = null;
        }
    }

    private function assertNoCycle(WorkItem $item, ?int $parentId): void
    {
        $current = $parentId;

        for ($depth = 0; $current !== null; $depth++) {
            if ($current === $item->id || $depth >= self::MAX_DEPTH) {
                throw ValidationException::withMessages(['parent_id' => __('tasks.errors.cycle')]);
            }

            $next = WorkItem::withTrashed()->whereKey($current)->lockForUpdate()->value('parent_id');
            $current = $next === null ? null : (int) $next;
        }
    }

    /**
     * History values: statuses and parents are snapshotted with their names.
     *
     * @return array<string, mixed>
     */
    private function snapshot(WorkItem $item): array
    {
        $item->loadMissing(['status', 'parent', 'bug']);

        return [
            'severity' => $item->bug?->severity->value,
            'bug_text' => $item->bug?->only(self::BUG_TEXT),
            'title' => $item->title,
            'status_id' => $item->status->summary(),
            'priority' => $item->priority->value,
            'category' => $item->category->value,
            'due_at' => $item->due_at?->toDateString(),
            'estimated_minutes' => $item->estimated_minutes,
            'parent_id' => $item->parent ? ['id' => $item->parent->id, 'title' => $item->parent->title] : null,
        ];
    }
}

<?php

namespace App\Modules\WorkItem\Actions;

use App\Models\User;
use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Models\Status;
use App\Modules\WorkItem\Models\WorkItem;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Task writes and their invariants: default status and position, completed_at
 * following the Done category, no subtask cycles, one history row per changed
 * tracked field, and an activity entry. Each write is one transaction.
 */
class SaveWorkItem
{
    private const MAX_DEPTH = 64;

    /** Fields whose changes are recorded in item_history. */
    private const TRACKED = ['title', 'status_id', 'priority', 'category', 'due_at', 'estimated_minutes', 'parent_id'];

    /**
     * @param  array<string, mixed>  $data  validated WorkItemRequest input
     */
    public function create(Project $project, User $actor, array $data): WorkItem
    {
        return DB::transaction(function () use ($project, $actor, $data): WorkItem {
            $status = isset($data['status_id'])
                ? $project->statuses()->findOrFail((int) $data['status_id'])
                : ($project->statuses()->where('category', StatusCategory::Todo)->first() ?? $project->statuses()->firstOrFail());

            $item = new WorkItem([
                'title' => $data['title'],
                'parent_id' => $data['parent_id'] ?? null,
                'category' => $data['category'] ?? WorkItemCategory::Feature,
                'priority' => $data['priority'] ?? WorkItemPriority::Medium,
                'due_at' => $data['due_date'] ?? null,
                'estimated_minutes' => $data['estimated_minutes'] ?? null,
            ]);
            $item->project_id = $project->id;
            $item->creator_id = $actor->id;
            $item->type = WorkItem::TYPE_TASK;
            $this->moveToStatus($item, $status);
            $item->save();

            Activity::record('task.created', $project, $actor, $item, ['title' => $item->title]);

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

            if (array_key_exists('due_date', $data)) {
                $data['due_at'] = $data['due_date'];
                unset($data['due_date']);
            }

            if (array_key_exists('parent_id', $data) && $data['parent_id'] !== $item->parent_id) {
                $this->assertNoCycle($item, $data['parent_id'] === null ? null : (int) $data['parent_id']);
            }

            $item->fill($data);

            if ($item->isDirty('status_id')) {
                $this->moveToStatus($item, $item->project->statuses()->findOrFail($item->status_id));
            }

            $item->save();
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
                Activity::record('task.status_changed', $item->project, $actor, $item, [
                    'title' => $item->title,
                    'from' => $before['status_id']['name'] ?? null,
                    'to' => $after['status_id']['name'] ?? null,
                ]);
            } elseif ($changed !== []) {
                Activity::record('task.updated', $item->project, $actor, $item, ['title' => $item->title]);
            }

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
            Activity::record('task.trashed', $item->project, $actor, $item, ['title' => $item->title]);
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
            Activity::record('task.restored', $item->project, $actor, $item, ['title' => $item->title]);
        });
    }

    /**
     * Sets the status, appends the item to the end of that column (M04 reorders),
     * and keeps completed_at in step with the Done category.
     */
    private function moveToStatus(WorkItem $item, Status $status): void
    {
        $wasDone = $item->exists && $item->getOriginal('status_id') !== null
            && Status::query()->whereKey($item->getOriginal('status_id'))->value('category') === StatusCategory::Done->value;

        $item->status_id = $status->id;
        $item->position = (string) ((float) WorkItem::withTrashed()
            ->where('project_id', $item->project_id)
            ->where('status_id', $status->id)
            ->max('position') + 1);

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
        $item->loadMissing(['status', 'parent']);

        return [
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

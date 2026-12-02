<?php

namespace App\Modules\WorkItem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Actions\SaveWorkItem;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Http\Requests\MoveWorkItemRequest;
use App\Modules\WorkItem\Http\Requests\WorkItemRequest;
use App\Modules\WorkItem\Models\ItemHistory;
use App\Modules\WorkItem\Models\Status;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\WorkItem\Queries\WorkItemListQuery;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * {item} is bound through Project::items() under the scoped {workspace}/{project}
 * chain, and every route also passes WorkItemPolicy.
 */
class WorkItemController extends Controller
{
    /**
     * Table and list views of one project's items: same query, same rows.
     */
    public function index(Request $request, Workspace $workspace, Project $project, WorkItemListQuery $list): Response
    {
        $state = WorkItemListQuery::normalize($request->query(), $project);
        $page = $list->paginate($project, $state);

        return Inertia::render('items/index', [
            'project' => $project->only('id', 'name'),
            'state' => $state,
            'items' => [
                'data' => array_map(fn (WorkItem $item): array => [
                    ...self::summary($item),
                    'parentTitle' => $item->parent?->title,
                    'updatedAt' => $item->updated_at?->toIso8601String(),
                ], array_values($page->items())),
                'total' => $page->total(),
                'currentPage' => $page->currentPage(),
                'lastPage' => $page->lastPage(),
                'prevUrl' => $page->previousPageUrl(),
                'nextUrl' => $page->nextPageUrl(),
            ],
            'statuses' => array_values($project->statuses->map(fn (Status $status): array => $status->summary())->all()),
            'priorities' => array_column(WorkItemPriority::cases(), 'value'),
            'categories' => array_column(WorkItemCategory::cases(), 'value'),
            'options' => [
                'sorts' => WorkItemListQuery::SORTS,
                'groups' => WorkItemListQuery::GROUPS,
                'due' => WorkItemListQuery::DUE,
                'columns' => WorkItemListQuery::COLUMNS,
                'defaultColumns' => WorkItemListQuery::DEFAULT_COLUMNS,
            ],
            'canUpdate' => $request->user()->can('updateAny', [WorkItem::class, $project]),
            'canCreate' => $request->user()->can('create', [WorkItem::class, $project]),
        ]);
    }

    /**
     * Kanban board: one column per status, cards in position order.
     */
    public function board(Request $request, Workspace $workspace, Project $project): Response
    {
        $items = $project->items()
            ->with(['status', 'parent:id,title'])
            ->orderBy('position')
            ->orderBy('id')
            ->get()
            ->groupBy('status_id');

        return Inertia::render('items/board', [
            'project' => $project->only('id', 'name'),
            'columns' => array_values($project->statuses->map(fn (Status $status): array => [
                'status' => $status->summary(),
                'items' => array_values(($items[$status->id] ?? collect())->map(fn (WorkItem $item): array => [
                    ...self::summary($item),
                    'parentTitle' => $item->parent?->title,
                ])->all()),
            ])->all()),
            'canUpdate' => $request->user()->can('updateAny', [WorkItem::class, $project]),
        ]);
    }

    public function move(MoveWorkItemRequest $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $afterId = $request->validated('after_id');
        $save->move($item, $request->user(), (int) $request->validated('status_id'), $afterId === null ? null : (int) $afterId);

        return back();
    }

    public function store(WorkItemRequest $request, Workspace $workspace, Project $project, SaveWorkItem $save): RedirectResponse
    {
        $save->create($project, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.task_created')]);

        return back();
    }

    public function show(Request $request, Workspace $workspace, Project $project, WorkItem $item): Response
    {
        $item->load(['status', 'parent', 'creator:id,name']);

        return Inertia::render('items/show', [
            'project' => $project->only('id', 'name'),
            'item' => [
                ...self::summary($item),
                'creator' => $item->creator?->name,
                'createdAt' => $item->created_at?->toIso8601String(),
                'parent' => $item->parent?->only('id', 'title'),
            ],
            'subtasks' => array_values($item->children()->with('status')->orderBy('position')->get()->map(self::summary(...))->all()),
            'history' => array_values($item->history()->with('actor:id,name')->latest('occurred_at')->latest('id')->limit(50)->get()
                ->map(fn (ItemHistory $entry): array => [
                    'id' => $entry->id,
                    'field' => $entry->field,
                    'from' => $entry->old_value,
                    'to' => $entry->new_value,
                    'actor' => $entry->actor?->name,
                    'occurredAt' => $entry->occurred_at->toIso8601String(),
                ])->all()),
            'statuses' => array_values($project->statuses->map(fn (Status $status): array => $status->summary())->all()),
            'parentOptions' => $this->parentOptions($project, $item),
            'priorities' => array_column(WorkItemPriority::cases(), 'value'),
            'categories' => array_column(WorkItemCategory::cases(), 'value'),
            'canUpdate' => $request->user()->can('update', $item),
            'canCreateSubtask' => $request->user()->can('create', [WorkItem::class, $project]),
        ]);
    }

    public function update(WorkItemRequest $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $save->update($item, $request->user(), $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.task_updated')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $save->trash($item, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.task_trashed')]);

        return redirect()->route('projects.show', [$workspace, $project]);
    }

    public function restore(Request $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $save->restore($item, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.task_restored')]);

        return back();
    }

    /**
     * @return array<string, mixed>
     */
    public static function summary(WorkItem $item): array
    {
        return [
            'id' => $item->id,
            'parentId' => $item->parent_id,
            'title' => $item->title,
            'status' => $item->status->summary(),
            'priority' => $item->priority->value,
            'category' => $item->category->value,
            'dueDate' => $item->due_at?->toDateString(),
            'estimatedMinutes' => $item->estimated_minutes,
            'completedAt' => $item->completed_at?->toIso8601String(),
            'deletedAt' => $item->deleted_at?->toIso8601String(),
        ];
    }

    /**
     * Live items that may become this item's parent: not the item or its descendants
     * (SaveWorkItem rejects cycles on its own as well).
     *
     * @return list<array{id: int, title: string}>
     */
    private function parentOptions(Project $project, WorkItem $item): array
    {
        $items = $project->items()->orderBy('title')->get(['id', 'parent_id', 'title']);
        $excluded = [$item->id];

        for ($i = 0; $i < count($excluded); $i++) {
            foreach ($items->where('parent_id', $excluded[$i]) as $child) {
                $excluded[] = $child->id;
            }
        }

        return array_values($items
            ->reject(fn (WorkItem $candidate): bool => in_array($candidate->id, $excluded, true))
            ->map(fn (WorkItem $candidate): array => ['id' => $candidate->id, 'title' => $candidate->title])
            ->all());
    }
}

<?php

namespace App\Modules\WorkItem\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Actions\SaveWorkItem;
use App\Modules\WorkItem\Enums\BugSeverity;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Http\Requests\MoveWorkItemRequest;
use App\Modules\WorkItem\Http\Requests\WorkItemRequest;
use App\Modules\WorkItem\Models\ItemHistory;
use App\Modules\WorkItem\Models\ItemLink;
use App\Modules\WorkItem\Models\Status;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\WorkItem\Queries\WorkItemListQuery;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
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
                'types' => WorkItemListQuery::TYPES,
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
            ->with(['status', 'bug', 'parent:id,title'])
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

    public function storeBug(WorkItemRequest $request, Workspace $workspace, Project $project, SaveWorkItem $save): RedirectResponse
    {
        $save->create($project, $request->user(), $request->validated(), WorkItem::TYPE_BUG);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.bug_created')]);

        return back();
    }

    public function show(Request $request, Workspace $workspace, Project $project, WorkItem $item): Response
    {
        $item->load(['status', 'parent', 'creator:id,name', 'bug', 'content']);

        return Inertia::render('items/show', [
            'project' => $project->only('id', 'name'),
            'item' => [
                ...self::summary($item),
                'creator' => $item->creator?->name,
                'createdAt' => $item->created_at?->toIso8601String(),
                'parent' => $item->parent?->only('id', 'title'),
                'bug' => $item->bug?->summary(),
            ],
            'description' => $item->content?->editorState(),
            ...$this->links($project, $item),
            'severities' => BugSeverity::values(),
            'subtasks' => array_values($item->children()->with(['status', 'bug'])->orderBy('position')->get()->map(self::summary(...))->all()),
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
        Inertia::flash('toast', ['type' => 'success', 'message' => __($item->isBug() ? 'toast.bug_updated' : 'toast.task_updated')]);

        return back();
    }

    /**
     * Relates the bug to another live item of the same project.
     */
    public function link(Request $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $validated = $request->validate([
            'target_id' => ['required', 'integer', Rule::exists('work_items', 'id')
                ->where('project_id', $project->id)
                ->whereNull('deleted_at')],
        ]);

        $save->link($item, (int) $validated['target_id']);

        return back();
    }

    public function unlink(Workspace $workspace, Project $project, WorkItem $item, ItemLink $link, SaveWorkItem $save): RedirectResponse
    {
        $save->unlink($link);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $save->trash($item, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __($item->isBug() ? 'toast.bug_trashed' : 'toast.task_trashed')]);

        return redirect()->route('projects.show', [$workspace, $project]);
    }

    public function restore(Request $request, Workspace $workspace, Project $project, WorkItem $item, SaveWorkItem $save): RedirectResponse
    {
        $save->restore($item, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __($item->isBug() ? 'toast.bug_restored' : 'toast.task_restored')]);

        return back();
    }

    /**
     * Callers eager-load `status` and `bug`.
     *
     * @return array<string, mixed>
     */
    public static function summary(WorkItem $item): array
    {
        return [
            'id' => $item->id,
            'parentId' => $item->parent_id,
            'type' => $item->type,
            'severity' => $item->isBug() ? $item->bug?->severity->value : null,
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
     * A bug's related items, the bugs that link to this item, and (for bugs that
     * may still gain links) the live items of the project that can be linked.
     *
     * @return array<string, mixed>
     */
    private function links(Project $project, WorkItem $item): array
    {
        $links = $item->links()->with('target.status', 'target.bug')->get()
            ->filter(fn (ItemLink $link): bool => $link->target !== null);
        $linkedIds = $links->pluck('target_id')->all();

        return [
            'links' => array_values($links->map(fn (ItemLink $link): array => [
                'id' => $link->id,
                'item' => self::summary($link->target),
            ])->all()),
            'linkedFrom' => array_values($item->backlinks()->with('source.status', 'source.bug')->get()
                ->filter(fn (ItemLink $link): bool => $link->source !== null)
                ->map(fn (ItemLink $link): array => self::summary($link->source))
                ->all()),
            'linkOptions' => $item->isBug()
                ? array_values($project->items()
                    ->whereKeyNot($item->id)
                    ->whereNotIn('id', $linkedIds)
                    ->orderBy('title')
                    ->get(['id', 'type', 'title'])
                    ->map(fn (WorkItem $candidate): array => $candidate->only('id', 'type', 'title'))
                    ->all())
                : [],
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

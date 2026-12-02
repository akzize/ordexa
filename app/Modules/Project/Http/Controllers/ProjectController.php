<?php

namespace App\Modules\Project\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Activity\Models\Activity;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Project\Actions\ProjectLifecycle;
use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Enums\ProjectAppearance;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Enums\ProjectStatus;
use App\Modules\Project\Http\Requests\ProjectRequest;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Queries\ProjectProgress;
use App\Modules\WorkItem\Enums\BugSeverity;
use App\Modules\WorkItem\Http\Controllers\WorkItemController;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * {project} is bound through Workspace::projects() (scopeBindings) under the
 * membership-scoped {workspace}, and every route also passes ProjectPolicy.
 */
class ProjectController extends Controller
{
    private const VIEWS = ['active', 'archived', 'trash'];

    public function __construct(private readonly ProjectProgress $progress) {}

    public function index(Request $request, Workspace $workspace): Response
    {
        $view = in_array($request->query('view'), self::VIEWS, true) ? (string) $request->query('view') : 'active';

        $query = match ($view) {
            'archived' => $workspace->projects()->whereNotNull('archived_at'),
            'trash' => $workspace->projects()->onlyTrashed(),
            default => $workspace->projects()->whereNull('archived_at'),
        };

        return Inertia::render('projects/index', [
            'view' => $view,
            'projects' => $this->presentMany($query->orderBy('name')->get()),
            'parentOptions' => $this->parentOptions($workspace),
            'canCreate' => $request->user()->can('create', [Project::class, $workspace]),
            ...$this->choices(),
        ]);
    }

    public function store(ProjectRequest $request, Workspace $workspace, SaveProject $save): RedirectResponse
    {
        $project = $save->create($workspace, $request->projectData(), $request->enabledModules());

        AuditLog::record('project.created', $request->user(), $workspace, $project);
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.project_created')]);

        return redirect()->route('projects.show', [$workspace, $project]);
    }

    public function show(Request $request, Workspace $workspace, Project $project): Response
    {
        $project->load(['parent', 'modules', 'notes']);

        return Inertia::render('projects/show', [
            'project' => $this->present($project, $this->progress->forProject($project)),
            'parent' => $project->parent?->only('id', 'name'),
            'subprojects' => $this->presentMany($project->children()->whereNull('archived_at')->orderBy('name')->get()),
            'modules' => $project->enabledModules(),
            'canUpdate' => $request->user()->can('update', $project),
            'notes' => $project->notes?->editorState(),
            'canEditNotes' => $request->user()->can('editContent', $project),
            'tasks' => $project->hasModule(ProjectModule::Tasks)
                ? $project->items()->where('type', WorkItem::TYPE_TASK)->whereNull('parent_id')->with('status')->orderBy('position')->get()
                    ->map(fn (WorkItem $item): array => WorkItemController::summary($item))->all()
                : [],
            // Open bugs first, most severe first, then the most recently reported.
            'bugs' => $project->hasModule(ProjectModule::Bugs)
                ? array_values($project->items()->where('type', WorkItem::TYPE_BUG)->with(['status', 'bug'])->latest('id')->get()
                    ->sortBy(fn (WorkItem $item): array => [
                        $item->completed_at === null ? 0 : 1,
                        array_search($item->bug?->severity, BugSeverity::cases(), true),
                    ])
                    ->map(fn (WorkItem $item): array => WorkItemController::summary($item))->all())
                : [],
            'trashedTasks' => array_values($project->items()->onlyTrashed()->with(['status', 'bug'])->latest('deleted_at')->limit(20)->get()
                ->map(fn (WorkItem $item): array => WorkItemController::summary($item))->all()),
            'canCreateTask' => $request->user()->can('create', [WorkItem::class, $project]),
            'canCreateBug' => $request->user()->can('createBug', [WorkItem::class, $project]),
            'severities' => BugSeverity::values(),
            'activity' => $project->hasModule(ProjectModule::Activity) ? $this->recentActivity($project) : [],
        ]);
    }

    public function edit(Workspace $workspace, Project $project): Response
    {
        $project->load('modules');

        return Inertia::render('projects/edit', [
            'project' => $this->present($project, $this->progress->forProject($project)),
            'modules' => $project->enabledModules(),
            'parentOptions' => $this->parentOptions($workspace, $project),
            ...$this->choices(),
        ]);
    }

    public function update(ProjectRequest $request, Workspace $workspace, Project $project, SaveProject $save): RedirectResponse
    {
        $save->update($project, $request->projectData(), $request->enabledModules());

        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.project_updated')]);

        return redirect()->route('projects.show', [$workspace, $project]);
    }

    public function archive(Request $request, Workspace $workspace, Project $project, ProjectLifecycle $lifecycle): RedirectResponse
    {
        $lifecycle->archive($project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.project_archived')]);

        return redirect()->route('projects.index', [$workspace, 'view' => 'archived']);
    }

    public function unarchive(Request $request, Workspace $workspace, Project $project, ProjectLifecycle $lifecycle): RedirectResponse
    {
        $lifecycle->unarchive($project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.project_unarchived')]);

        return back();
    }

    public function destroy(Request $request, Workspace $workspace, Project $project, ProjectLifecycle $lifecycle): RedirectResponse
    {
        $lifecycle->trash($project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.project_trashed')]);

        return redirect()->route('projects.index', [$workspace, 'view' => 'trash']);
    }

    public function restore(Request $request, Workspace $workspace, Project $project, ProjectLifecycle $lifecycle): RedirectResponse
    {
        $lifecycle->restore($project, $request->user());
        Inertia::flash('toast', ['type' => 'success', 'message' => __('toast.project_restored')]);

        return back();
    }

    /**
     * @param  Collection<int, Project>  $projects
     * @return list<array<string, mixed>>
     */
    private function presentMany(Collection $projects): array
    {
        $progress = $this->progress->forProjects($projects);

        return array_values($projects->map(fn (Project $project): array => $this->present($project, $progress[$project->id] ?? null))->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function recentActivity(Project $project): array
    {
        return array_values(Activity::query()
            ->where('project_id', $project->id)
            ->with('actor:id,name')
            ->latest('occurred_at')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Activity $activity): array => [
                'id' => $activity->id,
                'kind' => $activity->kind,
                'actor' => $activity->actor?->name,
                'payload' => $activity->payload,
                'occurredAt' => $activity->occurred_at->toIso8601String(),
            ])
            ->all());
    }

    /**
     * @return array<string, mixed>
     */
    private function present(Project $project, ?int $progress): array
    {
        return [
            'id' => $project->id,
            'parentId' => $project->parent_id,
            'name' => $project->name,
            'description' => $project->description,
            'status' => $project->status->value,
            'progressMode' => $project->progress_mode,
            'manualProgress' => $project->manual_progress,
            'progress' => $progress,
            'startDate' => $project->start_date?->toDateString(),
            'dueDate' => $project->due_date?->toDateString(),
            'icon' => $project->icon,
            'color' => $project->color,
            'archivedAt' => $project->archived_at?->toIso8601String(),
            'deletedAt' => $project->deleted_at?->toIso8601String(),
        ];
    }

    /**
     * Live, unarchived projects that can be a parent; when editing, the project itself
     * and its descendants are left out (the action still rejects cycles on its own).
     *
     * @return list<array{id: int, name: string}>
     */
    private function parentOptions(Workspace $workspace, ?Project $editing = null): array
    {
        $projects = $workspace->projects()->whereNull('archived_at')->orderBy('name')->get(['id', 'parent_id', 'name']);
        $excluded = [];

        if ($editing) {
            $excluded = [$editing->id];

            // Breadth-first over the in-memory tree collects every descendant.
            for ($i = 0; $i < count($excluded); $i++) {
                foreach ($projects->where('parent_id', $excluded[$i]) as $child) {
                    $excluded[] = $child->id;
                }
            }
        }

        return array_values($projects
            ->reject(fn (Project $project): bool => in_array($project->id, $excluded, true))
            ->map(fn (Project $project): array => ['id' => $project->id, 'name' => $project->name])
            ->all());
    }

    /**
     * @return array<string, list<string>>
     */
    private function choices(): array
    {
        return [
            'statuses' => array_column(ProjectStatus::cases(), 'value'),
            'icons' => ProjectAppearance::ICONS,
            'colors' => ProjectAppearance::COLORS,
            'moduleKeys' => ProjectModule::values(),
        ];
    }
}

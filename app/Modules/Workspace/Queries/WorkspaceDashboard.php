<?php

namespace App\Modules\Workspace\Queries;

use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Enums\ProjectStatus;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Queries\ProjectProgress;
use App\Modules\WorkItem\Enums\BugSeverity;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Workspace dashboard data. Everything starts from Workspace::projects(), so live
 * (not trashed), unarchived projects of the bound workspace are the only source.
 * Task figures come only from projects with the tasks module enabled, and the feed
 * only from projects with the activity module enabled, as on the project page.
 */
class WorkspaceDashboard
{
    private const PROJECT_LIMIT = 6;

    private const DEADLINE_LIMIT = 6;

    private const ACTIVITY_LIMIT = 8;

    private const BUG_LIMIT = 5;

    public function __construct(private readonly ProjectProgress $progress) {}

    /**
     * @return array<string, mixed>
     */
    public function for(Workspace $workspace): array
    {
        return [
            'summary' => $this->summary($workspace),
            'activeProjects' => $this->activeProjects($workspace),
            'activeProjectCount' => $this->liveProjects($workspace)->where('status', ProjectStatus::Active->value)->count(),
            'deadlines' => $this->deadlines($workspace),
            'openBugs' => $this->openBugs($workspace),
            'openBugCount' => $this->items($workspace, WorkItem::TYPE_BUG, open: true)->count(),
            'activity' => $this->activity($workspace),
        ];
    }

    /**
     * Unresolved bugs, most severe first, then the newest.
     *
     * @return list<array<string, mixed>>
     */
    private function openBugs(Workspace $workspace): array
    {
        $ranks = implode(' ', array_map(
            fn (BugSeverity $severity, int $rank): string => "when '{$severity->value}' then {$rank}",
            BugSeverity::cases(),
            array_keys(BugSeverity::cases()),
        ));

        return array_values($this->items($workspace, WorkItem::TYPE_BUG, open: true)
            ->join('bug_details', 'bug_details.work_item_id', '=', 'work_items.id')
            ->select('work_items.*')
            ->with(['status', 'bug', 'project:id,name,icon,color'])
            ->orderByRaw("case bug_details.severity {$ranks} end")
            ->latest('work_items.id')
            ->limit(self::BUG_LIMIT)
            ->get()
            ->map(fn (WorkItem $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'severity' => $item->bug?->severity->value,
                'status' => $item->status->summary(),
                'project' => $item->project->only('id', 'name', 'icon', 'color'),
            ])
            ->all());
    }

    /**
     * @return array{completedThisWeek: int, dueToday: int, overdue: int}
     */
    private function summary(Workspace $workspace): array
    {
        $today = today();

        return [
            'completedThisWeek' => $this->tasks($workspace)
                ->where('completed_at', '>=', now()->startOfWeek())
                ->count(),
            'dueToday' => $this->openTasks($workspace)
                ->whereBetween('due_at', [$today, $today->copy()->endOfDay()])
                ->count(),
            'overdue' => $this->openTasks($workspace)
                ->where('due_at', '<', $today)
                ->count(),
        ];
    }

    /**
     * Most recently touched active projects, with progress and open/total task counts.
     *
     * @return list<array<string, mixed>>
     */
    private function activeProjects(Workspace $workspace): array
    {
        $projects = $this->liveProjects($workspace)
            ->where('status', ProjectStatus::Active->value)
            ->withCount([
                'items as task_count' => fn (Builder $items) => $items->where('type', WorkItem::TYPE_TASK),
                'items as open_task_count' => fn (Builder $items) => $items
                    ->where('type', WorkItem::TYPE_TASK)
                    ->whereHas('status', fn (Builder $status) => $status->where('category', '!=', StatusCategory::Done->value)),
            ])
            ->latest('updated_at')
            ->latest('id')
            ->limit(self::PROJECT_LIMIT)
            ->get();

        $progress = $this->progress->forProjects($projects);

        return array_values($projects->map(fn (Project $project): array => [
            'id' => $project->id,
            'name' => $project->name,
            'description' => $project->description,
            'icon' => $project->icon,
            'color' => $project->color,
            'dueDate' => $project->due_date?->toDateString(),
            'progress' => $progress[$project->id] ?? null,
            'taskCount' => (int) $project->getAttribute('task_count'),
            'openTaskCount' => (int) $project->getAttribute('open_task_count'),
        ])->all());
    }

    /**
     * Open tasks with a due date, overdue first, then the soonest.
     *
     * @return list<array<string, mixed>>
     */
    private function deadlines(Workspace $workspace): array
    {
        return array_values($this->openTasks($workspace)
            ->whereNotNull('due_at')
            ->with(['status', 'project:id,name,icon,color'])
            ->orderBy('due_at')
            ->orderBy('id')
            ->limit(self::DEADLINE_LIMIT)
            ->get()
            ->map(fn (WorkItem $item): array => [
                'id' => $item->id,
                'title' => $item->title,
                'dueDate' => $item->due_at?->toDateString(),
                'status' => $item->status->summary(),
                'project' => $item->project->only('id', 'name', 'icon', 'color'),
            ])
            ->all());
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function activity(Workspace $workspace): array
    {
        $projects = $this->liveProjects($workspace)
            ->whereHas('modules', fn (Builder $modules) => $modules->where('module_key', ProjectModule::Activity->value)->where('enabled', true))
            ->pluck('name', 'id');

        return array_values(Activity::query()
            ->where('workspace_id', $workspace->id)
            ->whereIn('project_id', $projects->keys())
            ->with('actor:id,name')
            ->latest('occurred_at')
            ->latest('id')
            ->limit(self::ACTIVITY_LIMIT)
            ->get()
            ->map(fn (Activity $activity): array => [
                'id' => $activity->id,
                'kind' => $activity->kind,
                'actor' => $activity->actor?->name,
                'payload' => $activity->payload,
                'occurredAt' => $activity->occurred_at->toIso8601String(),
                'project' => ['id' => $activity->project_id, 'name' => $projects[$activity->project_id]],
            ])
            ->all());
    }

    /**
     * @return HasMany<Project, Workspace>
     */
    private function liveProjects(Workspace $workspace): HasMany
    {
        return $workspace->projects()->whereNull('archived_at');
    }

    /**
     * Live tasks or bugs in the workspace's live, unarchived projects that use the
     * matching module (tasks or bugs); `open` leaves out those in a Done status.
     *
     * @return Builder<WorkItem>
     */
    private function items(Workspace $workspace, string $type, bool $open = false): Builder
    {
        $module = $type === WorkItem::TYPE_BUG ? ProjectModule::Bugs : ProjectModule::Tasks;
        $projectIds = $this->liveProjects($workspace)
            ->whereHas('modules', fn (Builder $modules) => $modules->where('module_key', $module->value)->where('enabled', true))
            ->select('id');

        return WorkItem::query()
            ->where('work_items.type', $type)
            ->whereIn('work_items.project_id', $projectIds)
            ->when($open, fn (Builder $items) => $items
                ->whereHas('status', fn (Builder $status) => $status->where('category', '!=', StatusCategory::Done->value)));
    }

    /**
     * @return Builder<WorkItem>
     */
    private function tasks(Workspace $workspace): Builder
    {
        return $this->items($workspace, WorkItem::TYPE_TASK);
    }

    /**
     * @return Builder<WorkItem>
     */
    private function openTasks(Workspace $workspace): Builder
    {
        return $this->items($workspace, WorkItem::TYPE_TASK, open: true);
    }
}

<?php

namespace App\Modules\Project\Queries;

use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Project progress (PRD §4): manual value in manual mode; otherwise completed leaf
 * tasks / all live leaf tasks, where a leaf has no live subtasks. Zero tasks gives
 * null (no computed progress). Rounded down, so 100% means every leaf task is done.
 */
class ProjectProgress
{
    /**
     * @param  iterable<Project>  $projects
     * @return array<int, int|null> keyed by project id
     */
    public function forProjects(iterable $projects): array
    {
        $result = [];
        $calculatedIds = [];

        foreach ($projects as $project) {
            if ($project->progress_mode === Project::PROGRESS_MANUAL) {
                $result[$project->id] = $project->manual_progress;
            } else {
                $result[$project->id] = null;
                $calculatedIds[] = $project->id;
            }
        }

        if ($calculatedIds === []) {
            return $result;
        }

        $rows = DB::table('work_items as item')
            ->join('statuses as status', 'status.id', '=', 'item.status_id')
            ->whereIn('item.project_id', $calculatedIds)
            ->where('item.type', WorkItem::TYPE_TASK)
            ->whereNull('item.deleted_at')
            ->whereNotExists(fn (Builder $children) => $children
                ->selectRaw('1')
                ->from('work_items as child')
                ->whereColumn('child.parent_id', 'item.id')
                ->whereNull('child.deleted_at'))
            ->groupBy('item.project_id')
            ->selectRaw('item.project_id, count(*) as total, sum(case when status.category = ? then 1 else 0 end) as done', [StatusCategory::Done->value])
            ->get();

        foreach ($rows as $row) {
            $total = (int) $row->total;
            $result[(int) $row->project_id] = $total === 0 ? null : intdiv((int) $row->done * 100, $total);
        }

        return $result;
    }

    public function forProject(Project $project): ?int
    {
        return $this->forProjects([$project])[$project->id] ?? null;
    }
}

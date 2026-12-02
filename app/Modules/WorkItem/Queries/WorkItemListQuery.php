<?php

namespace App\Modules\WorkItem\Queries;

use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Models\WorkItem;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Table and list views share this query, so both always show the same rows (M03).
 * State lives in the URL. Unknown or invalid values are dropped rather than
 * rejected, so an edited or stale link still opens.
 */
class WorkItemListQuery
{
    public const PER_PAGE = 50;

    public const VIEWS = ['table', 'list'];

    public const SORTS = ['position', 'title', 'status', 'priority', 'due', 'created', 'updated'];

    public const GROUPS = ['none', 'status', 'priority', 'category'];

    public const DUE = ['overdue', 'today', 'week', 'none'];

    public const TYPES = [WorkItem::TYPE_TASK, WorkItem::TYPE_BUG];

    public const COLUMNS = ['status', 'priority', 'category', 'due', 'estimate', 'parent', 'updated'];

    public const DEFAULT_COLUMNS = ['status', 'priority', 'category', 'due', 'parent'];

    /** Escape character for LIKE; '!' behaves the same on MySQL and SQLite. */
    private const LIKE_ESCAPE = '!';

    /**
     * @param  array<string, mixed>  $input  raw query parameters
     * @return array{view: string, type: string|null, status: list<int>, priority: list<string>, category: list<string>, due: string|null, q: string, sort: string, dir: string, group: string, columns: list<string>}
     */
    public static function normalize(array $input, Project $project): array
    {
        $statusIds = $project->statuses->pluck('id')->all();

        return [
            'view' => self::pick($input['view'] ?? null, self::VIEWS, 'table'),
            'type' => in_array($input['type'] ?? null, self::TYPES, true) ? (string) $input['type'] : null,
            'status' => array_values(array_intersect(array_map('intval', self::list($input['status'] ?? [])), $statusIds)),
            'priority' => array_values(array_intersect(self::list($input['priority'] ?? []), array_column(WorkItemPriority::cases(), 'value'))),
            'category' => array_values(array_intersect(self::list($input['category'] ?? []), array_column(WorkItemCategory::cases(), 'value'))),
            'due' => in_array($input['due'] ?? null, self::DUE, true) ? (string) $input['due'] : null,
            'q' => mb_substr(trim(is_string($input['q'] ?? null) ? $input['q'] : ''), 0, 100),
            'sort' => self::pick($input['sort'] ?? null, self::SORTS, 'position'),
            'dir' => self::pick($input['dir'] ?? null, ['asc', 'desc'], 'asc'),
            'group' => self::pick($input['group'] ?? null, self::GROUPS, 'none'),
            'columns' => isset($input['columns'])
                ? array_values(array_intersect(self::COLUMNS, self::list($input['columns'])))
                : self::DEFAULT_COLUMNS,
        ];
    }

    /**
     * @param  array{type: string|null, status: list<int>, priority: list<string>, category: list<string>, due: string|null, q: string, sort: string, dir: string, group: string}  $state
     * @return LengthAwarePaginator<int, WorkItem>
     */
    public function paginate(Project $project, array $state): LengthAwarePaginator
    {
        $query = $project->items()->getQuery()
            ->select('work_items.*')
            ->join('statuses', 'statuses.id', '=', 'work_items.status_id')
            ->with(['status', 'bug', 'parent:id,title']);

        $this->filter($query, $state);
        $this->order($query, $state);

        return $query->paginate(self::PER_PAGE)->withQueryString();
    }

    /**
     * @param  Builder<WorkItem>  $query
     * @param  array{type: string|null, status: list<int>, priority: list<string>, category: list<string>, due: string|null, q: string}  $state
     */
    private function filter(Builder $query, array $state): void
    {
        $query
            ->when($state['type'] !== null, fn (Builder $q) => $q->where('work_items.type', $state['type']))
            ->when($state['status'] !== [], fn (Builder $q) => $q->whereIn('work_items.status_id', $state['status']))
            ->when($state['priority'] !== [], fn (Builder $q) => $q->whereIn('work_items.priority', $state['priority']))
            ->when($state['category'] !== [], fn (Builder $q) => $q->whereIn('work_items.category', $state['category']))
            ->when($state['q'] !== '', function (Builder $q) use ($state): void {
                $escaped = str_replace(
                    [self::LIKE_ESCAPE, '%', '_'],
                    [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_'],
                    $state['q'],
                );
                $q->whereRaw("work_items.title like ? escape '".self::LIKE_ESCAPE."'", ["%{$escaped}%"]);
            });

        $today = now()->startOfDay();

        match ($state['due']) {
            // Overdue and due-soon only count open work.
            'overdue' => $query->where('work_items.due_at', '<', $today)->where('statuses.category', '!=', StatusCategory::Done->value),
            'today' => $query->whereBetween('work_items.due_at', [$today, $today->endOfDay()]),
            'week' => $query->whereBetween('work_items.due_at', [$today, $today->addDays(6)->endOfDay()])->where('statuses.category', '!=', StatusCategory::Done->value),
            'none' => $query->whereNull('work_items.due_at'),
            default => null,
        };
    }

    /**
     * Grouping sorts by the group key first, so groups stay together across pages.
     *
     * @param  Builder<WorkItem>  $query
     * @param  array{sort: string, dir: string, group: string}  $state
     */
    private function order(Builder $query, array $state): void
    {
        match ($state['group']) {
            'status' => $query->orderBy('statuses.position'),
            'priority' => $this->orderByPriority($query, 'desc'),
            'category' => $query->orderBy('work_items.category'),
            default => null,
        };

        $dir = $state['dir'] === 'desc' ? 'desc' : 'asc';

        match ($state['sort']) {
            'title' => $query->orderBy('work_items.title', $dir),
            'status' => $query->orderBy('statuses.position', $dir),
            'priority' => $this->orderByPriority($query, $dir),
            // Items without a due date go last in either direction.
            'due' => $query->orderByRaw('work_items.due_at is null')->orderBy('work_items.due_at', $dir),
            'created' => $query->orderBy('work_items.created_at', $dir),
            'updated' => $query->orderBy('work_items.updated_at', $dir),
            default => $query->orderBy('statuses.position')->orderBy('work_items.position', $dir),
        };

        $query->orderBy('work_items.id');
    }

    /**
     * @param  Builder<WorkItem>  $query
     */
    private function orderByPriority(Builder $query, string $dir): void
    {
        $ranks = array_flip(array_column(WorkItemPriority::cases(), 'value'));
        $cases = implode(' ', array_map(fn (string $value, int $rank): string => "when '{$value}' then {$rank}", array_keys($ranks), $ranks));

        $query->orderByRaw("case work_items.priority {$cases} end ".($dir === 'desc' ? 'desc' : 'asc'));
    }

    /**
     * @param  list<string>  $allowed
     */
    private static function pick(mixed $value, array $allowed, string $default): string
    {
        return is_string($value) && in_array($value, $allowed, true) ? $value : $default;
    }

    /**
     * Accepts `a,b` or `a[]=..` forms.
     *
     * @return list<string>
     */
    private static function list(mixed $value): array
    {
        $values = is_array($value) ? $value : explode(',', is_string($value) ? $value : '');

        return array_values(array_filter(array_map(fn (mixed $v): string => is_scalar($v) ? (string) $v : '', $values), fn (string $v): bool => $v !== ''));
    }
}

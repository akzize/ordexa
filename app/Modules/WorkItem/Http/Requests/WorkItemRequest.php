<?php

namespace App\Modules\WorkItem\Http\Requests;

use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Create and (partial) update. Fields are optional on update so a single field such
 * as the status can change alone. Authorization happens in route middleware.
 */
class WorkItemRequest extends FormRequest
{
    /** One year, in minutes. */
    private const MAX_ESTIMATE = 525600;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');
        $creating = $this->isMethod('post');

        return [
            'title' => [$creating ? 'required' : 'sometimes', 'string', 'max:255'],
            // Statuses and parents must come from this project (the DB enforces it too).
            'status_id' => ['sometimes', 'integer', Rule::exists('statuses', 'id')->where('project_id', $project->id)],
            'parent_id' => ['sometimes', 'nullable', 'integer', Rule::exists('work_items', 'id')
                ->where('project_id', $project->id)
                ->whereNull('deleted_at')],
            'category' => ['sometimes', Rule::enum(WorkItemCategory::class)],
            'priority' => ['sometimes', Rule::enum(WorkItemPriority::class)],
            'due_date' => ['sometimes', 'nullable', 'date'],
            'estimated_minutes' => ['sometimes', 'nullable', 'integer', 'between:1,'.self::MAX_ESTIMATE],
        ];
    }
}

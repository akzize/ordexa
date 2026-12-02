<?php

namespace App\Modules\WorkItem\Http\Requests;

use App\Modules\Project\Models\Project;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Board move: target status of this project and the card to follow (null = top).
 * SaveWorkItem::move checks that the neighbour is actually in the target column.
 */
class MoveWorkItemRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Project $project */
        $project = $this->route('project');

        return [
            'status_id' => ['required', 'integer', Rule::exists('statuses', 'id')->where('project_id', $project->id)],
            'after_id' => ['present', 'nullable', 'integer'],
        ];
    }
}

<?php

namespace App\Modules\Project\Http\Requests;

use App\Modules\Project\Enums\ProjectAppearance;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Enums\ProjectStatus;
use App\Modules\Project\Models\Project;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Shared by create and update; authorization happens in route middleware.
 */
class ProjectRequest extends FormRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        /** @var Workspace $workspace */
        $workspace = $this->route('workspace');

        return [
            'name' => ['required', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
            'status' => ['required', Rule::enum(ProjectStatus::class)],
            // Parents must be live projects of this same workspace (the DB enforces the workspace too).
            'parent_id' => ['nullable', 'integer', Rule::exists('projects', 'id')
                ->where('workspace_id', $workspace->id)
                ->whereNull('deleted_at')],
            'start_date' => ['nullable', 'date'],
            'due_date' => ['nullable', 'date', 'after_or_equal:start_date'],
            'icon' => ['nullable', Rule::in(ProjectAppearance::ICONS)],
            'color' => ['nullable', Rule::in(ProjectAppearance::COLORS)],
            'progress_mode' => ['required', Rule::in([Project::PROGRESS_CALCULATED, Project::PROGRESS_MANUAL])],
            'manual_progress' => ['nullable', 'required_if:progress_mode,'.Project::PROGRESS_MANUAL, 'integer', 'between:0,100'],
            // Forms with module checkboxes send this marker, since an empty selection sends no `modules`.
            'modules_submitted' => ['sometimes', 'boolean'],
            'modules' => ['sometimes', 'array'],
            'modules.*' => ['string', Rule::in(ProjectModule::values())],
        ];
    }

    /**
     * Validated project attributes; progress is only kept in manual mode.
     *
     * @return array<string, mixed>
     */
    public function projectData(): array
    {
        $data = $this->safe()->except(['modules', 'modules_submitted']);

        if ($data['progress_mode'] !== Project::PROGRESS_MANUAL) {
            $data['manual_progress'] = null;
        }

        return $data;
    }

    /**
     * Enabled module keys: the submitted selection, or every module when the form has
     * no module checkboxes (quick create).
     *
     * @return list<string>
     */
    public function enabledModules(): array
    {
        /** @var list<string> $modules */
        $modules = $this->boolean('modules_submitted')
            ? $this->validated('modules', [])
            : ProjectModule::values();

        return array_values(array_unique($modules));
    }
}

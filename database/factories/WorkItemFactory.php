<?php

namespace Database\Factories;

use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Enums\WorkItemCategory;
use App\Modules\WorkItem\Enums\WorkItemPriority;
use App\Modules\WorkItem\Models\WorkItem;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Use in() or childOf(): items need a project whose statuses exist.
 *
 * @extends Factory<WorkItem>
 */
class WorkItemFactory extends Factory
{
    protected $model = WorkItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'type' => WorkItem::TYPE_TASK,
            'category' => WorkItemCategory::Feature,
            'title' => 'Task '.fake()->unique()->numberBetween(1, 1_000_000),
            'priority' => WorkItemPriority::Medium,
            'position' => '1',
        ];
    }

    public function in(Project $project, StatusCategory $category = StatusCategory::Todo): static
    {
        return $this->state(fn () => [
            'project_id' => $project->id,
            'status_id' => $project->statuses()->where('category', $category)->value('id'),
            'completed_at' => $category === StatusCategory::Done ? now() : null,
        ]);
    }

    public function childOf(WorkItem $parent, StatusCategory $category = StatusCategory::Todo): static
    {
        return $this->in($parent->project, $category)->state(['parent_id' => $parent->id]);
    }
}

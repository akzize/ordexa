<?php

namespace Database\Factories;

use App\Modules\Project\Actions\SaveProject;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Enums\ProjectStatus;
use App\Modules\Project\Models\Project;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    protected $model = Project::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = 'Project '.fake()->unique()->numberBetween(1, 1_000_000);

        return [
            'workspace_id' => Workspace::factory(),
            'name' => $name,
            'slug' => Str::slug($name),
            'status' => ProjectStatus::Active,
            'progress_mode' => Project::PROGRESS_CALCULATED,
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (Project $project): void {
            foreach (ProjectModule::values() as $key) {
                $project->modules()->create(['module_key' => $key, 'enabled' => true]);
            }

            SaveProject::createDefaultStatuses($project);
        });
    }

    public function in(Workspace $workspace): static
    {
        return $this->state(['workspace_id' => $workspace->id]);
    }

    public function childOf(Project $parent): static
    {
        return $this->state(['workspace_id' => $parent->workspace_id, 'parent_id' => $parent->id]);
    }
}

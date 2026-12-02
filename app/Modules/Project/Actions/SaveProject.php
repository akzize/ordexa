<?php

namespace App\Modules\Project\Actions;

use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Creates and updates projects. Owns the invariants the database can't express:
 * no nesting cycles, a unique slug per workspace, and one row per module.
 */
class SaveProject
{
    /** Guards against corrupt data looping forever while walking ancestors. */
    private const MAX_DEPTH = 64;

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $enabledModules
     */
    public function create(Workspace $workspace, array $data, array $enabledModules): Project
    {
        return DB::transaction(function () use ($workspace, $data, $enabledModules): Project {
            $project = new Project($data);
            $project->workspace_id = $workspace->id;
            $project->slug = $this->uniqueSlug($workspace, (string) $data['name']);
            $project->save();

            $this->syncModules($project, $enabledModules);
            self::createDefaultStatuses($project);

            return $project;
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  list<string>  $enabledModules
     */
    public function update(Project $project, array $data, array $enabledModules): Project
    {
        return DB::transaction(function () use ($project, $data, $enabledModules): Project {
            $parentId = isset($data['parent_id']) ? (int) $data['parent_id'] : null;

            if ($parentId !== $project->parent_id) {
                $this->assertNoCycle($project, $parentId);
            }

            $project->update($data);
            $this->syncModules($project, $enabledModules);

            return $project;
        });
    }

    /**
     * To do / In progress / Done, named in the creator's language. Custom statuses
     * come with N02.
     */
    public static function createDefaultStatuses(Project $project): void
    {
        $defaults = [
            [StatusCategory::Todo, 'slate'],
            [StatusCategory::InProgress, 'blue'],
            [StatusCategory::Done, 'green'],
        ];

        foreach ($defaults as $index => [$category, $color]) {
            $project->statuses()->create([
                'name' => __("statuses.{$category->value}"),
                'category' => $category,
                'color' => $color,
                'position' => $index + 1,
            ]);
        }
    }

    /**
     * Walks up from the proposed parent, locking each row so a concurrent move can't
     * create a cycle between the check and the write.
     */
    private function assertNoCycle(Project $project, ?int $parentId): void
    {
        $current = $parentId;

        for ($depth = 0; $current !== null; $depth++) {
            if ($current === $project->id || $depth >= self::MAX_DEPTH) {
                throw ValidationException::withMessages(['parent_id' => __('projects.errors.cycle')]);
            }

            $next = Project::withTrashed()->whereKey($current)->lockForUpdate()->value('parent_id');
            $current = $next === null ? null : (int) $next;
        }
    }

    /**
     * @param  list<string>  $enabledModules
     */
    private function syncModules(Project $project, array $enabledModules): void
    {
        foreach (ProjectModule::values() as $key) {
            $project->modules()->updateOrCreate(
                ['module_key' => $key],
                ['enabled' => in_array($key, $enabledModules, true)],
            );
        }

        $project->unsetRelation('modules');
    }

    private function uniqueSlug(Workspace $workspace, string $name): string
    {
        $base = Str::slug($name) ?: 'project';
        $taken = Project::withTrashed()
            ->where('workspace_id', $workspace->id)
            ->where('slug', 'like', $base.'%')
            ->pluck('slug')
            ->all();

        $slug = $base;

        for ($suffix = 2; in_array($slug, $taken, true); $suffix++) {
            $slug = "{$base}-{$suffix}";
        }

        return $slug;
    }
}

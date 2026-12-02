<?php

use App\Modules\Project\Models\Project;
use App\Modules\Project\Queries\ProjectProgress;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;

// PRD §4: completed leaf tasks / all live leaf tasks; no tasks means no progress.
beforeEach(function () {
    $this->project = Project::factory()->create();
    $this->progress = app(ProjectProgress::class);
});

test('a project without tasks has no calculated progress', function () {
    expect($this->progress->forProject($this->project))->toBeNull();
});

test('progress counts done leaf tasks over all leaf tasks, rounded down', function () {
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create();
    WorkItem::factory()->in($this->project, StatusCategory::InProgress)->create();
    WorkItem::factory()->in($this->project)->create();

    expect($this->progress->forProject($this->project))->toBe(33);
});

test('a parent task is not counted, only its leaf subtasks', function () {
    // The parent is "done" but its subtasks are not, so it must not inflate progress.
    $parent = WorkItem::factory()->in($this->project, StatusCategory::Done)->create();
    WorkItem::factory()->childOf($parent, StatusCategory::Done)->create();
    WorkItem::factory()->childOf($parent)->create();

    expect($this->progress->forProject($this->project))->toBe(50);
});

test('trashed tasks are ignored, and a parent whose subtasks are all trashed is a leaf again', function () {
    $parent = WorkItem::factory()->in($this->project, StatusCategory::Done)->create();
    WorkItem::factory()->childOf($parent)->create()->delete();
    WorkItem::factory()->in($this->project)->create()->delete();

    expect($this->progress->forProject($this->project))->toBe(100);
});

test('manual mode reports the manual value', function () {
    $this->project->update(['progress_mode' => 'manual', 'manual_progress' => 20]);
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create();

    expect($this->progress->forProject($this->project))->toBe(20);
});

test('progress for several projects is computed together without mixing them', function () {
    $other = Project::factory()->create();
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create();
    WorkItem::factory()->in($other)->create();

    expect($this->progress->forProjects([$this->project, $other]))
        ->toBe([$this->project->id => 100, $other->id => 0]);
});

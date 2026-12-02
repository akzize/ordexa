<?php

use App\Models\User;
use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Enums\ProjectStatus;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Support\Carbon;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    // A Wednesday, so the week (Monday start) began two days earlier.
    $this->travelTo(Carbon::parse('2026-12-02 10:00:00'));

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->project = Project::factory()->in($this->workspace)->create(['name' => 'Alpha']);
});

function dueTask(Project $project, ?string $due, StatusCategory $category = StatusCategory::Todo): WorkItem
{
    return WorkItem::factory()->in($project, $category)->create(['due_at' => $due]);
}

test('the dashboard summarises the workspace\'s tasks and active projects', function () {
    $overdue = dueTask($this->project, '2026-11-28');
    $today = dueTask($this->project, '2026-12-02', StatusCategory::InProgress);
    $later = dueTask($this->project, '2026-12-09');
    dueTask($this->project, '2026-12-01', StatusCategory::Done);
    dueTask($this->project, null);

    // Completed last week: not counted as this week's.
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create(['completed_at' => '2026-11-27 12:00:00']);

    $this->actingAs($this->owner)
        ->get(route('workspaces.show', $this->workspace))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('workspaces/show')
            ->where('canCreateProject', true)
            ->where('summary', ['completedThisWeek' => 1, 'dueToday' => 1, 'overdue' => 1])
            ->where('activeProjectCount', 1)
            ->where('activeProjects.0.name', 'Alpha')
            ->where('activeProjects.0.taskCount', 6)
            ->where('activeProjects.0.openTaskCount', 4)
            ->where('activeProjects.0.progress', 33)
            ->where('deadlines', fn ($deadlines) => collect($deadlines)->pluck('id')->all() === [$overdue->id, $today->id, $later->id])
            ->where('deadlines.1.status.category', 'in_progress')
            ->where('deadlines.1.project.name', 'Alpha'));
});

test('another workspace, archived and trashed projects stay off the dashboard', function () {
    $other = Workspace::factory()->create();
    $foreign = Project::factory()->in($other)->create();
    dueTask($foreign, '2026-12-02');
    Activity::record('task.created', $foreign, null, $foreign, ['title' => 'Foreign']);

    $archived = Project::factory()->in($this->workspace)->create(['archived_at' => now()]);
    dueTask($archived, '2026-12-02');

    $trashed = Project::factory()->in($this->workspace)->create();
    dueTask($trashed, '2026-12-02');
    $trashed->delete();

    Project::factory()->in($this->workspace)->create(['status' => ProjectStatus::Planned]);

    $this->actingAs($this->owner)
        ->get(route('workspaces.show', $this->workspace))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.dueToday', 0)
            ->where('deadlines', [])
            ->where('activity', [])
            ->where('activeProjectCount', 1)
            ->has('activeProjects', 1)
            ->where('activeProjects.0.id', $this->project->id));
});

test('task figures and the feed respect each project\'s modules', function () {
    dueTask($this->project, '2026-12-02');
    Activity::record('task.created', $this->project, $this->owner, $this->project, ['title' => 'Visible']);

    $quiet = Project::factory()->in($this->workspace)->create();
    $quiet->modules()->whereIn('module_key', [ProjectModule::Tasks->value, ProjectModule::Activity->value])->update(['enabled' => false]);
    dueTask($quiet, '2026-12-02');
    Activity::record('task.created', $quiet, $this->owner, $quiet, ['title' => 'Hidden']);

    $this->actingAs($this->owner)
        ->get(route('workspaces.show', $this->workspace))
        ->assertInertia(fn (Assert $page) => $page
            ->where('summary.dueToday', 1)
            ->has('deadlines', 1)
            ->has('activity', 1)
            ->where('activity.0.payload.title', 'Visible')
            ->where('activity.0.actor', $this->owner->name)
            ->where('activity.0.project', ['id' => $this->project->id, 'name' => 'Alpha']));
});

test('the sidebar lists only the bound workspace\'s live projects', function () {
    $child = Project::factory()->childOf($this->project)->create(['name' => 'Beta']);
    Project::factory()->in($this->workspace)->create(['archived_at' => now()]);
    Project::factory()->in(Workspace::factory()->create())->create();

    $this->actingAs($this->owner)
        ->get(route('projects.index', $this->workspace))
        ->assertInertia(fn (Assert $page) => $page
            ->where('workspaceNav.canCreateProject', true)
            ->where('workspaceNav.projects', [
                ['id' => $this->project->id, 'parentId' => null, 'name' => 'Alpha', 'icon' => null, 'color' => null],
                ['id' => $child->id, 'parentId' => $this->project->id, 'name' => 'Beta', 'icon' => null, 'color' => null],
            ]));
});

test('members see the dashboard but cannot create projects', function () {
    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member)
        ->get(route('workspaces.show', $this->workspace))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('canCreateProject', false)
            ->where('workspaceNav.canCreateProject', false)
            ->has('activeProjects', 1));
});

test('pages outside a workspace have no workspace navigation', function () {
    $this->actingAs($this->owner)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('workspaceNav', null));
});

<?php

use App\Models\User;
use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->project = Project::factory()->in($this->workspace)->create();
});

function itemRoute(string $name, WorkItem $item): string
{
    return route($name, [$item->project->workspace_id, $item->project_id, $item->id]);
}

function statusOf(Project $project, StatusCategory $category): int
{
    return $project->statuses()->where('category', $category)->value('id');
}

test('new projects get default statuses', function () {
    expect($this->project->statuses->pluck('category')->map->value->all())
        ->toBe(['todo', 'in_progress', 'done']);
});

test('a task is created with defaults and recorded in activity', function () {
    $this->actingAs($this->owner)
        ->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'Écrire le rapport'])
        ->assertSessionHasNoErrors();

    $item = WorkItem::sole();

    expect($item->status->category)->toBe(StatusCategory::Todo)
        ->and($item->priority->value)->toBe('medium')
        ->and($item->creator_id)->toBe($this->owner->id)
        ->and($item->completed_at)->toBeNull()
        ->and(Activity::where('kind', 'task.created')->sole()->payload)->toBe(['title' => 'Écrire le rapport']);
});

test('status transitions persist history and completion time', function () {
    $item = WorkItem::factory()->in($this->project)->create();
    $this->actingAs($this->owner);

    $this->patch(itemRoute('items.update', $item), ['status_id' => statusOf($this->project, StatusCategory::Done)])
        ->assertSessionHasNoErrors();
    expect($item->refresh()->completed_at)->not->toBeNull();

    $this->patch(itemRoute('items.update', $item), ['status_id' => statusOf($this->project, StatusCategory::InProgress)]);
    expect($item->refresh()->completed_at)->toBeNull();

    $history = $item->history()->orderBy('id')->get();

    expect($history)->toHaveCount(2)
        ->and($history[0]->field)->toBe('status_id')
        ->and($history[0]->old_value['name'])->toBe('To do')
        ->and($history[0]->new_value['name'])->toBe('Done')
        ->and($history[0]->actor_id)->toBe($this->owner->id)
        ->and($history[1]->new_value['category'])->toBe('in_progress')
        ->and(Activity::where('kind', 'task.status_changed')->count())->toBe(2);
});

test('only changed fields are recorded', function () {
    $item = WorkItem::factory()->in($this->project)->create(['title' => 'Old']);

    $this->actingAs($this->owner)->patch(itemRoute('items.update', $item), [
        'title' => 'New',
        'priority' => 'medium',
        'due_date' => '2026-12-24',
        'estimated_minutes' => 90,
    ]);

    expect($item->history()->pluck('field')->sort()->values()->all())
        ->toBe(['due_at', 'estimated_minutes', 'title']);
});

test('subtasks nest within the same project', function () {
    $parent = WorkItem::factory()->in($this->project)->create();

    $this->actingAs($this->owner)
        ->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'Sub', 'parent_id' => $parent->id])
        ->assertSessionHasNoErrors();

    expect(WorkItem::latest('id')->first()->parent_id)->toBe($parent->id);
});

test('nesting across projects is denied by validation and by the database', function () {
    $otherProject = Project::factory()->in($this->workspace)->create();
    $foreign = WorkItem::factory()->in($otherProject)->create();

    $this->actingAs($this->owner)
        ->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'Sub', 'parent_id' => $foreign->id])
        ->assertSessionHasErrors('parent_id');

    expect(fn () => WorkItem::factory()->in($this->project)->create(['parent_id' => $foreign->id]))
        ->toThrow(QueryException::class);
});

test('a status from another project is denied by validation and by the database', function () {
    $otherProject = Project::factory()->in($this->workspace)->create();
    $item = WorkItem::factory()->in($this->project)->create();
    $foreignStatus = statusOf($otherProject, StatusCategory::Done);

    $this->actingAs($this->owner)
        ->patch(itemRoute('items.update', $item), ['status_id' => $foreignStatus])
        ->assertSessionHasErrors('status_id');

    expect(fn () => $item->forceFill(['status_id' => $foreignStatus])->save())->toThrow(QueryException::class);
});

test('subtask cycles are rejected', function () {
    $root = WorkItem::factory()->in($this->project)->create();
    $child = WorkItem::factory()->childOf($root)->create();

    $this->actingAs($this->owner)
        ->patch(itemRoute('items.update', $root), ['parent_id' => $child->id])
        ->assertSessionHasErrors('parent_id');

    $this->patch(itemRoute('items.update', $root), ['parent_id' => $root->id])->assertSessionHasErrors('parent_id');

    expect($root->refresh()->parent_id)->toBeNull();
});

test('another tenant cannot reach a task through any route', function () {
    $item = WorkItem::factory()->in($this->project)->create(['title' => 'Private']);
    $intruder = User::factory()->create();
    $intruderWorkspace = Workspace::factory()->ownedBy($intruder)->create();
    $intruderProject = Project::factory()->in($intruderWorkspace)->create();

    $this->actingAs($intruder);

    $routes = [
        [$this->workspace->id, $this->project->id],     // the real path: not a member
        [$intruderWorkspace->id, $intruderProject->id], // own project, foreign item id
    ];

    foreach ($routes as [$workspaceId, $projectId]) {
        $params = [$workspaceId, $projectId, $item->id];
        $this->get(route('items.show', $params))->assertNotFound();
        $this->patch(route('items.update', $params), ['title' => 'Hijacked'])->assertNotFound();
        $this->delete(route('items.destroy', $params))->assertNotFound();
    }

    $this->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'Injected'])->assertNotFound();

    expect($item->refresh()->title)->toBe('Private')->and(WorkItem::count())->toBe(1);
});

test('a member can view tasks but not change them', function () {
    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $item = WorkItem::factory()->in($this->project)->create();

    $this->actingAs($member);

    $this->get(itemRoute('items.show', $item))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('items/show')->where('canUpdate', false));
    $this->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'X'])->assertForbidden();
    $this->patch(itemRoute('items.update', $item), ['title' => 'X'])->assertForbidden();
});

test('archived projects and projects without the tasks module accept no new tasks', function () {
    $this->actingAs($this->owner);

    $this->project->modules()->where('module_key', 'tasks')->update(['enabled' => false]);
    $this->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'X'])->assertForbidden();

    $this->project->modules()->where('module_key', 'tasks')->update(['enabled' => true]);
    $item = WorkItem::factory()->in($this->project)->create();
    $this->project->forceFill(['archived_at' => now()])->save();

    $this->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'X'])->assertForbidden();
    $this->patch(itemRoute('items.update', $item), ['title' => 'X'])->assertForbidden();
});

test('trash and restore, with subtask rules', function () {
    $parent = WorkItem::factory()->in($this->project)->create();
    $child = WorkItem::factory()->childOf($parent)->create();
    $this->actingAs($this->owner);

    $this->delete(itemRoute('items.destroy', $parent))->assertSessionHasErrors('item');

    $this->delete(itemRoute('items.destroy', $child))->assertRedirect();
    $this->delete(itemRoute('items.destroy', $parent))->assertRedirect();
    $this->post(itemRoute('items.restore', $child))->assertSessionHasErrors('item');

    $this->post(itemRoute('items.restore', $parent))->assertSessionHasNoErrors();
    $this->post(itemRoute('items.restore', $child))->assertSessionHasNoErrors();

    expect(WorkItem::count())->toBe(2)
        ->and(Activity::where('kind', 'task.trashed')->count())->toBe(2);
});

test('the project page lists tasks and recent activity', function () {
    WorkItem::factory()->in($this->project)->create(['title' => 'Visible']);
    $this->actingAs($this->owner)->post(route('items.store', [$this->workspace, $this->project]), ['title' => 'Logged']);

    $this->get(route('projects.show', [$this->workspace, $this->project]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 2)
            ->has('activity', 1)
            ->where('activity.0.kind', 'task.created')
            ->where('canCreateTask', true));
});

test('deleting an account removes tasks and their history', function () {
    $item = WorkItem::factory()->in($this->project)->create();
    WorkItem::factory()->childOf($item)->create();
    $this->actingAs($this->owner)->patch(itemRoute('items.update', $item), ['title' => 'Changed']);

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    expect(WorkItem::withTrashed()->count())->toBe(0);
    $this->assertDatabaseCount('item_history', 0);
    $this->assertDatabaseCount('statuses', 0);
});

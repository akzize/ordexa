<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Project\Enums\ProjectModule;
use App\Modules\Project\Models\Project;
use App\Modules\Project\Queries\ProjectProgress;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->otherOwner = User::factory()->create();
    $this->otherWorkspace = Workspace::factory()->ownedBy($this->otherOwner)->create();
});

function projectPayload(array $overrides = []): array
{
    return [
        'name' => 'Rapport mensuel',
        'description' => 'Synthèse des activités',
        'status' => 'active',
        'progress_mode' => 'calculated',
        ...$overrides,
    ];
}

test('an owner creates a project with every module enabled and a unique slug', function () {
    $this->actingAs($this->owner);

    $this->post(route('projects.store', $this->workspace), projectPayload())->assertRedirect();
    $this->post(route('projects.store', $this->workspace), projectPayload())->assertRedirect();

    $projects = Project::orderBy('id')->get();

    expect($projects->pluck('slug')->all())->toBe(['rapport-mensuel', 'rapport-mensuel-2'])
        ->and($projects[0]->workspace_id)->toBe($this->workspace->id)
        ->and($projects[0]->load('modules')->enabledModules())->toBe(ProjectModule::values())
        ->and(AuditLog::where('event', 'project.created')->count())->toBe(2);
});

test('project input is validated', function (array $overrides, string $field) {
    $this->actingAs($this->owner)
        ->post(route('projects.store', $this->workspace), projectPayload($overrides))
        ->assertSessionHasErrors($field);

    expect(Project::count())->toBe(0);
})->with([
    'missing name' => [['name' => ''], 'name'],
    'unknown status' => [['status' => 'unknown'], 'status'],
    'due before start' => [['start_date' => '2026-12-10', 'due_date' => '2026-12-01'], 'due_date'],
    'colour outside palette' => [['color' => 'red; background:url(x)'], 'color'],
    'icon outside allowlist' => [['icon' => 'skull'], 'icon'],
    'manual mode without progress' => [['progress_mode' => 'manual'], 'manual_progress'],
    'progress over 100' => [['progress_mode' => 'manual', 'manual_progress' => 101], 'manual_progress'],
    'unknown module' => [['modules_submitted' => 1, 'modules' => ['crm']], 'modules.0'],
]);

test('manual progress is reported and calculated progress is empty without tasks', function () {
    $manual = Project::factory()->in($this->workspace)->create(['progress_mode' => 'manual', 'manual_progress' => 40]);
    $calculated = Project::factory()->in($this->workspace)->create();

    $progress = app(ProjectProgress::class);

    expect($progress->forProject($manual))->toBe(40)->and($progress->forProject($calculated))->toBeNull();
});

test('a project can be nested under a project of the same workspace', function () {
    $parent = Project::factory()->in($this->workspace)->create();

    $this->actingAs($this->owner)
        ->post(route('projects.store', $this->workspace), projectPayload(['parent_id' => $parent->id]))
        ->assertSessionHasNoErrors();

    expect(Project::latest('id')->first()->parent_id)->toBe($parent->id);
});

test('a parent from another workspace is rejected by validation and by the database', function () {
    $foreign = Project::factory()->in($this->otherWorkspace)->create();

    $this->actingAs($this->owner)
        ->post(route('projects.store', $this->workspace), projectPayload(['parent_id' => $foreign->id]))
        ->assertSessionHasErrors('parent_id');

    expect(fn () => Project::factory()->in($this->workspace)->create(['parent_id' => $foreign->id]))
        ->toThrow(QueryException::class);
});

test('nesting cycles are rejected', function () {
    $root = Project::factory()->in($this->workspace)->create();
    $child = Project::factory()->childOf($root)->create();
    $grandchild = Project::factory()->childOf($child)->create();

    $this->actingAs($this->owner);

    foreach ([$grandchild, $root] as $newParent) {
        $this->patch(route('projects.update', [$this->workspace, $root]), projectPayload(['parent_id' => $newParent->id]))
            ->assertSessionHasErrors('parent_id');
    }

    expect($root->refresh()->parent_id)->toBeNull();
});

test('an owner edits a project and its modules', function () {
    $project = Project::factory()->in($this->workspace)->create();

    $this->actingAs($this->owner)
        ->patch(route('projects.update', [$this->workspace, $project]), projectPayload([
            'name' => 'Renamed',
            'color' => 'teal',
            'icon' => 'rocket',
            'progress_mode' => 'manual',
            'manual_progress' => 75,
            'modules_submitted' => 1,
            'modules' => ['tasks', 'docs'],
        ]))
        ->assertRedirect(route('projects.show', [$this->workspace, $project]));

    $project->refresh()->load('modules');

    expect($project->name)->toBe('Renamed')
        ->and($project->color)->toBe('teal')
        ->and(app(ProjectProgress::class)->forProject($project))->toBe(75)
        ->and($project->enabledModules())->toBe(['tasks', 'docs']);
});

test('unticking every module disables them all', function () {
    $project = Project::factory()->in($this->workspace)->create();

    $this->actingAs($this->owner)
        ->patch(route('projects.update', [$this->workspace, $project]), projectPayload(['modules_submitted' => 1]));

    expect($project->load('modules')->enabledModules())->toBe([]);
});

test('another tenant\'s project is unreachable for every action', function () {
    $foreign = Project::factory()->in($this->otherWorkspace)->create(['name' => 'Foreign']);
    $this->actingAs($this->owner);

    // Through the foreign workspace (not a member) and through the user's own workspace (wrong scope).
    foreach ([$this->otherWorkspace, $this->workspace] as $workspace) {
        $this->get(route('projects.show', [$workspace, $foreign]))->assertNotFound();
        $this->get(route('projects.edit', [$workspace, $foreign]))->assertNotFound();
        $this->patch(route('projects.update', [$workspace, $foreign]), projectPayload(['name' => 'Hijacked']))->assertNotFound();
        $this->post(route('projects.archive', [$workspace, $foreign]))->assertNotFound();
        $this->delete(route('projects.destroy', [$workspace, $foreign]))->assertNotFound();
        $this->post(route('projects.restore', [$workspace, $foreign]))->assertNotFound();
    }

    $this->post(route('projects.store', $this->otherWorkspace), projectPayload())->assertNotFound();

    expect($foreign->refresh()->name)->toBe('Foreign')
        ->and($foreign->trashed())->toBeFalse()
        ->and($foreign->archived_at)->toBeNull()
        ->and(Project::count())->toBe(1);
});

test('the project list only shows the workspace\'s own projects', function () {
    Project::factory()->in($this->workspace)->create(['name' => 'Mine']);
    Project::factory()->in($this->otherWorkspace)->create(['name' => 'Theirs']);

    $this->actingAs($this->owner)
        ->get(route('projects.index', $this->workspace))
        ->assertInertia(fn (Assert $page) => $page
            ->component('projects/index')
            ->has('projects', 1)
            ->where('projects.0.name', 'Mine')
            ->where('canCreate', true));
});

test('a member can view projects but not manage them', function () {
    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $project = Project::factory()->in($this->workspace)->create();

    $this->actingAs($member);

    $this->get(route('projects.show', [$this->workspace, $project]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canUpdate', false));
    $this->post(route('projects.store', $this->workspace), projectPayload())->assertForbidden();
    $this->patch(route('projects.update', [$this->workspace, $project]), projectPayload())->assertForbidden();
    $this->delete(route('projects.destroy', [$this->workspace, $project]))->assertForbidden();
});

test('archive and unarchive', function () {
    $project = Project::factory()->in($this->workspace)->create();
    $this->actingAs($this->owner);

    $this->post(route('projects.archive', [$this->workspace, $project]))->assertRedirect();
    expect($project->refresh()->isArchived())->toBeTrue();

    $this->get(route('projects.index', $this->workspace))->assertInertia(fn (Assert $page) => $page->has('projects', 0));
    $this->get(route('projects.index', [$this->workspace, 'view' => 'archived']))->assertInertia(fn (Assert $page) => $page->has('projects', 1));

    $this->delete(route('projects.unarchive', [$this->workspace, $project]))->assertRedirect();
    expect($project->refresh()->isArchived())->toBeFalse()
        ->and(AuditLog::whereIn('event', ['project.archived', 'project.unarchived'])->count())->toBe(2);
});

test('trash and restore', function () {
    $project = Project::factory()->in($this->workspace)->create();
    $this->actingAs($this->owner);

    $this->delete(route('projects.destroy', [$this->workspace, $project]))->assertRedirect();
    expect($project->refresh()->trashed())->toBeTrue();

    $this->get(route('projects.show', [$this->workspace, $project]))->assertNotFound();
    $this->get(route('projects.index', [$this->workspace, 'view' => 'trash']))->assertInertia(fn (Assert $page) => $page->has('projects', 1));

    $this->post(route('projects.restore', [$this->workspace, $project]))->assertRedirect();
    expect($project->refresh()->trashed())->toBeFalse()
        ->and(AuditLog::whereIn('event', ['project.trashed', 'project.restored'])->count())->toBe(2);
});

test('projects with live subprojects cannot be archived or trashed', function () {
    $parent = Project::factory()->in($this->workspace)->create();
    Project::factory()->childOf($parent)->create();
    $this->actingAs($this->owner);

    $this->post(route('projects.archive', [$this->workspace, $parent]))->assertSessionHasErrors('project');
    $this->delete(route('projects.destroy', [$this->workspace, $parent]))->assertSessionHasErrors('project');

    expect($parent->refresh()->isArchived())->toBeFalse()->and($parent->trashed())->toBeFalse();
});

test('a subproject cannot come back while its parent is archived or trashed', function () {
    $parent = Project::factory()->in($this->workspace)->create();
    $child = Project::factory()->childOf($parent)->create();
    $this->actingAs($this->owner);

    $this->post(route('projects.archive', [$this->workspace, $child]));
    $this->post(route('projects.archive', [$this->workspace, $parent]));
    $this->delete(route('projects.unarchive', [$this->workspace, $child]))->assertSessionHasErrors('project');
    expect($child->refresh()->isArchived())->toBeTrue();

    $this->delete(route('projects.unarchive', [$this->workspace, $parent]));
    $this->delete(route('projects.destroy', [$this->workspace, $child]));
    $this->delete(route('projects.destroy', [$this->workspace, $parent]))->assertSessionHasNoErrors();
    $this->post(route('projects.restore', [$this->workspace, $child]))->assertSessionHasErrors('project');

    expect($child->refresh()->trashed())->toBeTrue();
});

test('deleting an account removes its workspaces\' projects, including nested and trashed ones', function () {
    $parent = Project::factory()->in($this->workspace)->create();
    Project::factory()->childOf($parent)->create();
    Project::factory()->in($this->workspace)->create()->delete();
    $foreign = Project::factory()->in($this->otherWorkspace)->create();

    $this->actingAs($this->owner)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    expect(Project::withTrashed()->pluck('id')->all())->toBe([$foreign->id]);
    $this->assertModelMissing($this->workspace);
});

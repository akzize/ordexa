<?php

use App\Models\User;
use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\BugSeverity;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\BugDetail;
use App\Modules\WorkItem\Models\ItemLink;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Database\QueryException;
use Inertia\Testing\AssertableInertia as Assert;

// M05: bug lifecycle; acceptance: resolution timestamp recorded, task links scoped.
beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->project = Project::factory()->in($this->workspace)->create();
});

function bugRoute(string $name, WorkItem $item, array $extra = []): string
{
    return route($name, [$item->project->workspace_id, $item->project_id, $item->id, ...$extra]);
}

function doneStatus(Project $project, StatusCategory $category = StatusCategory::Done): int
{
    return $project->statuses()->where('category', $category)->value('id');
}

test('a bug is reported with its details and recorded in activity', function () {
    $this->actingAs($this->owner)
        ->post(route('bugs.store', [$this->workspace, $this->project]), [
            'title' => 'Card snaps back on fast drop',
            'severity' => 'major',
            'steps' => "1. Drag a card\n2. Drop it quickly",
            'expected' => 'The card stays in the new column.',
            'actual' => 'The card returns to its old column.',
            'affected_version' => '0.4.0',
            'environment' => 'Safari 18, macOS',
        ])
        ->assertSessionHasNoErrors();

    $bug = WorkItem::sole();

    expect($bug->type)->toBe(WorkItem::TYPE_BUG)
        ->and($bug->category->value)->toBe('bug_fix')
        ->and($bug->status->category)->toBe(StatusCategory::Todo)
        ->and($bug->bug->severity)->toBe(BugSeverity::Major)
        ->and($bug->bug->steps)->toContain('Drag a card')
        ->and($bug->bug->environment)->toBe('Safari 18, macOS')
        ->and($bug->bug->resolved_at)->toBeNull()
        ->and(Activity::where('kind', 'bug.created')->sole()->payload)->toBe(['title' => 'Card snaps back on fast drop']);
});

test('severity defaults to minor and must be a known value', function () {
    $this->actingAs($this->owner);
    $url = route('bugs.store', [$this->workspace, $this->project]);

    $this->post($url, ['title' => 'Typo'])->assertSessionHasNoErrors();
    expect(BugDetail::sole()->severity)->toBe(BugSeverity::Minor);

    $this->post($url, ['title' => 'Bad', 'severity' => 'apocalyptic'])->assertSessionHasErrors('severity');
});

test('resolving a bug records the resolution timestamp, reopening clears it', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $this->actingAs($this->owner);

    $this->patch(bugRoute('items.update', $bug), [
        'status_id' => doneStatus($this->project),
        'resolution' => 'Fixed the drop handler.',
    ])->assertSessionHasNoErrors();

    $detail = $bug->bug->refresh();
    expect($detail->resolved_at)->not->toBeNull()
        ->and($detail->resolved_at->equalTo($bug->refresh()->completed_at))->toBeTrue()
        ->and($detail->resolution)->toBe('Fixed the drop handler.')
        ->and(Activity::where('kind', 'bug.status_changed')->count())->toBe(1);

    $this->patch(bugRoute('items.update', $bug), ['status_id' => doneStatus($this->project, StatusCategory::InProgress)]);
    expect($detail->refresh()->resolved_at)->toBeNull();
});

test('moving a bug on the board into Done resolves it', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();

    $this->actingAs($this->owner)
        ->patch(bugRoute('items.move', $bug), ['status_id' => doneStatus($this->project), 'after_id' => null])
        ->assertSessionHasNoErrors();

    expect($bug->bug->refresh()->resolved_at)->not->toBeNull();
});

test('severity changes are kept in history, text edits count as updates', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $this->actingAs($this->owner);

    $this->patch(bugRoute('items.update', $bug), ['severity' => 'critical']);
    $this->patch(bugRoute('items.update', $bug), ['actual' => 'Crashes.']);

    $history = $bug->history()->get();
    expect($history)->toHaveCount(1)
        ->and($history[0]->field)->toBe('severity')
        ->and($history[0]->old_value)->toBe('minor')
        ->and($history[0]->new_value)->toBe('critical')
        ->and(Activity::where('kind', 'bug.updated')->count())->toBe(2);
});

test('bug fields are ignored on tasks', function () {
    $task = WorkItem::factory()->in($this->project)->create();

    $this->actingAs($this->owner)
        ->patch(bugRoute('items.update', $task), ['severity' => 'critical', 'title' => 'Renamed'])
        ->assertSessionHasNoErrors();

    expect($task->refresh()->title)->toBe('Renamed')->and(BugDetail::count())->toBe(0);
});

test('a bug links to related tasks of its own project, once', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $task = WorkItem::factory()->in($this->project)->create(['title' => 'Rewrite drop handler']);
    $this->actingAs($this->owner);

    $this->post(bugRoute('items.links.store', $bug), ['target_id' => $task->id])->assertSessionHasNoErrors();
    $this->post(bugRoute('items.links.store', $bug), ['target_id' => $task->id])->assertSessionHasNoErrors();

    $link = ItemLink::sole();
    expect($link->project_id)->toBe($this->project->id)->and($link->target_id)->toBe($task->id);

    $this->get(bugRoute('items.show', $bug))->assertInertia(fn (Assert $page) => $page
        ->where('item.type', 'bug')
        ->where('item.bug.severity', 'minor')
        ->where('links.0.item.title', 'Rewrite drop handler')
        ->where('linkOptions', []));

    $this->get(bugRoute('items.show', $task))->assertInertia(fn (Assert $page) => $page
        ->where('linkedFrom.0.id', $bug->id));

    $this->delete(bugRoute('items.links.destroy', $bug, [$link->id]))->assertRedirect();
    expect(ItemLink::count())->toBe(0);
});

test('links across projects are denied by validation and by the database', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $foreign = WorkItem::factory()->in(Project::factory()->in($this->workspace)->create())->create();

    $this->actingAs($this->owner)
        ->post(bugRoute('items.links.store', $bug), ['target_id' => $foreign->id])
        ->assertSessionHasErrors('target_id');

    expect(fn () => ItemLink::query()->create([
        'project_id' => $this->project->id,
        'source_id' => $bug->id,
        'target_id' => $foreign->id,
        'kind' => ItemLink::KIND_RELATES,
    ]))->toThrow(QueryException::class);
});

test('self-links, links from tasks and trashed targets are rejected', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $task = WorkItem::factory()->in($this->project)->create();
    $trashed = WorkItem::factory()->in($this->project)->create();
    $trashed->delete();
    $this->actingAs($this->owner);

    $this->post(bugRoute('items.links.store', $bug), ['target_id' => $bug->id])->assertSessionHasErrors('target_id');
    $this->post(bugRoute('items.links.store', $task), ['target_id' => $bug->id])->assertSessionHasErrors('target_id');
    $this->post(bugRoute('items.links.store', $bug), ['target_id' => $trashed->id])->assertSessionHasErrors('target_id');

    expect(ItemLink::count())->toBe(0);
});

test('a link of another bug cannot be removed through this bug', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $other = WorkItem::factory()->in($this->project)->bug()->create();
    $task = WorkItem::factory()->in($this->project)->create();
    $link = ItemLink::query()->create(['project_id' => $this->project->id, 'source_id' => $other->id, 'target_id' => $task->id, 'kind' => ItemLink::KIND_RELATES]);

    $this->actingAs($this->owner)
        ->delete(bugRoute('items.links.destroy', $bug, [$link->id]))
        ->assertNotFound();

    expect($link->exists())->toBeTrue();
});

test('the bugs module gates reporting; members and other tenants cannot report or link', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $task = WorkItem::factory()->in($this->project)->create();
    $url = route('bugs.store', [$this->workspace, $this->project]);

    $this->project->modules()->where('module_key', 'bugs')->update(['enabled' => false]);
    $this->actingAs($this->owner)->post($url, ['title' => 'X'])->assertForbidden();
    $this->project->modules()->where('module_key', 'bugs')->update(['enabled' => true]);

    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->actingAs($member);
    $this->post($url, ['title' => 'X'])->assertForbidden();
    $this->post(bugRoute('items.links.store', $bug), ['target_id' => $task->id])->assertForbidden();
    $this->get(bugRoute('items.show', $bug))->assertOk();

    $this->actingAs(User::factory()->create());
    $this->post($url, ['title' => 'X'])->assertNotFound();
    $this->get(bugRoute('items.show', $bug))->assertNotFound();

    expect(WorkItem::count())->toBe(2)->and(ItemLink::count())->toBe(0);
});

test('the project page and list views separate bugs from tasks', function () {
    WorkItem::factory()->in($this->project)->create(['title' => 'A task']);
    WorkItem::factory()->in($this->project)->bug(BugSeverity::Trivial)->create(['title' => 'Trivial bug']);
    WorkItem::factory()->in($this->project)->bug(BugSeverity::Critical)->create(['title' => 'Critical bug']);
    WorkItem::factory()->in($this->project, StatusCategory::Done)->bug(BugSeverity::Critical)->create(['title' => 'Fixed bug']);
    $this->actingAs($this->owner);

    $this->get(route('projects.show', [$this->workspace, $this->project]))
        ->assertInertia(fn (Assert $page) => $page
            ->has('tasks', 1)
            ->where('bugs', fn ($bugs) => collect($bugs)->pluck('title')->all() === ['Critical bug', 'Trivial bug', 'Fixed bug'])
            ->where('bugs.0.severity', 'critical')
            ->where('canCreateBug', true));

    $this->get(route('items.index', [$this->workspace, $this->project, 'type' => 'bug']))
        ->assertInertia(fn (Assert $page) => $page
            ->where('state.type', 'bug')
            ->where('items.total', 3));

    $this->get(route('items.index', [$this->workspace, $this->project, 'type' => 'nonsense']))
        ->assertInertia(fn (Assert $page) => $page->where('state.type', null)->where('items.total', 4));
});

test('the dashboard lists open bugs by severity from projects using the bugs module', function () {
    WorkItem::factory()->in($this->project)->bug(BugSeverity::Minor)->create(['title' => 'Minor']);
    WorkItem::factory()->in($this->project)->bug(BugSeverity::Critical)->create(['title' => 'Critical']);
    WorkItem::factory()->in($this->project, StatusCategory::Done)->bug(BugSeverity::Critical)->create();

    $quiet = Project::factory()->in($this->workspace)->create();
    $quiet->modules()->where('module_key', 'bugs')->update(['enabled' => false]);
    WorkItem::factory()->in($quiet)->bug(BugSeverity::Critical)->create();

    WorkItem::factory()->in(Project::factory()->create())->bug(BugSeverity::Critical)->create();

    $this->actingAs($this->owner)
        ->get(route('workspaces.show', $this->workspace))
        ->assertInertia(fn (Assert $page) => $page
            ->where('openBugCount', 2)
            ->where('openBugs', fn ($bugs) => collect($bugs)->pluck('title')->all() === ['Critical', 'Minor'])
            ->where('openBugs.0.project.id', $this->project->id));
});

test('trashing a bug keeps its details; purging an account removes details and links', function () {
    $bug = WorkItem::factory()->in($this->project)->bug()->create();
    $task = WorkItem::factory()->in($this->project)->create();
    $this->actingAs($this->owner);
    $this->post(bugRoute('items.links.store', $bug), ['target_id' => $task->id]);

    $this->delete(bugRoute('items.destroy', $bug))->assertRedirect();
    expect(Activity::where('kind', 'bug.trashed')->count())->toBe(1)
        ->and(BugDetail::count())->toBe(1);

    $this->post(bugRoute('items.restore', $bug))->assertSessionHasNoErrors();

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
    $this->assertDatabaseCount('bug_details', 0);
    $this->assertDatabaseCount('item_links', 0);
});

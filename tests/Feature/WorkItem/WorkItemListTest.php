<?php

use App\Models\User;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\WorkItem\Queries\WorkItemListQuery;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->project = Project::factory()->in($this->workspace)->create();
    $this->actingAs($this->owner);
});

function listItems(array $query = []): TestResponse
{
    return test()->get(route('items.index', [test()->workspace, test()->project, ...$query]));
}

/** Titles of the listed items, in order. */
function listedTitles(array $query = []): array
{
    $titles = [];

    listItems($query)->assertInertia(function (Assert $page) use (&$titles) {
        $titles = array_column($page->toArray()['props']['items']['data'], 'title');
    });

    return $titles;
}

test('filters by status, priority, category and title search', function () {
    $done = $this->project->statuses()->where('category', StatusCategory::Done)->value('id');
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create(['title' => 'Shipped release', 'priority' => 'high']);
    WorkItem::factory()->in($this->project)->create(['title' => 'Write docs', 'category' => 'documentation']);
    WorkItem::factory()->in($this->project)->create(['title' => '50% done_draft']);

    expect(listedTitles(['status' => [$done]]))->toBe(['Shipped release'])
        ->and(listedTitles(['priority' => ['high']]))->toBe(['Shipped release'])
        ->and(listedTitles(['category' => ['documentation']]))->toBe(['Write docs'])
        ->and(listedTitles(['q' => 'docs']))->toBe(['Write docs'])
        // LIKE wildcards in the search are literal characters.
        ->and(listedTitles(['q' => '50%']))->toBe(['50% done_draft'])
        ->and(listedTitles(['q' => '_']))->toBe(['50% done_draft']);
});

test('due filters only count open work as overdue or due soon', function () {
    WorkItem::factory()->in($this->project)->create(['title' => 'Late', 'due_at' => now()->subDays(2)]);
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create(['title' => 'Late but done', 'due_at' => now()->subDays(2)]);
    WorkItem::factory()->in($this->project)->create(['title' => 'Soon', 'due_at' => now()->addDays(3)]);
    WorkItem::factory()->in($this->project)->create(['title' => 'Someday']);

    expect(listedTitles(['due' => 'overdue']))->toBe(['Late'])
        ->and(listedTitles(['due' => 'week']))->toBe(['Soon'])
        ->and(listedTitles(['due' => 'none']))->toBe(['Someday']);
});

test('sorts by title, priority and due date, with undated items last', function () {
    WorkItem::factory()->in($this->project)->create(['title' => 'B', 'priority' => 'low', 'due_at' => now()->addDays(5)]);
    WorkItem::factory()->in($this->project)->create(['title' => 'A', 'priority' => 'urgent']);
    WorkItem::factory()->in($this->project)->create(['title' => 'C', 'priority' => 'medium', 'due_at' => now()->addDay()]);

    expect(listedTitles(['sort' => 'title']))->toBe(['A', 'B', 'C'])
        ->and(listedTitles(['sort' => 'title', 'dir' => 'desc']))->toBe(['C', 'B', 'A'])
        ->and(listedTitles(['sort' => 'priority', 'dir' => 'desc']))->toBe(['A', 'C', 'B'])
        ->and(listedTitles(['sort' => 'due']))->toBe(['C', 'B', 'A'])
        ->and(listedTitles(['sort' => 'due', 'dir' => 'desc']))->toBe(['B', 'C', 'A']);
});

test('grouping keeps each group together before the chosen sort', function () {
    WorkItem::factory()->in($this->project, StatusCategory::Done)->create(['title' => 'A done']);
    WorkItem::factory()->in($this->project)->create(['title' => 'Z todo']);
    WorkItem::factory()->in($this->project, StatusCategory::InProgress)->create(['title' => 'M doing']);
    WorkItem::factory()->in($this->project)->create(['title' => 'B todo']);

    expect(listedTitles(['group' => 'status', 'sort' => 'title']))
        ->toBe(['B todo', 'Z todo', 'M doing', 'A done']);
});

test('results are paginated and pages keep the filters', function () {
    WorkItem::factory()->count(WorkItemListQuery::PER_PAGE + 5)->in($this->project)->create(['priority' => 'high']);
    WorkItem::factory()->in($this->project)->create(['priority' => 'low']);

    listItems(['priority' => ['high']])->assertInertia(fn (Assert $page) => $page
        ->has('items.data', WorkItemListQuery::PER_PAGE)
        ->where('items.total', WorkItemListQuery::PER_PAGE + 5)
        ->where('items.lastPage', 2)
        ->where('items.nextUrl', fn (string $url) => str_contains(urldecode($url), 'priority[0]=high') && str_contains($url, 'page=2')));

    listItems(['priority' => ['high'], 'page' => 2])->assertInertia(fn (Assert $page) => $page->has('items.data', 5));
});

test('invalid or foreign parameters are ignored', function () {
    $otherProject = Project::factory()->in($this->workspace)->create();
    $foreignStatus = $otherProject->statuses()->value('id');
    WorkItem::factory()->in($this->project)->create(['title' => 'Only']);

    listItems([
        'status' => [$foreignStatus, 'x'],
        'priority' => ['nope'],
        'sort' => 'password',
        'dir' => 'sideways',
        'group' => 'owner',
        'due' => 'yesterday',
        'view' => 'kanban',
        'columns' => ['status', 'secret'],
        'page' => 'abc',
    ])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->has('items.data', 1)
        ->where('state.status', [])
        ->where('state.sort', 'position')
        ->where('state.dir', 'asc')
        ->where('state.group', 'none')
        ->where('state.view', 'table')
        ->where('state.columns', ['status']));
});

test('table and list views show the same items', function () {
    WorkItem::factory()->count(3)->in($this->project)->create();

    $query = ['sort' => 'title', 'priority' => ['medium']];

    expect(listedTitles([...$query, 'view' => 'table']))
        ->toBe(listedTitles([...$query, 'view' => 'list']))
        ->toHaveCount(3);
});

test('an inline status change persists across reloads and records history', function () {
    $item = WorkItem::factory()->in($this->project)->create();
    $done = $this->project->statuses()->where('category', StatusCategory::Done)->value('id');

    $this->from(route('items.index', [$this->workspace, $this->project]))
        ->patch(route('items.update', [$this->workspace, $this->project, $item]), ['status_id' => $done])
        ->assertRedirect(route('items.index', [$this->workspace, $this->project]));

    listItems()->assertInertia(fn (Assert $page) => $page->where('items.data.0.status.id', $done));
    expect($item->history()->where('field', 'status_id')->count())->toBe(1);
});

test('the list is scoped to the project and its workspace', function () {
    $intruder = User::factory()->create();
    $intruderWorkspace = Workspace::factory()->ownedBy($intruder)->create();
    WorkItem::factory()->in($this->project)->create();
    WorkItem::factory()->in(Project::factory()->in($this->workspace)->create())->create(['title' => 'Other project']);

    expect(listedTitles())->not->toContain('Other project');

    $this->actingAs($intruder)
        ->get(route('items.index', [$this->workspace, $this->project]))
        ->assertNotFound();
    $this->get(route('items.index', [$intruderWorkspace, $this->project]))->assertNotFound();
});

test('members see the list without inline editing', function () {
    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member)
        ->get(route('items.index', [$this->workspace, $this->project]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('items/index')->where('canUpdate', false)->where('canCreate', false));
});

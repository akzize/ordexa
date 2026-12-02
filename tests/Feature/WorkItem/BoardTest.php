<?php

use App\Models\User;
use App\Modules\Activity\Models\Activity;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Enums\StatusCategory;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->project = Project::factory()->in($this->workspace)->create();
    $this->todo = $this->project->statuses()->where('category', StatusCategory::Todo)->value('id');
    $this->doing = $this->project->statuses()->where('category', StatusCategory::InProgress)->value('id');
    $this->done = $this->project->statuses()->where('category', StatusCategory::Done)->value('id');
    $this->actingAs($this->owner);
});

/** Creates tasks A, B, C... in To do, in that order. */
function column(int $count): array
{
    return collect(range(0, $count - 1))
        ->map(fn (int $i) => WorkItem::factory()->in(test()->project)->create(['title' => chr(65 + $i), 'position' => $i + 1]))
        ->all();
}

function move(WorkItem $item, int $statusId, ?WorkItem $after): TestResponse
{
    return test()
        ->from(route('items.board', [test()->workspace, test()->project]))
        ->patch(route('items.move', [test()->workspace, test()->project, $item]), [
            'status_id' => $statusId,
            'after_id' => $after?->id,
        ]);
}

/** Titles per status id, in board order. */
function board(): array
{
    $columns = [];

    test()->get(route('items.board', [test()->workspace, test()->project]))
        ->assertInertia(function (Assert $page) use (&$columns) {
            foreach ($page->toArray()['props']['columns'] as $column) {
                $columns[$column['status']['id']] = array_column($column['items'], 'title');
            }
        });

    return $columns;
}

test('the board shows one column per status with cards in order', function () {
    column(2);

    expect(board())->toBe([$this->todo => ['A', 'B'], $this->doing => [], $this->done => []]);
});

test('moving to another column updates the status once, with history and activity', function () {
    [$a] = column(1);

    move($a, $this->done, null)->assertSessionHasNoErrors()->assertRedirect();

    $a->refresh();
    expect($a->status_id)->toBe($this->done)
        ->and($a->completed_at)->not->toBeNull()
        ->and($a->history()->count())->toBe(1)
        ->and($a->history()->value('field'))->toBe('status_id')
        ->and(Activity::where('kind', 'task.status_changed')->count())->toBe(1)
        ->and(board()[$this->done])->toBe(['A']);
});

test('cards can be placed at the top, between two cards, or after another card', function () {
    [$a, $b, $c] = column(3);

    move($c, $this->todo, null);
    expect(board()[$this->todo])->toBe(['C', 'A', 'B']);

    move($c, $this->todo, $a);
    expect(board()[$this->todo])->toBe(['A', 'C', 'B']);

    move($a, $this->todo, $b);
    expect(board()[$this->todo])->toBe(['C', 'B', 'A']);
});

test('reordering within a column records no history or activity', function () {
    [$a, $b] = column(2);

    move($a, $this->todo, $b)->assertSessionHasNoErrors();

    expect($a->history()->count())->toBe(0)
        ->and(Activity::count())->toBe(0);
});

test('repeated inserts at the same spot renumber the column without losing order', function () {
    [$a, $b] = column(2);
    $titles = ['A'];

    // Each insert halves the gap after A; enough of them exhaust decimal(20,8).
    for ($i = 0; $i < 30; $i++) {
        $card = WorkItem::factory()->in($this->project)->create(['title' => "N{$i}", 'position' => 100 + $i]);
        move($card, $this->todo, $a)->assertSessionHasNoErrors();
        array_splice($titles, 1, 0, ["N{$i}"]);
    }

    $titles[] = 'B';

    expect(board()[$this->todo])->toBe($titles);
    expect(WorkItem::query()->where('status_id', $this->todo)->distinct()->count('position'))->toBe(32);
});

test('a rejected move changes nothing', function (Closure $makeRequest) {
    [$a, $b] = column(2);
    $snapshot = fn () => WorkItem::where('project_id', $this->project->id)->orderBy('id')->get(['id', 'status_id', 'position'])->toArray();
    $before = $snapshot();

    $makeRequest($a, $b)->assertSessionHasErrors();

    expect($snapshot())->toBe($before)
        ->and($a->history()->count())->toBe(0);
})->with([
    'neighbour in another column (stale board)' => [fn ($a, $b) => move($a, test()->done, $b)],
    'neighbour is the card itself' => [fn ($a) => move($a, test()->todo, $a)],
    'neighbour from another project' => [fn ($a) => move($a, test()->todo, WorkItem::factory()->in(Project::factory()->in(test()->workspace)->create())->create())],
    'status from another project' => [fn ($a) => move($a, Project::factory()->in(test()->workspace)->create()->statuses()->value('id'), null)],
]);

test('members and archived projects cannot move cards', function () {
    [$a] = column(1);
    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($member)->get(route('items.board', [$this->workspace, $this->project]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('items/board')->where('canUpdate', false));
    move($a, $this->done, null)->assertForbidden();

    $this->actingAs($this->owner);
    $this->project->forceFill(['archived_at' => now()])->save();
    move($a, $this->done, null)->assertForbidden();

    expect($a->refresh()->status_id)->toBe($this->todo);
});

test('another tenant cannot see the board or move its cards', function () {
    [$a] = column(1);
    $intruder = User::factory()->create();
    Workspace::factory()->ownedBy($intruder)->create();

    $this->actingAs($intruder);
    $this->get(route('items.board', [$this->workspace, $this->project]))->assertNotFound();
    move($a, $this->done, null)->assertNotFound();

    expect($a->refresh()->status_id)->toBe($this->todo);
});

<?php

use App\Models\User;
use App\Modules\Content\Models\Content;
use App\Modules\Content\Models\StoredFile;
use App\Modules\Project\Models\Project;
use App\Modules\WorkItem\Models\WorkItem;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

// M06 acceptance: reload preserves blocks; conflict is surfaced; private images authorized.
beforeEach(function () {
    Storage::fake('local');

    $this->owner = User::factory()->create();
    $this->workspace = Workspace::factory()->ownedBy($this->owner)->create();
    $this->project = Project::factory()->in($this->workspace)->create();
    $this->item = WorkItem::factory()->in($this->project)->create();
});

function doc(string $text, array $more = []): array
{
    return [
        ['id' => 'b1', 'type' => 'paragraph', 'props' => ['textAlignment' => 'left'], 'content' => [['type' => 'text', 'text' => $text, 'styles' => ['italic' => true]]], 'children' => []],
        ...$more,
    ];
}

function descriptionUrl(WorkItem $item): string
{
    return route('items.description.update', [$item->project->workspace_id, $item->project_id, $item->id]);
}

function uploadImage(Project $project, ?UploadedFile $file = null)
{
    return test()->postJson(route('files.store', [$project->workspace_id, $project->id]), [
        'file' => $file ?? UploadedFile::fake()->image('Capture d’écran.png', 40, 30),
    ]);
}

test('a description is created on first save and survives a reload', function () {
    $this->actingAs($this->owner);

    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('Première version'), 'revision' => 0])
        ->assertOk()->assertJson(['revision' => 1]);

    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('Deuxième version'), 'revision' => 1])
        ->assertOk()->assertJson(['revision' => 2]);

    $content = Content::sole();
    expect($this->item->refresh()->content_id)->toBe($content->id)
        ->and($content->workspace_id)->toBe($this->workspace->id)
        ->and($content->project_id)->toBe($this->project->id)
        ->and($content->plain_text)->toBe('Deuxième version')
        ->and($content->schema_version)->toBe(1);

    $this->get(route('items.show', [$this->workspace, $this->project, $this->item]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('description.revision', 2)
            ->where('description.blocks.0.content.0.text', 'Deuxième version')
            ->where('description.blocks.0.content.0.styles', ['italic' => true]));
});

test('text is stored verbatim: spaces between runs and empty props survive the request', function () {
    $blocks = [[
        'id' => 'b1', 'type' => 'paragraph', 'props' => [], 'children' => [], 'content' => [
            ['type' => 'text', 'text' => '  Indented and ', 'styles' => []],
            ['type' => 'text', 'text' => 'bold', 'styles' => ['bold' => true]],
            ['type' => 'text', 'text' => ' end ', 'styles' => []],
        ],
    ], ['id' => 'i1', 'type' => 'image', 'props' => ['url' => '', 'caption' => '', 'name' => ''], 'children' => []]];

    $this->actingAs($this->owner)
        ->putJson(descriptionUrl($this->item), ['blocks' => $blocks, 'revision' => 0])
        ->assertOk();

    $saved = Content::sole()->blocks;
    expect(array_column($saved[0]['content'], 'text'))->toBe(['  Indented and ', 'bold', ' end '])
        ->and($saved[1]['props'])->toBe(['name' => '', 'url' => '', 'caption' => '']);
});

test('a stale revision is a conflict that returns the current document', function () {
    $this->actingAs($this->owner);
    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('From tab A'), 'revision' => 0])->assertOk();

    // Tab B also started from an empty description.
    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('From tab B'), 'revision' => 0])
        ->assertStatus(409)
        ->assertJson(['revision' => 1])
        ->assertJsonPath('blocks.0.content.0.text', 'From tab A');

    expect(Content::sole()->plain_text)->toBe('From tab A');

    // Choosing "keep mine" resends against the current revision.
    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('From tab B'), 'revision' => 1])->assertOk();
    expect(Content::sole()->plain_text)->toBe('From tab B');
});

test('invalid documents are rejected without saving', function () {
    $this->actingAs($this->owner);

    $this->putJson(descriptionUrl($this->item), ['blocks' => [['id' => 'x', 'type' => 'table', 'props' => [], 'content' => [], 'children' => []]], 'revision' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks');
    $this->putJson(descriptionUrl($this->item), ['blocks' => 'not a list', 'revision' => 0])
        ->assertUnprocessable();

    expect(Content::count())->toBe(0);
});

test('project notes are saved for the project', function () {
    $this->actingAs($this->owner)
        ->putJson(route('projects.notes.update', [$this->workspace, $this->project]), ['blocks' => doc('Runbook'), 'revision' => 0])
        ->assertOk();

    $this->get(route('projects.show', [$this->workspace, $this->project]))
        ->assertInertia(fn (Assert $page) => $page
            ->where('notes.revision', 1)
            ->where('notes.blocks.0.content.0.text', 'Runbook')
            ->where('canEditNotes', true));
});

test('an image is stored privately and served only to workspace members', function () {
    $this->actingAs($this->owner);

    $response = uploadImage($this->project)->assertCreated();
    $file = StoredFile::sole();

    expect($response->json('url'))->toBe("/w/{$this->workspace->id}/files/{$file->id}")
        ->and($file->mime)->toBe('image/png')
        ->and($file->original_name)->toBe('Capture d’écran.png')
        ->and($file->sha256)->toHaveLength(64)
        ->and($file->path)->not->toContain('Capture');
    Storage::disk('local')->assertExists($file->path);

    $this->get($file->url())
        ->assertOk()
        ->assertHeader('Content-Type', 'image/png')
        ->assertHeader('X-Content-Type-Options', 'nosniff');

    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->actingAs($member)->get($file->url())->assertOk();

    $this->actingAs(User::factory()->create())->get($file->url())->assertNotFound();

    $other = User::factory()->create();
    $otherWorkspace = Workspace::factory()->ownedBy($other)->create();
    $this->actingAs($other)->get(route('files.show', [$otherWorkspace, $file]))->assertNotFound();

    auth()->logout();
    $this->get($file->url())->assertRedirect(route('login'));
});

test('only images within the size limit are accepted', function (Closure $makeFile) {
    $this->actingAs($this->owner);

    uploadImage($this->project, $makeFile())->assertUnprocessable()->assertJsonValidationErrors('file');

    expect(StoredFile::count())->toBe(0);
})->with([
    'svg' => [fn () => UploadedFile::fake()->createWithContent('logo.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>')],
    // A real temp file: fake uploads report their type from the name, real ones from the bytes.
    'html renamed to png' => [function () {
        $path = tempnam(sys_get_temp_dir(), 'upl');
        file_put_contents($path, '<html><script>alert(1)</script></html>');

        return new UploadedFile($path, 'shot.png', 'image/png', null, true);
    }],
    'pdf' => [fn () => UploadedFile::fake()->create('report.pdf', 100, 'application/pdf')],
    'over 10 MB' => [fn () => UploadedFile::fake()->image('big.png')->size(StoredFile::MAX_KB + 1)],
]);

test('documents may only show images uploaded to the same project', function () {
    $this->actingAs($this->owner);
    $own = StoredFile::query()->findOrFail(uploadImage($this->project)->json('id'));

    $otherProject = Project::factory()->in($this->workspace)->create();
    $foreign = StoredFile::query()->findOrFail(uploadImage($otherProject)->json('id'));

    $image = fn (string $url) => ['id' => 'img', 'type' => 'image', 'props' => ['url' => $url, 'caption' => ''], 'children' => []];

    $this->putJson(descriptionUrl($this->item), ['blocks' => [$image($foreign->url())], 'revision' => 0])
        ->assertUnprocessable()->assertJsonValidationErrors('blocks');
    $this->putJson(descriptionUrl($this->item), ['blocks' => [$image('https://example.test/tracker.png')], 'revision' => 0])
        ->assertUnprocessable();

    $this->putJson(descriptionUrl($this->item), ['blocks' => [$image($own->url())], 'revision' => 0])->assertOk();
    expect(Content::sole()->files()->pluck('files.id')->all())->toBe([$own->id]);

    // Removing the image from the document drops the attachment.
    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('No image'), 'revision' => 1])->assertOk();
    expect(Content::sole()->files()->count())->toBe(0);
});

test('members, other tenants and archived projects cannot write content', function () {
    $member = User::factory()->create();
    $this->workspace->members()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $notesUrl = route('projects.notes.update', [$this->workspace, $this->project]);

    $this->actingAs($member);
    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('x'), 'revision' => 0])->assertForbidden();
    $this->putJson($notesUrl, ['blocks' => doc('x'), 'revision' => 0])->assertForbidden();
    uploadImage($this->project)->assertForbidden();

    $this->actingAs(User::factory()->create());
    $this->putJson(descriptionUrl($this->item), ['blocks' => doc('x'), 'revision' => 0])->assertNotFound();
    uploadImage($this->project)->assertNotFound();

    $this->project->forceFill(['archived_at' => now()])->save();
    $this->actingAs($this->owner);
    $this->putJson($notesUrl, ['blocks' => doc('x'), 'revision' => 0])->assertForbidden();
    uploadImage($this->project)->assertForbidden();

    expect(Content::count())->toBe(0)->and(StoredFile::count())->toBe(0);
});

test('deleting an account removes its documents, files and stored bytes', function () {
    $this->actingAs($this->owner);
    $file = StoredFile::query()->findOrFail(uploadImage($this->project)->json('id'));
    $image = ['id' => 'img', 'type' => 'image', 'props' => ['url' => $file->url(), 'caption' => ''], 'children' => []];
    $this->putJson(descriptionUrl($this->item), ['blocks' => [$image], 'revision' => 0])->assertOk();
    $this->putJson(route('projects.notes.update', [$this->workspace, $this->project]), ['blocks' => doc('Notes'), 'revision' => 0])->assertOk();

    $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');

    $this->assertDatabaseCount('contents', 0);
    $this->assertDatabaseCount('files', 0);
    $this->assertDatabaseCount('attachments', 0);
    Storage::disk('local')->assertMissing($file->path);
});

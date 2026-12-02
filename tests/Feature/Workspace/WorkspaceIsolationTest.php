<?php

use App\Models\User;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;
use Inertia\Testing\AssertableInertia as Assert;

// Two synthetic tenants (F04 acceptance: neither can read or mutate the other's workspace).
beforeEach(function () {
    $this->alice = User::factory()->create();
    $this->aliceWorkspace = Workspace::factory()->ownedBy($this->alice)->create(['name' => 'Alice HQ']);

    $this->bob = User::factory()->create();
    $this->bobWorkspace = Workspace::factory()->ownedBy($this->bob)->create(['name' => 'Bob HQ']);
});

test('guests are redirected to the login page', function () {
    $this->get(route('workspaces.show', $this->aliceWorkspace))->assertRedirect(route('login'));
});

test('an owner can open their workspace', function () {
    $this->actingAs($this->alice)
        ->get(route('workspaces.show', $this->aliceWorkspace))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('workspaces/show')
            ->where('workspace', ['id' => $this->aliceWorkspace->id, 'name' => 'Alice HQ'])
            ->where('currentWorkspace', ['id' => $this->aliceWorkspace->id, 'name' => 'Alice HQ', 'canUpdate' => true])
            ->where('canUpdate', true));
});

test('another tenant\'s workspace cannot be read by guessing its id', function () {
    $this->actingAs($this->alice);

    $this->get(route('workspaces.show', $this->bobWorkspace))->assertNotFound();
    $this->get(route('workspaces.edit', $this->bobWorkspace))->assertNotFound();
});

test('another tenant\'s workspace cannot be mutated', function () {
    $this->actingAs($this->alice)
        ->patch(route('workspaces.update', $this->bobWorkspace), ['name' => 'Taken over'])
        ->assertNotFound();

    expect($this->bobWorkspace->refresh()->name)->toBe('Bob HQ');
});

test('malformed and unknown workspace ids are not found', function (string $id) {
    $this->actingAs($this->alice)->get("/w/{$id}")->assertNotFound();
})->with(['abc', '0', '999999', '1 OR 1=1']);

test('a member can view a workspace but cannot change it', function () {
    $carol = User::factory()->create();
    $this->aliceWorkspace->members()->attach($carol, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($carol)
        ->get(route('workspaces.show', $this->aliceWorkspace))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canUpdate', false));

    $this->get(route('workspaces.edit', $this->aliceWorkspace))->assertForbidden();
    $this->patch(route('workspaces.update', $this->aliceWorkspace), ['name' => 'Renamed'])->assertForbidden();

    expect($this->aliceWorkspace->refresh()->name)->toBe('Alice HQ');
});

test('an owner can rename their workspace', function () {
    $this->actingAs($this->alice)
        ->from(route('workspaces.edit', $this->aliceWorkspace))
        ->patch(route('workspaces.update', $this->aliceWorkspace), ['name' => 'Alice Labs'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('workspaces.edit', $this->aliceWorkspace));

    expect($this->aliceWorkspace->refresh()->name)->toBe('Alice Labs');
});

test('a workspace name is required', function () {
    $this->actingAs($this->alice)
        ->patch(route('workspaces.update', $this->aliceWorkspace), ['name' => ''])
        ->assertSessionHasErrors('name');

    expect($this->aliceWorkspace->refresh()->name)->toBe('Alice HQ');
});

test('the policy denies non-members independently of route binding', function () {
    expect($this->bob->can('view', $this->aliceWorkspace))->toBeFalse()
        ->and($this->bob->can('update', $this->aliceWorkspace))->toBeFalse()
        ->and($this->alice->can('view', $this->aliceWorkspace))->toBeTrue()
        ->and($this->alice->can('update', $this->aliceWorkspace))->toBeTrue();
});

test('pages outside a workspace share no current workspace', function () {
    $this->actingAs($this->alice)
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page->where('currentWorkspace', null));
});

test('deleting an account removes only the workspaces it owns', function () {
    $this->aliceWorkspace->members()->attach($this->bob, ['role' => WorkspaceRole::Member->value]);

    $this->actingAs($this->alice)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertRedirect('/');

    $this->assertModelMissing($this->aliceWorkspace);
    $this->assertDatabaseMissing('workspace_members', ['workspace_id' => $this->aliceWorkspace->id]);
    $this->assertModelExists($this->bobWorkspace);
    expect($this->bob->workspaces()->pluck('workspaces.id')->all())->toBe([$this->bobWorkspace->id]);
});

<?php

use App\Models\User;
use App\Modules\Workspace\Enums\WorkspaceRole;
use App\Modules\Workspace\Models\Workspace;

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('the dashboard opens the user\'s personal workspace, creating it once', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $this->get(route('dashboard'))->assertRedirect();
    $this->get(route('dashboard'))->assertRedirect();

    $workspace = Workspace::sole();

    expect($workspace->owner_id)->toBe($user->id)
        ->and($workspace->roleOf($user))->toBe(WorkspaceRole::Owner);

    $this->get(route('dashboard'))->assertRedirect(route('workspaces.show', $workspace));
});

test('the dashboard opens an existing workspace instead of creating one', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->ownedBy($user)->create();

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertRedirect(route('workspaces.show', $workspace));

    expect(Workspace::count())->toBe(1);
});

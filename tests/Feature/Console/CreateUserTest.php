<?php

use App\Models\User;
use App\Modules\Workspace\Enums\WorkspaceRole;
use Illuminate\Support\Facades\Hash;

test('the owner can provision a verified account', function () {
    $this->artisan('user:create', ['--name' => 'Owner', '--email' => 'owner@example.test'])
        ->expectsQuestion('Password', 'correct-horse-battery')
        ->expectsQuestion('Confirm password', 'correct-horse-battery')
        ->assertSuccessful();

    $user = User::sole();

    expect($user->email)->toBe('owner@example.test')
        ->and($user->email_verified_at)->not->toBeNull()
        ->and(Hash::check('correct-horse-battery', $user->password))->toBeTrue()
        ->and($user->workspaces()->sole()->roleOf($user))->toBe(WorkspaceRole::Owner);
});

test('provisioning rejects invalid input without creating an account', function () {
    User::factory()->create(['email' => 'taken@example.test']);

    $this->artisan('user:create', ['--name' => 'Owner', '--email' => 'taken@example.test'])
        ->expectsQuestion('Password', 'correct-horse-battery')
        ->expectsQuestion('Confirm password', 'different-password')
        ->assertFailed();

    expect(User::count())->toBe(1);
});

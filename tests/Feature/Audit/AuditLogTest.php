<?php

use App\Models\User;
use App\Modules\Audit\Models\AuditLog;
use App\Modules\Workspace\Models\Workspace;

test('a successful sign-in is recorded with request context', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $entry = AuditLog::where('event', 'auth.login')->sole();

    expect($entry->actor_id)->toBe($user->id)
        ->and($entry->metadata)->toHaveKeys(['ip', 'user_agent', 'remember']);
});

test('a failed sign-in never stores the submitted credentials', function () {
    $user = User::factory()->create();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'typed-secret-123']);
    $this->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'other-secret']);

    $entries = AuditLog::where('event', 'auth.failed')->orderBy('id')->get();
    $stored = $entries->toJson();

    expect($entries)->toHaveCount(2)
        ->and($entries[0]->actor_id)->toBe($user->id)
        ->and($entries[1]->actor_id)->toBeNull()
        ->and($stored)->not->toContain('typed-secret-123')
        ->and($stored)->not->toContain('other-secret')
        ->and($stored)->not->toContain('nobody@example.test');
});

test('sign-out and password changes are recorded', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->put(route('user-password.update'), [
        'current_password' => 'password',
        'password' => 'new-password',
        'password_confirmation' => 'new-password',
    ]);
    $this->post(route('logout'));

    expect(AuditLog::where('actor_id', $user->id)->pluck('event')->all())
        ->toContain('user.password_updated', 'auth.logout');
});

test('a workspace rename records who changed what', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->ownedBy($user)->create(['name' => 'Before']);

    $this->actingAs($user)->patch(route('workspaces.update', $workspace), ['name' => 'After']);

    $entry = AuditLog::where('event', 'workspace.renamed')->sole();

    expect($entry->workspace_id)->toBe($workspace->id)
        ->and($entry->actor_id)->toBe($user->id)
        ->and($entry->metadata)->toMatchArray(['from' => 'Before', 'to' => 'After']);
});

test('the audit trail survives account deletion', function () {
    $user = User::factory()->create();
    $workspace = Workspace::factory()->ownedBy($user)->create();

    $this->actingAs($user)->delete(route('profile.destroy'), ['password' => 'password']);

    $entry = AuditLog::where('event', 'account.deleted')->sole();

    expect($entry->actor_id)->toBeNull()
        ->and($entry->metadata['user_id'])->toBe($user->id)
        ->and($entry->metadata['workspace_ids'])->toBe([$workspace->id]);
});

test('secret-looking metadata keys are dropped', function () {
    $entry = AuditLog::record('test.event', metadata: [
        'password' => 'x',
        'api_token' => 'x',
        'client_secret' => 'x',
        'recovery_code' => 'x',
        'provider' => 'github',
    ]);

    expect(array_keys($entry->refresh()->metadata))->toContain('provider')
        ->not->toContain('password', 'api_token', 'client_secret', 'recovery_code');
});

test('audit entries cannot be edited', function () {
    $entry = AuditLog::record('test.event');

    expect(fn () => $entry->update(['event' => 'tampered']))->toThrow(LogicException::class);
    expect($entry->refresh()->event)->toBe('test.event');
});

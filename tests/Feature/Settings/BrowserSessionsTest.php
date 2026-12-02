<?php

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    config(['session.driver' => 'database']);
});

function insertSession(string $id, User $user, string $agent = 'Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Gecko/20100101 Firefox/140.0'): void
{
    DB::table('sessions')->insert([
        'id' => $id,
        'user_id' => $user->id,
        'ip_address' => '203.0.113.5',
        'user_agent' => $agent,
        'payload' => '',
        'last_activity' => now()->subMinutes(5)->getTimestamp(),
    ]);
}

test('the security page lists only the user\'s own sessions without exposing session ids', function () {
    $user = User::factory()->create();
    insertSession('own-session', $user);
    insertSession('foreign-session', User::factory()->create());

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->component('settings/security')
            ->has('sessions', 1, fn (Assert $session) => $session
                ->where('browser', 'Firefox')
                ->where('platform', 'Linux')
                ->where('ip_address', '203.0.113.5')
                ->where('is_current', false)
                ->has('last_active')
                ->missing('id')));
});

test('signing out other sessions removes them and rotates the remember token', function () {
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    insertSession('own-session', $user);
    insertSession('foreign-session', $other = User::factory()->create());

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->delete(route('browser-sessions.destroy'), ['password' => 'password'])
        ->assertSessionHasNoErrors()
        ->assertRedirect(route('security.edit'));

    $this->assertDatabaseMissing('sessions', ['id' => 'own-session']);
    $this->assertDatabaseHas('sessions', ['id' => 'foreign-session', 'user_id' => $other->id]);
    expect($user->refresh()->remember_token)->not->toBe('old-remember-token');
});

test('signing out other sessions requires the current password', function () {
    $user = User::factory()->create(['remember_token' => 'old-remember-token']);
    insertSession('own-session', $user);

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->delete(route('browser-sessions.destroy'), ['password' => 'wrong-password'])
        ->assertSessionHasErrors('password');

    $this->assertDatabaseHas('sessions', ['id' => 'own-session']);
    expect($user->refresh()->remember_token)->toBe('old-remember-token');
});

test('a session holding a stale password hash is logged out', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->withSession(['password_hash_web' => 'stale-hash'])
        ->get(route('dashboard'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

<?php

use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\InvalidStateException;
use Laravel\Socialite\Two\User as ProviderUser;

beforeEach(function () {
    config([
        'services.github.client_id' => 'test-client-id',
        'services.github.client_secret' => 'test-client-secret',
        'services.google.client_id' => null,
        'services.google.client_secret' => null,
    ]);
});

function fakeGithubIdentity(string $id, string $email = 'owner@example.test'): void
{
    Socialite::shouldReceive('driver->user')
        ->andReturn((new ProviderUser)->map(['id' => $id, 'email' => $email]));
}

function linkGithub(User $user, string $id): void
{
    $user->socialAccounts()->create(['provider' => 'github', 'provider_user_id' => $id]);
}

test('unconfigured or unknown providers are not available', function () {
    $this->get('/auth/google/redirect')->assertNotFound();
    $this->get('/auth/gitlab/redirect')->assertNotFound();

    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('socialProviders', ['github']));
});

test('a guest is sent to the provider with a login intent', function () {
    Socialite::shouldReceive('driver->redirect')
        ->andReturn(new RedirectResponse('https://github.com/login/oauth/authorize'));

    $this->get(route('social.redirect', 'github'))
        ->assertRedirect('https://github.com/login/oauth/authorize')
        ->assertSessionHas('social.intent', 'login');
});

test('a linked identity signs in', function () {
    $user = User::factory()->create();
    linkGithub($user, '42');
    fakeGithubIdentity('42');

    $this->withSession(['social.intent' => 'login'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect(route('dashboard', absolute: false));

    $this->assertAuthenticatedAs($user);
});

test('an unlinked identity cannot sign in even when its email matches an account', function () {
    User::factory()->create(['email' => 'owner@example.test']);
    fakeGithubIdentity('99', 'owner@example.test');

    $this->withSession(['social.intent' => 'login'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('social');

    $this->assertGuest();
    expect(User::count())->toBe(1)->and(SocialAccount::count())->toBe(0);
});

test('a callback without a matching intent is rejected', function () {
    linkGithub(User::factory()->create(), '42');
    fakeGithubIdentity('42');

    $this->get(route('social.callback', 'github'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('social');

    $this->assertGuest();
});

test('an invalid OAuth state is rejected', function () {
    Socialite::shouldReceive('driver->user')->andThrow(new InvalidStateException);

    $this->withSession(['social.intent' => 'login'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('social');

    $this->assertGuest();
});

test('linking requires a recent password confirmation', function () {
    $this->actingAs(User::factory()->create())
        ->get(route('social.redirect', 'github'))
        ->assertRedirect(route('password.confirm'));
});

test('a signed-in user can link an identity', function () {
    $user = User::factory()->create();
    fakeGithubIdentity('42');

    $this->actingAs($user)
        ->withSession(['social.intent' => 'link'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect(route('security.edit'));

    $this->assertDatabaseHas('social_accounts', [
        'user_id' => $user->id,
        'provider' => 'github',
        'provider_user_id' => '42',
    ]);
});

test('an identity linked to another user cannot be linked again', function () {
    $owner = User::factory()->create();
    linkGithub($owner, '42');
    fakeGithubIdentity('42');

    $this->actingAs($intruder = User::factory()->create())
        ->withSession(['social.intent' => 'link'])
        ->get(route('social.callback', 'github'))
        ->assertRedirect(route('security.edit'))
        ->assertSessionHasErrors('social');

    expect(SocialAccount::sole()->user_id)->toBe($owner->id)
        ->and($intruder->socialAccounts()->count())->toBe(0);
});

test('a user can unlink only their own identity', function () {
    $user = User::factory()->create();
    linkGithub($user, '42');
    linkGithub($other = User::factory()->create(), '77');

    $this->actingAs($user)
        ->from(route('security.edit'))
        ->delete(route('social.destroy', 'github'))
        ->assertRedirect(route('security.edit'));

    expect($user->socialAccounts()->count())->toBe(0)
        ->and($other->socialAccounts()->count())->toBe(1);
});

test('the security page lists enabled and linked providers', function () {
    $user = User::factory()->create();
    linkGithub($user, '42');

    $this->actingAs($user)
        ->withSession(['auth.password_confirmed_at' => time()])
        ->get(route('security.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('socialProviders', ['github'])
            ->where('linkedProviders', ['github']));
});

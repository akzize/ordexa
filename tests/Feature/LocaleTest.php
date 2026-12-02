<?php

use App\Models\User;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;

test('the default locale is used without a cookie or Accept-Language header', function () {
    $this->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'en')
            ->where('locales', ['en', 'fr'])
            ->where('translations', fn (Collection $t) => $t->get('login.title') === 'Log in to your account'));
});

test('a supported Accept-Language header selects the locale', function () {
    $this->withHeader('Accept-Language', 'fr-FR,fr;q=0.9,en;q=0.8')
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('locale', 'fr')
            ->where('translations', fn (Collection $t) => $t->get('login.title') === 'Connectez-vous à votre compte'));
});

test('an unsupported Accept-Language header falls back to the default locale', function () {
    $this->withHeader('Accept-Language', 'de-DE,de;q=0.9')
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
});

test('the locale cookie takes precedence over Accept-Language', function () {
    $this->withCookie('locale', 'fr')
        ->withHeader('Accept-Language', 'en')
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'fr'));
});

test('an unsupported locale cookie is ignored', function () {
    $this->withCookie('locale', 'de')
        ->get(route('login'))
        ->assertInertia(fn (Assert $page) => $page->where('locale', 'en'));
});

test('the html lang attribute follows the locale', function () {
    $this->withCookie('locale', 'fr')
        ->get(route('login'))
        ->assertSee('<html lang="fr"', false);
});

test('guests and users can switch to a supported locale', function () {
    $this->from(route('login'))
        ->put(route('locale.update'), ['locale' => 'fr'])
        ->assertRedirect(route('login'))
        ->assertCookie('locale', 'fr');

    $this->actingAs(User::factory()->create())
        ->from(route('dashboard'))
        ->put(route('locale.update'), ['locale' => 'en'])
        ->assertRedirect(route('dashboard'))
        ->assertCookie('locale', 'en');
});

test('switching to an unsupported locale is rejected', function () {
    $this->from(route('login'))
        ->put(route('locale.update'), ['locale' => 'de'])
        ->assertSessionHasErrors('locale')
        ->assertCookieMissing('locale');
});

test('server messages are translated into French', function () {
    $user = User::factory()->create();

    $this->withCookie('locale', 'fr')
        ->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
        ->assertSessionHasErrors(['email' => 'Ces identifiants ne correspondent à aucun compte.']);

    $this->withCookie('locale', 'fr')
        ->post(route('login.store'), [])
        ->assertSessionHasErrors(['password' => 'Le champ mot de passe est obligatoire.']);
});

test('English and French define the same non-empty interface keys', function () {
    $en = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
    $fr = json_decode(file_get_contents(lang_path('fr.json')), true, flags: JSON_THROW_ON_ERROR);

    expect(array_keys($fr))->toEqualCanonicalizing(array_keys($en))
        ->and(array_filter($en, fn ($value) => ! is_string($value) || trim($value) === ''))->toBeEmpty()
        ->and(array_filter($fr, fn ($value) => ! is_string($value) || trim($value) === ''))->toBeEmpty();
});

test('every interface key used in PHP code exists in en.json', function () {
    $en = json_decode(file_get_contents(lang_path('en.json')), true, flags: JSON_THROW_ON_ERROR);
    $missing = [];

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
        if ($file->getExtension() !== 'php') {
            continue;
        }

        preg_match_all("/__\\('([a-z_]+\\.[a-z_.]+)'/", file_get_contents($file->getPathname()), $matches);

        foreach ($matches[1] as $key) {
            if (! preg_match('/^(auth|validation|passwords|pagination)\./', $key) && ! array_key_exists($key, $en)) {
                $missing[] = $key;
            }
        }
    }

    expect($missing)->toBeEmpty();
});

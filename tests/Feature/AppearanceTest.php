<?php

// Theme and density cookies are set client-side (unencrypted) and rendered into <html>
// before first paint, so only allowlisted values may reach the markup.

test('the default theme and density are rendered', function () {
    $this->get(route('login'))
        ->assertSee('data-density="comfortable"', false)
        ->assertDontSee('class="dark"', false);
});

test('a saved compact density is rendered before first paint', function () {
    $this->withUnencryptedCookie('density', 'compact')
        ->get(route('login'))
        ->assertSee('data-density="compact"', false);
});

test('a saved dark theme is rendered before first paint', function () {
    $this->withUnencryptedCookie('appearance', 'dark')
        ->get(route('login'))
        ->assertSee('class="dark"', false);
});

test('unexpected theme and density values fall back to the defaults', function () {
    $this->withUnencryptedCookies([
        'appearance' => "dark';alert(1);//",
        'density' => '"><script>alert(1)</script>',
    ])
        ->get(route('login'))
        ->assertSee('data-density="comfortable"', false)
        ->assertSee("const appearance = 'system';", false)
        ->assertDontSee('alert(1)', false);
});

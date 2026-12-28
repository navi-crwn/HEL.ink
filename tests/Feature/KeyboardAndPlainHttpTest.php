<?php

use App\Models\Announcement;
use App\Models\HopApp;
use App\Models\User;

test('the buttons that show a password can be reached with the keyboard and say which field they belong to', function () {
    $this->withoutVite();
    $login = $this->get('/login')->assertOk()->getContent();
    $register = $this->get('/register')->assertOk()->getContent();
    expect($login.$register)->not->toContain('tabindex="-1"')
        ->and($login)->toContain('aria-controls="password"')
        ->and($register)->toContain('aria-controls="password"')->toContain('aria-controls="password_confirmation"');
});

test('the picture field of the feedback form has a name', function () {
    HopApp::create(['slug' => 'imperium', 'name' => 'Imperium', 'url' => 'https://imperium.example.test', 'enabled' => true, 'secret' => 'a-secret-that-is-long-enough-123456', 'capabilities' => ['admin_client']]);
    expect($this->withoutVite()->get('/feedback')->assertOk()->getContent())->toContain('<label for="fb-image"');
});

test('a hub on a plain http address does not ask for its styles and scripts over https', function () {
    config(['app.url' => 'http://hop.example.test:8000']);
    $csp = $this->withoutVite()->get('http://hop.example.test:8000/login')->headers->get('Content-Security-Policy');
    expect($csp)->toContain("default-src 'self'")->not->toContain('upgrade-insecure-requests');

    // On https, also behind a proxy that hands the request on over http, it stays.
    config(['app.url' => 'https://hub.example.test']);
    expect($this->get('http://hub.example.test/login')->headers->get('Content-Security-Policy'))->toContain('upgrade-insecure-requests');
    config(['app.url' => 'http://hop.example.test']);
    expect($this->get('https://hop.example.test/login')->headers->get('Content-Security-Policy'))->toContain('upgrade-insecure-requests');
});

test('an open menu or dialog keeps the keyboard, and a closed menu is skipped', function () {
    $user = User::factory()->create();
    $home = $this->withoutVite()->get('/')->assertOk()->getContent();
    expect($home)->toMatch('/<div id="app-menu"[^>]* x-modal="open"/');

    $page = $this->actingAs($user)->withSession(['2fa_verified' => true])->get('/settings')->assertOk()->getContent();
    expect($page)->toMatch('/<aside [^>]*id="side-menu"[^>]* :inert="phone && !nav"/s')
        // Sent closed: on a phone it lay over the page until the script had run.
        ->toMatch('/<aside class="[^"]* -translate-x-full [^"]*lg:translate-x-0"[^>]* :class="\{ \'-translate-x-full\': !nav \}"/')
        ->toMatch('/<main [^>]*:inert="phone && nav"/')
        ->toMatch('/<header [^>]*:inert="phone && nav"/')
        ->toMatch('/<button [^>]*:aria-expanded="nav" aria-controls="side-menu"/')
        ->toMatch('/<div [^>]*x-modal="showModal"[^>]* aria-labelledby="delete-account-title"/');
});

test('a refused username stays in the field next to the reason', function () {
    $this->withoutVite()->actingAs(User::factory()->create(['username' => 'rani']));
    $this->from('/settings')->followingRedirects()->patch('/profile', ['name' => 'Rani', 'username' => 'admin', 'email' => auth()->user()->email, '_profile_form' => '1'])
        ->assertSee('That username is reserved.')->assertSee("current: 'rani', value: 'admin'", false);
});

test('a long title in the list of announcements breaks instead of making the page scroll sideways', function () {
    Announcement::create(['title' => str_repeat('a', 150), 'body' => 'x', 'level' => 'info']);
    $this->withoutVite()->actingAs(User::factory()->owner()->create())->withSession(['2fa_verified' => true])->get('/admin/announcements')->assertOk()
        ->assertSee('class="min-w-0 max-w-full break-words font-medium text-ink hover:underline">'.str_repeat('a', 150), false);
});

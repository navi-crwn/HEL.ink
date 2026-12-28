<?php

use App\Models\HopApp;
use App\Models\User;

/*
 * Markup defects found by html-validate on the rendered hub pages (A2-S3-17). The <style> inside <div>
 * errors come from packages/ui (switcher-assets, account-menu) and are not covered here.
 */

function hubPage($test, string $uri, ?User $user = null): string
{
    $req = $test;
    if ($user) {
        $req = $req->actingAs($user)->withSession(['2fa_verified' => true]);
    }

    return $req->get($uri)->assertOk()->getContent();
}

beforeEach(fn () => $this->withoutVite());

test('hidden CSRF inputs carry no autocomplete attribute', function () {
    expect(hubPage($this, '/login'))
        ->toContain('name="_token"')
        ->not->toMatch('/<input[^>]*type="hidden"[^>]*autocomplete=/i');
});

test('the FAQ lists are not <dl> elements holding <details>', function () {
    $html = hubPage($this, '/faq');

    expect($html)->toContain('<details')->not->toContain('<dl');
});

test('the two-factor challenge does not nest the sign-out form inside the code form', function () {
    $user = User::factory()->create(['two_factor_secret' => encrypt('ABCDEFGHIJKLMNOP'), 'two_factor_recovery_codes' => encrypt('[]'), 'two_factor_confirmed_at' => now()]);
    $html = $this->withoutVite()->actingAs($user)->get('/two-factor-challenge')->assertOk()->getContent();

    $open = 0;
    $deepest = 0;
    preg_match_all('#<form\b|</form>#i', $html, $m);
    foreach ($m[0] as $tag) {
        $open += strtolower($tag) === '</form>' ? -1 : 1;
        $deepest = max($deepest, $open);
    }
    expect($deepest)->toBe(1)->and($html)->toContain(route('logout'));
});

test('forms have a submit button and the announcement title input has a type', function () {
    $user = User::factory()->create();
    expect(hubPage($this, '/settings', $user))->toMatch('#<form[^>]*profile/avatar[^>]*>.*?<button[^>]*type="submit"#s');
    expect(hubPage($this, '/admin/announcements', User::factory()->admin()->create()))->toContain('id="a-title" name="title" type="text"');
});

test('login, register and password reset carry an og:title and the sign-in notices an h1', function () {
    foreach (['/login', '/register', '/forgot-password'] as $uri) {
        expect(hubPage($this, $uri))->toContain('property="og:title"');
    }
    expect(hubPage($this, '/suspended'))->toContain('<h1');
    expect(hubPage($this, '/verify-email', User::factory()->unverified()->create()))->toContain('<h1');
});

test('signed-in page titles read "Section · HOP" like the public pages', function () {
    $user = User::factory()->create();
    foreach (['/settings' => 'Settings', '/api-docs' => 'API', '/dashboard' => 'Launcher'] as $uri => $name) {
        expect(hubPage($this, $uri, $user))->toContain("<title>{$name} · HOP</title>");
    }
});

test('every page without the sidebar says in its title what it is', function () {
    $new = User::factory()->unverified()->create();
    $pages = ['/login' => 'Log in', '/register' => 'Create your HOP ID', '/forgot-password' => 'Reset your HOP ID password', '/reset-password/x' => 'Set a new password', '/suspended' => 'Account suspended'];
    foreach ($pages as $uri => $name) {
        expect(hubPage($this, $uri))->toContain("<title>{$name} · HOP</title>");
    }
    expect(hubPage($this, '/verify-email', $new))->toContain('<title>Verify your email address · HOP</title>')
        ->and(hubPage($this, '/confirm-password', $new))->toContain('<title>Confirm your password · HOP</title>');
    foreach (glob(resource_path('views/auth/*.blade.php')) as $file) {   // the others: two-factor, welcome, terms, undo
        expect(preg_match('/<x-guest-layout :title=|<x-slot:title>/', file_get_contents($file)))->toBe(1, basename($file));
    }
});

test('a long address wraps in the account cards of a phone and in the lists of an account', function () {
    $user = User::factory()->create(['email' => 'maria.magdalena.lindqvist@example-institution.test', 'username' => 'maria.magdalena.lindqvist']);
    $owner = User::factory()->owner()->create();
    preg_match('#<ul[^>]*data-accounts-cards>.*?</ul>#s', hubPage($this, '/admin/users', $owner), $cards);
    expect($cards[0])->toContain($user->email)->toContain('<li class="glass min-w-0 ')->not->toContain('truncate');
    expect(substr_count(hubPage($this, '/admin/users/'.$user->id, $owner), 'mt-2 text-sm [overflow-wrap:anywhere]'))->toBe(2);
});

test('menus of a page can be told apart by their name', function () {
    preg_match_all('#<nav\b[^>]*>#', hubPage($this, '/settings', User::factory()->create()), $m);
    $names = array_map(fn ($nav) => preg_match('/aria-label="([^"]+)"/', $nav, $n) ? $n[1] : 'none: '.$nav, $m[0]);
    expect(count($names))->toBeGreaterThan(2)->and(array_values(array_unique($names)))->toBe($names);
});

test('the auth pages and the 404 page have a main landmark', function () {
    foreach (['/login', '/register', '/forgot-password'] as $uri) {
        expect(hubPage($this, $uri))->toContain('<main');
    }
    expect($this->get('/no-such-page')->assertNotFound()->getContent())->toContain('<main');
});

test('the API page links only documentation that exists, at the real API address of each app', function () {
    config([
        'hop.apps.linkhop.url' => 'https://link.example.test',
        'hop.apps.biohop.url' => 'https://bio.example.test',
        'hop.apps.pixelhop.url' => 'https://pixel.example.test',
    ]);
    HopApp::create(['slug' => 'notehop', 'name' => 'NoteHop', 'url' => 'https://note.example.test',
        'callback_path' => '/auth/sso/callback', 'start_path' => '/auth/sso', 'status' => 'active',
        'secret' => 'local-test-notehop-secret-long-enough', 'capabilities' => ['events']]);

    $html = $this->withoutVite()->actingAs(User::factory()->create())->withSession(['2fa_verified' => true])
        ->get('/api-docs')->assertOk()->getContent();

    expect($html)->toContain('href="https://link.example.test/api-docs"')
        ->and($html)->toContain('>https://link.example.test/api</code>')
        ->and($html)->toContain('href="https://pixel.example.test/docs"')
        ->and($html)->toContain('href="https://pixel.example.test/settings#api"')
        ->and($html)->toContain('>https://pixel.example.test/api/v1</code>')
        ->and($html)->not->toContain('https://pixel.example.test/api-docs')
        ->and($html)->not->toContain('https://bio.example.test/api')
        ->and($html)->not->toContain('https://note.example.test/api');
});

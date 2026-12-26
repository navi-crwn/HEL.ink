<?php

use Illuminate\Support\Facades\Blade;

/** A self-hosted hub with LinkHop on its own address; the rest of config/hop.php keeps the shipped hel.ink defaults. */
if (! function_exists('selfHosted')) {
    function selfHosted(array $apps = []): void
    {
        config()->set('hop.current', 'hub');
        config()->set('hop.hub_url', 'https://id.example.test');
        config()->set('hop.apps', $apps + [
            'linkhop' => ['name' => 'LinkHop', 'url' => 'https://go.example.test'],
            'biohop' => ['name' => 'BioHop', 'url' => 'https://bio.hel.ink'],      // the shipped default: not installed here
            'pixelhop' => ['name' => 'PixelHop', 'url' => 'https://img.example.test', 'enabled' => false],
        ]);
    }
}

test('the sidebar foot folds the secondary links under More and ends with Part of HEL.ink', function () {
    selfHosted();
    $html = Blade::render('<x-hop::sidebar-more help-url="/help" terms-url="/terms" privacy-url="/privacy" changelog-url="/changelog" github-url="https://github.com/navi-crwn/HEL.ink" announcements-url="/announcements" />');

    expect($html)->toContain('<details class="hop-more-fold"')->toContain('>More<')
        ->toContain('href="/help"')->toContain('href="https://github.com/navi-crwn/HEL.ink" rel="noopener"')
        ->toContain('data-part-of')->toContain('>HEL.ink</a>')->not->toContain('Hop Easy Link')
        ->not->toContain('Colours');
});

test('the account menu can carry Admin, Help and the colour choice', function () {
    $user = (object) ['name' => 'Mira', 'email' => 'mira@example.test'];
    $plain = Blade::render('<x-hop::account-menu :user="$user" account-url="/settings" />', ['user' => $user]);
    expect($plain)->toContain('Your HOP ID')->not->toContain('data-palette-choice="')->not->toContain('Account (HOP ID)');

    $full = Blade::render('<x-hop::account-menu :user="$user" admin-url="/admin" help-url="/help" palettes />', ['user' => $user]);
    expect($full)->toContain('href="/admin"')->toContain('href="/help"')
        ->toContain('data-palette-choice="classic"')->toContain('data-palette-choice="mist"')->toContain('data-palette-choice="sand"');
});

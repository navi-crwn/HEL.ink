<?php

use Hop\Ui\Apps;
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

test('a self-hosted install lists only its installed apps, at its own addresses, never production hel.ink', function () {
    selfHosted();

    expect(Apps::isProduction())->toBeFalse()
        ->and(Apps::installed('linkhop'))->toBeTrue()
        ->and(Apps::installed('biohop'))->toBeFalse()   // production default address
        ->and(Apps::installed('pixelhop'))->toBeFalse() // switched off
        ->and(Apps::installed('notehop'))->toBeFalse(); // not in config at all
    expect(array_column(Apps::family(), 'slug'))->toBe(['hub', 'linkhop']);

    $nav = Blade::render('<x-hop::family-nav app="hub" />');
    expect($nav)->toContain('href="https://id.example.test/apps/linkhop"')->toContain('LinkHop')
        ->not->toContain('BioHop')->not->toContain('NoteHop')->not->toMatch('#href="https://[a-z.]*hel\.ink#');
});

test('with nothing installed the HOP family block is not drawn at all', function () {
    selfHosted(['linkhop' => ['url' => 'https://link.hel.ink']]);

    expect(trim(Blade::render('<x-hop::family-nav app="hub" />')))->toBe('');
});

test('the host can hand over its own list of installed apps (the hub registry)', function () {
    selfHosted();
    config()->set('hop-ui.installed', ['notehop']);

    expect(array_column(Apps::family(), 'slug'))->toBe(['hub', 'notehop']);
    expect(Blade::render('<x-hop::family-nav app="hub" />'))->toContain('href="https://id.example.test/apps/notehop"');
});

test('on the public hel.ink family every manifest app stays, as before', function () {
    config()->set('hop.current', 'biohop');
    config()->set('hop.hub_url', 'https://hub.hel.ink');
    config()->set('hop.apps', ['linkhop' => ['url' => 'https://link.hel.ink']]);

    expect(Apps::isProduction())->toBeTrue();
    $slugs = array_column(Apps::family(), 'slug');
    expect($slugs)->toContain('linkhop')->toContain('notehop')->toContain('payhop');
});

test('the footer says Part of HEL.ink, lists installed apps only and drops the abuse link without LinkHop', function () {
    selfHosted(['linkhop' => ['url' => 'https://link.hel.ink']]);
    $html = Blade::render('<x-hop::footer app="hub" />');

    expect($html)->not->toContain('Hop Easy Link')->toContain('HEL.ink')
        ->not->toContain('report-abuse')->not->toMatch('#href="https://[a-z.]*hel\.ink#')
        ->toContain('href="https://id.example.test"');

    selfHosted();
    expect(Blade::render('<x-hop::footer app="hub" />'))->toContain('href="https://go.example.test/report-abuse"');
});

test('the app switcher follows the same list', function () {
    selfHosted();
    $html = Blade::render('<x-hop::app-switcher app="hub" />');

    expect($html)->toContain('LinkHop')->not->toContain('BioHop')->not->toContain('PixelHop');
});

test('the hub entry is called HOP ID, not HOP', function () {
    selfHosted();

    expect(Apps::all()[0]['name'])->toBe('HOP ID');
});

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

test('the error page has the app name, a menu, Back and Home, and the app chooses the words', function () {
    selfHosted();
    config()->set('hop.current', 'linkhop');
    config()->set('app.name', 'LinkHop');

    $html = view('hop::errors.404')->render();
    expect($html)->toContain('<title>Page not found · LinkHop</title>')->toContain('data-hop-back')->toContain('>Home</a>')
        ->toContain('HOP ID')->not->toContain('Hop Easy Link');

    $link = Blade::render('<x-hop::error-page code="404" title="Link not found" :menu="[\'Help\' => \'/help\']" />');
    expect($link)->toContain('<h1>Link not found</h1>')->toContain('href="/help"');

    expect(view('hop::errors.403')->render())->toContain('You can’t open this page');
    expect(view('hop::errors.500')->render())->toContain('Something went wrong');
});

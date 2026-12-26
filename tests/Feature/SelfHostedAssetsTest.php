<?php

/** A hub that is not hel.ink serves the family fonts, tiles and app marks from its own /hop-assets/. */
test('a self-hosted hub loads no family asset from hel.ink', function () {
    config(['hop-ui.assets.local_base' => '/hop-assets/']);
    foreach (['/', '/about', '/login'] as $path) {
        $html = $this->withoutVite()->get($path)->assertOk()->getContent();
        expect($html)->toContain('href="/hop-assets/v9/fonts-amnesia.css"')
            ->not->toContain('https://hel.ink/hop-assets/')
            ->not->toContain('rel="preconnect" href="https://hel.ink"');
    }
    expect(file_exists(public_path('hop-assets/v9/fonts-amnesia.css')))->toBeTrue();
});

test('the hub picks its own /hop-assets/ unless it runs on hel.ink', function (string $url, ?string $base) {
    putenv('HUB_PUBLIC_URL='.$url);
    putenv('HOP_ASSETS_BASE');
    unset($_ENV['HOP_ASSETS_BASE'], $_SERVER['HOP_ASSETS_BASE']);
    $_ENV['HUB_PUBLIC_URL'] = $_SERVER['HUB_PUBLIC_URL'] = $url;
    try {
        expect((require config_path('hop-ui.php'))['assets']['local_base'])->toBe($base);
    } finally {
        putenv('HUB_PUBLIC_URL');
        unset($_ENV['HUB_PUBLIC_URL'], $_SERVER['HUB_PUBLIC_URL']);
        $_ENV['HOP_ASSETS_BASE'] = $_SERVER['HOP_ASSETS_BASE'] = '';
        putenv('HOP_ASSETS_BASE=');
    }
})->with([
    ['https://hel.ink', null],
    ['https://id.example.org', '/hop-assets/'],
    ['http://localhost:8000', '/hop-assets/'],
]);

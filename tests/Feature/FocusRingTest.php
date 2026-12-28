<?php

/*
| Whoever works with the keyboard has to see where they are: a solid line of 2 px that stands out at 3:1 or more from the
| backgrounds of its theme (it was a soft shadow of 1.6 to 2.3:1).
*/

function ringLuminance(string $hex): float
{
    $c = array_map(fn ($v) => ($v = hexdec($v) / 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, str_split(ltrim($hex, '#'), 2));

    return 0.2126 * $c[0] + 0.7152 * $c[1] + 0.0722 * $c[2];
}

test('the keyboard ring is solid and strong enough in every theme and colour set', function () {
    $css = file_get_contents(resource_path('css/focus.css'));
    expect($css)->toContain(':focus-visible { outline: 2px solid var(--hop-focus); outline-offset: 2px; }');
    // the lightest and the darkest place of each theme (page, card, tinted card)
    $grounds = [':root' => ['#ffffff', '#dee2f0'], '.dark' => ['#080b18', '#242b45'], 'mist' => ['#ffffff', '#dde2f1'], 'sand' => ['#ffffff', '#ece2d6'], 'dark mist' => ['#0d1120', '#262e4a'], 'dark sand' => ['#17110d', '#3a2e25']];
    $rules = [':root' => '/^:root \{ --hop-focus: (#\w{6}); \}/m', '.dark' => '/^:root\.dark \{ --hop-focus: (#\w{6}); \}/m', 'mist' => '/^:root\[data-palette="mist"\] \{ --hop-focus: (#\w{6}); \}/m', 'sand' => '/^:root\[data-palette="sand"\] \{ --hop-focus: (#\w{6}); \}/m',
        'dark mist' => '/^:root\.dark\[data-palette="mist"\] \{ --hop-focus: (#\w{6}); \}/m', 'dark sand' => '/^:root\.dark\[data-palette="sand"\] \{ --hop-focus: (#\w{6}); \}/m'];
    foreach ($grounds as $theme => $colours) {
        expect(preg_match($rules[$theme], $css, $m))->toBe(1);
        foreach ($colours as $ground) {
            [$a, $b] = [ringLuminance($m[1]) + 0.05, ringLuminance($ground) + 0.05];
            expect(max($a, $b) / min($a, $b))->toBeGreaterThan(3.0, "{$theme} on {$ground}");
        }
    }
});

test('the colour of the ring belongs to the page, not to an element that is called "dark"', function () {
    // The filled buttons of the home page are "h-pill dark", also on the light page: there the ring for the dark theme is too pale.
    expect($this->withoutVite()->get('/')->assertOk()->getContent())->toContain('class="h-pill dark"');
    preg_match_all('/^([^{}\/|*]+)\{[^}]*--hop-focus:/m', file_get_contents(resource_path('css/focus.css')), $m);
    expect($m[1])->toHaveCount(6);
    foreach ($m[1] as $selectors) {
        foreach (explode(',', $selectors) as $selector) {
            expect(trim($selector))->toStartWith(':root');
        }
    }
});

test('the shared dialogs and reminder cards show the ring too, and the sidebar does not cut it off', function () {
    preg_match_all('/^(\.[\w-]+):focus-visible \{ outline: none/m', file_get_contents(public_path('hop-assets/v9/hop-ui.css')), $m);
    preg_match('/^:root :is\(([^)]+)\):focus-visible \{ outline: 2px solid var\(--hop-focus\);/m', file_get_contents(resource_path('css/focus.css')), $rule);
    expect($m[1])->toBe(['.hop-btn', '.hop-remind__hide'])->and(array_map('trim', explode(',', $rule[1] ?? '')))->toBe($m[1]);
    expect(file_get_contents(resource_path('views/layouts/app.blade.php')))->toMatch('/class="focus-inside [^"]*overflow-y-auto[^"]*" data-side-scroll/');
});

test('the words of the Hide button never lie over the title of a narrow reminder card', function () {
    // hop-ui.css shows them on :hover and :focus-visible with (0,3,0); the hub's rules have to be at least as strong.
    expect(file_get_contents(resource_path('css/app.css')))
        ->toContain('.remind-compact .hop-remind__hide .hop-remind__txt { display: none; }')
        ->toContain('@media (max-width: 639.98px) { .hop-remind .hop-remind__hide .hop-remind__txt { display: none; } }');
});

test('no stylesheet of the hub takes the ring away', function () {
    foreach (glob(resource_path('css/*.css')) as $file) {
        foreach (file($file) as $i => $line) {
            // `outline: none` is only for the base style of a field (focus.css draws its frame) and the transparent 3D picture (its figure gets the frame).
            if (preg_match('/focus[^{]*\{[^}]*outline:\s*none/', $line) && ! str_contains($line, '.h-art canvas:focus-visible')) {
                $this->fail(basename($file).':'.($i + 1).' '.trim($line));
            }
        }
    }
    expect(file_get_contents(resource_path('css/app.css')))->toContain("@import './focus.css'")
        ->and(file_get_contents(resource_path('css/home.css')))->toContain("@import './focus.css'");
});

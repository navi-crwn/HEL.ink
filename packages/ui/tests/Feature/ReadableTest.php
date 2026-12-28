<?php

use Illuminate\Support\Facades\Blade;

function hopContrast(string $a, string $b): float
{
    $light = function (string $hex): float {
        $parts = array_map(fn ($part) => hexdec($part) / 255, str_split(ltrim($hex, '#'), 2));
        $parts = array_map(fn ($v) => $v <= 0.03928 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4, $parts);

        return 0.2126 * $parts[0] + 0.7152 * $parts[1] + 0.0722 * $parts[2];
    };
    $pair = [$light($a), $light($b)];

    return (max($pair) + 0.05) / (min($pair) + 0.05);
}

test('every component draws keyboard focus in the colour of the app, with one that can be seen when the app sets none', function () {
    $files = glob(__DIR__.'/../../resources/views/components/*.blade.php');
    $found = 0;
    foreach ($files as $file) {
        preg_match_all('/([^{}]*):focus-visible\{outline(?:-color)?:([^;}]+)/', file_get_contents($file), $rules, PREG_SET_ORDER);
        foreach ($rules as [, $selector, $outline]) {
            $found++;
            expect($outline)->toMatch('/var\(--hop-focus,#[0-9a-f]{6}\)/', basename($file));
            preg_match('/#[0-9a-f]{6}/', $outline, $colour);
            foreach (str_contains($selector, '.dark') ? ['#0b1020', '#151b2b'] : ['#ffffff', '#eef0fd'] as $behind) {
                expect(hopContrast($colour[0], $behind))->toBeGreaterThan(3.0);
            }
        }
    }
    expect($found)->toBe(8); // four components, light and dark
});

test('the language button is called by the letters it shows', function () {
    app()->setLocale('de');
    $html = Blade::render('<x-hop::language-switcher />');

    expect($html)->toMatch('/<summary aria-label="[^"]+: DE" title="[^"]+"><span[^>]*>DE<\/span>/');
});

test('the footer has no heading that skips a level and no pale grey text', function () {
    $footer = file_get_contents(__DIR__.'/../../resources/views/components/footer.blade.php');

    expect($footer)->not->toContain('<h3')->not->toContain('text-slate-500')->toContain('<h2');
    expect(hopContrast('#475569', '#f1f5f9'))->toBeGreaterThan(4.5);
});

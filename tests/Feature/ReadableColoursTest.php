<?php

use App\Support\FamilyStory;

/*
| Small text needs 4.5:1. The pages were measured in a browser; these are the colours that were too faint there, on the
| light background, so they do not come back by copy and paste.
*/

test('no view writes text in a colour that is too faint on the light pages', function () {
    $faint = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'))) as $file) {
        if (! str_ends_with((string) $file, '.blade.php') || str_contains((string) $file, '/emails/') || str_contains((string) $file, '/vendor/')) {
            continue;
        }
        foreach (file((string) $file) as $i => $line) {
            if (preg_match('/(?<![:\w-])text-((slate|gray)-(400|500)|(amber|cyan|emerald|rose|green)-(500|600)|indigo-500(?![^"]*stroke))(?![\w-])/', $line, $m) && ! str_contains($line, 'stroke="currentColor"')) {
                $faint[] = basename((string) $file).':'.($i + 1).' '.$m[0];
            }
            if (preg_match('/style="color: \{\{ \$app\[/', $line)) {
                $faint[] = basename((string) $file).':'.($i + 1).' the bare colour of an app';
            }
        }
    }
    expect($faint)->toBe([]);
});

test('the grey of secondary text reads on white and on a tinted card', function () {
    $light = fn (int $v) => ($v /= 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    $luminance = fn (array $c) => 0.2126 * $light((int) $c[0]) + 0.7152 * $light((int) $c[1]) + 0.0722 * $light((int) $c[2]);
    preg_match('/--muted: (\d+) (\d+) (\d+);/', file_get_contents(resource_path('css/app.css')), $m);
    $tint = [222, 226, 240]; // the darkest place a card had behind such text
    expect(($luminance($tint) + 0.05) / ($luminance(array_slice($m, 1)) + 0.05))->toBeGreaterThan(4.5);
});

test('the mist and sand sets keep labels readable on the accent, light and dark', function () {
    $css = file_get_contents(resource_path('css/palette.css'));
    foreach (['mist', 'sand'] as $set) {
        expect($css)->toContain(':root.dark[data-palette="'.$set.'"] .bg-indigo-600.text-white');
    }
    expect($css)->toContain(':root:not(.dark)[data-palette="sand"] { --color-indigo-600:');
});

test('white text on the colour of an app reads: the button and the numbers of its page', function () {
    $light = fn (string $c) => ($v = hexdec($c) / 255) <= 0.04045 ? $v / 12.92 : (($v + 0.055) / 1.055) ** 2.4;
    $contrast = fn (string $hex) => 1.05 / (0.2126 * $light(substr($hex, 1, 2)) + 0.7152 * $light(substr($hex, 3, 2)) + 0.0722 * $light(substr($hex, 5, 2)) + 0.05);
    twoHosts();
    $stories = FamilyStory::all();
    expect($stories)->toHaveCount(6);
    foreach ($stories as $slug => $app) {
        expect($contrast($app['ground']))->toBeGreaterThan(4.5, $slug);
        $html = $this->withoutVite()->get('https://hel.test/apps/'.$slug)->assertOk()->getContent();
        preg_match_all('/text-white[^>]*style="background[^#]*(#\w{6})/', $html, $m);
        expect(count($m[1]))->toBeGreaterThan(4)->and(array_unique($m[1]))->toBe([$app['ground']]);
    }
    expect(FamilyStory::underWhite('#0f172a'))->toBe('#0f172a')->and(FamilyStory::underWhite('#000000'))->toBe('#000000');
});

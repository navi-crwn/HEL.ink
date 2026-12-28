<?php

use Illuminate\Support\Facades\File;

/*
 * A sentence no page uses any more still has to be translated nine times and hides what the site really says.
 */
test('every sentence in the website catalog is used somewhere', function () {
    $code = '';
    foreach (['app', 'bootstrap', 'config', 'database', 'packages', 'resources', 'routes', 'vendor/laravel/framework/src'] as $folder) {
        foreach (File::allFiles(base_path($folder)) as $file) {
            if (in_array($file->getExtension(), ['php', 'js', 'json'], true) && ! preg_match('~/lang/|/cache/|changelog\.json$~', $file->getPathname())) {
                $code .= $file->getContents()."\n";
            }
        }
    }

    // Built from a value: the level of an announcement and the kind of change in the changelog, both through ucfirst(), and
    // the end of the framework's message for more than one mistake.
    $built = ['Info', 'Warning', 'Critical', 'Added', 'Changed', 'Fixed', 'Removed', 'Deprecated', 'Security', '(and :count more error)', '(and :count more errors)'];
    $unused = array_values(array_filter(
        array_diff(array_keys(json_decode(file_get_contents(base_path('lang/en.json')), true)), $built),
        fn (string $key) => ! str_contains($code, "'".str_replace(['\\', "'"], ['\\\\', "\\'"], $key)."'") && ! str_contains($code, '"'.str_replace('"', '\\"', $key).'"'),
    ));

    expect($unused)->toBe([]);
});

<?php

use App\Support\Avatar;
use App\Support\FeedbackImage;

/* PHP refuses a bigger file before the hub's own check can run, so its limits have to agree with what the forms promise. */

test('PHP and nginx take every picture the forms allow', function () {
    $ini = parse_ini_file(public_path('.user.ini'));
    $file = ini_parse_quantity($ini['upload_max_filesize']);
    $post = ini_parse_quantity($ini['post_max_size']);
    preg_match_all('/client_max_body_size (\d+)m;/', (string) file_get_contents(base_path('deploy/nginx/hel.ink.conf')), $nginx);

    expect($file)->toBeGreaterThanOrEqual(max(FeedbackImage::MAX_KB, Avatar::MAX_KB) * 1024)
        ->and($post)->toBeGreaterThan($file)
        ->and($nginx[1])->not->toBeEmpty()
        ->and(min(array_map('intval', $nginx[1])) * 1048576)->toBeGreaterThanOrEqual($post);
});

test('the feedback form promises the size the server checks, in every language', function () {
    $mb = FeedbackImage::MAX_KB / 1024;
    $form = (string) file_get_contents(resource_path('views/feedback/create.blade.php'));
    preg_match_all("/__\\('([^']*\\d+ MB[^']*)'/", $form, $promises);

    expect($form)->toContain('FeedbackImage::MAX_KB')->and($promises[1])->not->toBeEmpty();
    foreach ($promises[1] as $key) {
        expect($key)->toContain("{$mb} MB");
        foreach (glob(lang_path('*.json')) as $file) {
            expect(json_decode((string) file_get_contents($file), true)[$key] ?? '')->toMatch("/\\b{$mb}\\D{0,3}(MB|Mo|МБ)/u");
        }
    }
});

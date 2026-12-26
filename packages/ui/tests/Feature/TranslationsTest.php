<?php

use Hop\Ui\Locales;

test('the package texts are translated in all nine languages', function () {
    $en = json_decode(file_get_contents(__DIR__.'/../../lang/en.json'), true);
    foreach (Locales::codes() as $code) {
        $map = json_decode(file_get_contents(__DIR__.'/../../lang/'.$code.'.json'), true);
        expect(array_keys($map))->toEqualCanonicalizing(array_keys($en), $code);
        foreach ($map as $key => $value) {
            expect($value)->not->toBe('', "{$code}: {$key}");
        }
    }
    expect(__('More', [], 'id'))->toBe('Lainnya');
});

test('the error page speaks the reader language', function () {
    app()->setLocale('id');
    $html = view('hop::errors.404')->render();
    app()->setLocale('en');

    expect($html)->toContain('Halaman tidak ditemukan')->toContain('Kembali')->toContain('Beranda');
});

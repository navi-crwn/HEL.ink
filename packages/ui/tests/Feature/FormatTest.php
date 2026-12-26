<?php

use Hop\Ui\Format;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Blade;

test('numbers and money follow the reader language', function () {
    $plain = fn (string $s) => str_replace(["\u{00A0}", "\u{202F}"], ' ', $s);

    expect(Format::number(1532, 0, 'en'))->toBe('1,532')
        ->and(Format::number(1532, 0, 'id'))->toBe('1.532')
        ->and(Format::number(1532.5, 1, 'de'))->toBe('1.532,5')
        ->and($plain(Format::money(65000, 'IDR', 'id')))->toBe('Rp 65.000')
        ->and($plain(Format::money(65000, 'IDR', 'en')))->toContain('65,000')->not->toContain('.00')
        ->and(Format::bytes(1536, 'id'))->toBe('1,5 KB');

    app()->setLocale('id');
    expect(Blade::render('<x-hop::number :value="1532" />'))->toContain('>1.532<')
        ->and($plain(Blade::render('@hopMoney(65000, \'IDR\')')))->toBe('Rp 65.000');
    app()->setLocale('en');
});

test('relative dates are in the reader language with the full date on hover', function () {
    Carbon::setTestNow('2026-12-27 12:00:00');
    $at = Carbon::parse('2026-12-24 12:00:00');

    expect(Format::ago($at, 'en'))->toBe('3 days ago')
        ->and(Format::ago($at, 'id'))->toBe('3 hari yang lalu');

    app()->setLocale('id');
    $html = Blade::render('<x-hop::time :at="$at" />', ['at' => $at]);
    app()->setLocale('en');
    expect($html)->toContain('datetime="2026-12-24T12:00:00')->toContain('>3 hari yang lalu</time>')->toContain('Des 2026');
    Carbon::setTestNow();
});

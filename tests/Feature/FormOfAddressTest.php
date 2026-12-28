<?php

use Illuminate\Support\Arr;

/*
 * One form of address per language: Indonesian says "kamu", German "du" and Chinese "你" on every page, mail and
 * message. Only the privacy policy and the terms use the formal Indonesian "Anda", and then from start to end.
 */

/** Every sentence of one language: the website catalog and the PHP files next to it, keyed by where it is. */
function addressTexts(string $lang): array
{
    $texts = json_decode(file_get_contents(base_path("lang/{$lang}.json")), true);
    foreach (glob(base_path("lang/{$lang}/*.php")) as $file) {
        foreach (Arr::dot(require $file) as $key => $text) {
            $texts[basename($file).': '.$key] = $text;
        }
    }

    return array_filter($texts, 'is_string');
}

function addressIsLegal(string $key): bool
{
    static $views;
    $views ??= file_get_contents(resource_path('views/marketing/privacy.blade.php')).file_get_contents(resource_path('views/marketing/terms.blade.php'));

    return str_contains($views, "'".str_replace("'", "\\'", $key)."'");
}

test('Indonesian says kamu everywhere, and Anda only in the privacy policy and the terms', function () {
    $legal = 0;
    foreach (addressTexts('id') as $key => $text) {
        if (addressIsLegal($key)) {
            $legal++;
            expect(preg_match('/\bkamu\b|\b(?!bertemu\b|tamu\b|ilmu\b)\w{3,}mu\b/iu', $text))->toBe(0, "Legal text with kamu: {$text}");
        } else {
            expect(preg_match('/\banda\b/iu', $text))->toBe(0, "Says Anda: {$text}");
        }
    }
    expect($legal)->toBeGreaterThan(50);
});

test('German says du and Chinese says 你', function () {
    foreach (addressTexts('de') as $text) {
        // "Sie" may still start a sentence, where it means "they"; inside a sentence it is the formal address.
        expect(preg_match('/\bIhnen\b|\bIhr(e|en|em|er|es)?\b|(?<![.!?:“] )(?<!^)\bSie\b/u', $text))->toBe(0, "Says Sie: {$text}");
    }
    foreach (addressTexts('zh-CN') as $text) {
        expect(str_contains($text, '您'))->toBeFalse("Says 您: {$text}");
    }
});

test('the docs page and the README keep the same form of address', function () {
    $docs = parse_ini_file(base_path('docs/locales.ini'), true, INI_SCANNER_RAW);
    expect($docs)->toHaveKeys(['id', 'de', 'zh-CN'])
        ->and(implode("\n", $docs['id']))->not->toMatch('/\bAnda\b/i')
        ->and(implode("\n", $docs['zh-CN']))->not->toContain('您');
    // The table of the family is written for all repositories in one place, so it is left out here.
    $readme = explode('## Keluarga HOP', file_get_contents(base_path('README.id.md')))[0];
    expect($readme)->toContain('kamu')->not->toMatch('/\bAnda\b/i');
    expect(file_get_contents(base_path('README.zh-CN.md')))->not->toContain('您');
});

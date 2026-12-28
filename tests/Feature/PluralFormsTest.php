<?php

use Illuminate\Support\Facades\File;

/** @return list<string> the sentences of every trans_choice() in the hub and its packages */
function pluralSentences(): array
{
    $found = [];
    foreach (File::allFiles([resource_path('views'), app_path(), ...glob(base_path('packages/*/src')), ...glob(base_path('packages/*/resources/views'))]) as $file) {
        preg_match_all("/trans_choice\(\s*'((?:[^'\\\\]|\\\\.)*)'/", $file->getContents(), $m);
        array_push($found, ...array_map(stripslashes(...), $m[1]));
        // Any other way of writing it would slip past this test.
        expect(substr_count($file->getContents(), 'trans_choice('))->toBe(count($m[1]), $file->getPathname());
    }

    return array_values(array_unique($found));
}

// Laravel has no plural rule for "pt-BR" and "zh-CN" and takes the first form for a number that no {n} or [n,m] names: "0 app".
test('0, 1 and 2 each get their own form, in every language', function (string $lang) {
    $sentences = pluralSentences();
    expect(count($sentences))->toBeGreaterThanOrEqual(3);
    foreach ($sentences as $sentence) {
        expect(trans()->hasForLocale($sentence, $lang))->toBeTrue($sentence);
        $say = fn (int $n) => trim(trans_choice($sentence, $n, ['count' => '#'], $lang));
        foreach ([0, 1, 2, 5] as $n) {
            expect($say($n))->not->toBe('')->not->toMatch('/[|{}\[\]]/');
        }
        if ($say(2) !== $say(1)) {
            expect($say(0))->not->toBe($say(1), "{$lang}: {$sentence}");
        }
    }
})->with(['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);

test('the line about running apps, with 0, 1 and 2', function () {
    $say = fn (int $n, string $lang) => trans_choice('{1} :count app running, all normal|[0,*] :count apps running, all normal', $n, [], $lang);
    expect($say(0, 'pt-BR'))->toBe('0 apps em execução, tudo normal')
        ->and($say(1, 'pt-BR'))->toBe('1 app em execução, tudo normal')
        ->and($say(2, 'pt-BR'))->toBe('2 apps em execução, tudo normal')
        ->and($say(0, 'ru'))->toBe('0 приложений работают, всё в норме')
        ->and($say(2, 'ru'))->toBe('2 приложения работают, всё в норме')
        ->and($say(0, 'en'))->toBe('0 apps running, all normal');
});

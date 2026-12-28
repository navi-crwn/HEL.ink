<?php

use App\Models\User;

/** Heading levels of a page, in order. @return list<int> */
function headingLevels(string $html): array
{
    preg_match_all('#<h([1-6])[\s>]#', $html, $m);

    return array_map('intval', $m[1]);
}

test('the account pages have one h1, no skipped heading level and everything in a landmark', function (string $page, string $who) {
    $user = match ($who) {
        'guest' => null,
        'owner' => User::factory()->owner()->create(),
        default => User::factory()->create(),
    };
    $request = $this->withoutVite();
    if ($user) {
        $request->actingAs($user)->withSession(['2fa_verified' => true]);
    }
    $html = $request->get(str_replace('{id}', (string) $user?->id, $page))->assertOk()->getContent();
    $levels = headingLevels($html);
    expect(array_count_values($levels)[1] ?? 0)->toBe(1)->and(substr_count($html, '<main'))->toBe(1);
    foreach ($levels as $i => $level) {
        expect($level)->toBeLessThanOrEqual(($i ? $levels[$i - 1] : 0) + 1, $page.': '.implode(' ', $levels));
    }
})->with([
    ['/login', 'guest'], ['/register', 'guest'], ['/forgot-password', 'guest'], ['/goodbye', 'guest'],
    ['/confirm-password', 'member'], ['/settings', 'member'], ['/dashboard', 'member'], ['/onboarding', 'member'], ['/api-docs', 'member'],
    ['/admin/users/{id}', 'owner'], ['/admin/users', 'owner'], ['/admin/apps', 'owner'], ['/admin/announcements', 'owner'],
]);

test('no page has an English label that is not translated', function () {
    $found = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(resource_path('views'), FilesystemIterator::SKIP_DOTS)) as $file) {
        if (preg_match('#/(vendor|emails)/#', $file->getPathname())) {
            continue;
        }
        preg_match_all('/\b(?:aria-label|title|placeholder|alt)="[A-Z][a-z]+[^"{}]*"/', file_get_contents($file->getPathname()), $m);
        foreach ($m[0] as $label) {
            $found[] = $file->getFilename().': '.$label;
        }
    }
    expect($found)->toBe([]);
});

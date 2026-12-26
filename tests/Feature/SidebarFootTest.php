<?php

use App\Models\HopApp;
use App\Models\User;

/** The foot of the hub sidebar (contract L-9, made lighter): the secondary links under one "More", then "Part of HEL.ink". */
function sidebarFoot(string $query = ''): string
{
    $html = test()->withoutVite()->actingAs(User::factory()->create())->get('/dashboard'.$query)->assertOk()->getContent();
    preg_match('#<div class="mt-auto pt-3" data-side-foot>(.*?)</aside>#s', $html, $m);

    return $m[1] ?? '';
}

/** The feature is on while an app that may read reports (Imperium, admin_client) is registered. */
function feedbackOn(): void
{
    HopApp::create(['slug' => 'imperium', 'name' => 'Imperium', 'url' => 'https://imperium.example.test', 'callback_path' => '/auth/sso/callback',
        'start_path' => '/login', 'status' => 'active', 'secret' => 'local-test-imperium-secret-long-enough', 'capabilities' => ['admin_client'], 'hidden' => true]);
}

test('the foot folds Help, Feedback, Terms, Privacy, Changelog, GitHub under More, then Part of HEL.ink', function () {
    feedbackOn();
    $foot = sidebarFoot();
    expect($foot)->toContain('<details class="hop-more-fold"')->toContain('>More<');
    preg_match_all('#<li><a href="([^"]+)"[^>]*>(.*?)</a></li>#', $foot, $m);
    expect($m[2])->toBe(['Help', 'Feedback', 'Terms', 'Privacy', 'Changelog', 'GitHub']);
    expect(html_entity_decode($m[1][1]))->toStartWith(hub_url('feedback').'?app=hub&from=dashboard');
    expect(array_values(array_diff_key($m[1], [1 => 1])))->toBe([route('help'), route('terms'), route('privacy'), route('changelog'), 'https://github.com/navi-crwn/HEL.ink']);
    expect(strpos($foot, 'data-part-of'))->toBeGreaterThan(strrpos($foot, '</details>'));
    expect($foot)->toContain('Part of')->toContain('HEL.ink')->not->toContain('Hop Easy Link');
});

test('the duplicate Announcement link and the colour picker are gone from the foot (HUB2-17)', function () {
    $foot = sidebarFoot();
    preg_match_all('#<li><a href="([^"]+)"[^>]*>(.*?)</a></li>#', $foot, $m);
    expect($m[2])->toBe(['Help', 'Terms', 'Privacy', 'Changelog', 'GitHub'])
        ->and($foot)->not->toContain('Announcement')->not->toContain('data-palette-choice');
});

test('the foot is in the one scroll area with the menu, not in a box of its own', function () {
    $html = test()->withoutVite()->actingAs(User::factory()->create())->get('/dashboard')->getContent();
    expect($html)->toMatch('#data-side-scroll>\s*<nav>.*?data-side-foot#s');
});

test('the foot labels follow the language in all nine languages', function () {
    feedbackOn();
    expect(sidebarFoot('?lang=id'))->toContain('Lainnya')->toContain('Bantuan')->toContain('Masukan')->toContain('Bagian dari')->toContain('HEL.ink');
    expect(sidebarFoot('?lang=de'))->toContain('Mehr')->toContain('Hilfe');
});

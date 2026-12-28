<?php

use App\Http\Middleware\SetLocale;
use App\Models\User;
use App\Support\FamilyStory;

function anotherHub(array $apps): void
{
    // the test suite lists every app as installed; here the settings decide, as on a real hub
    config(['hop-ui.installed' => null, 'hop.public_url' => 'https://example.test', 'hop.hub_url' => 'https://hub.example.test']);
    foreach (['linkhop', 'biohop', 'pixelhop', 'notehop', 'filehop', 'payhop'] as $slug) {
        config(['hop.apps.'.$slug.'.enabled' => isset($apps[$slug]), 'hop.apps.'.$slug.'.url' => $apps[$slug] ?? 'https://'.substr($slug, 0, -3).'.hel.ink']);
    }
}

test('the public pages of another hub name its own addresses and apps, in every language', function (string $page) {
    config(['mail.addresses.support' => 'help@example.test', 'mail.addresses.security' => 'safe@example.test', 'mail.addresses.feedback' => 'ideas@example.test']);
    anotherHub(['linkhop' => 'https://l.example.test', 'notehop' => 'https://notes.example.test']);
    foreach (['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $locale) {
        $html = $this->withoutVite()->withUnencryptedCookie(SetLocale::COOKIE, $locale)->get($page)->assertOk()->getContent();
        expect(preg_match('#(?:https://|\b)[a-z]+\.hel\.ink[^\s<"]*|hel\.ink/(?:l|b|status)[^\s<"]*|mailto:[a-z]+@hel\.ink#', $html, $found))->toBe(0, $locale.' '.$page.': '.($found[0] ?? ''));
        expect($html)->not->toContain('BioHop User Guide')->not->toContain('BioHop user guide');
    }
})->with(['/help', '/faq', '/contact', '/signup', '/how-it-works', '/', '/about', '/products']);

test('the stories of the apps name the addresses of this hub', function () {
    anotherHub(['linkhop' => 'https://l.example.test', 'biohop' => 'https://example.test/bio', 'pixelhop' => 'https://img.example.test', 'notehop' => 'https://notes.example.test']);
    foreach (['en', 'de', 'ja', 'zh-CN'] as $locale) {
        app()->setLocale($locale);
        $stories = FamilyStory::all();
        $text = json_encode($stories, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        expect(preg_match('#[a-z]+\.hel\.ink|hel\.ink/[lb]#', $text, $m))->toBe(0, $locale.': '.($m[0] ?? ''));
        expect($text)->toContain('l.example.test/l/')->toContain('example.test/bio/b/');
    }
    app()->setLocale('en');
    expect(array_column($stories, 'public_prefix'))->toBe(['https://l.example.test/l/', 'https://example.test/bio/b/', 'https://img.example.test/', 'https://notes.example.test/']);
});

test('the help page leads to the apps of this hub and leaves out the ones it does not have', function () {
    anotherHub(['linkhop' => 'https://l.example.test']);
    $html = $this->withoutVite()->get('/help')->assertOk()->getContent();
    expect($html)->toContain('href="https://l.example.test/help"')->toContain('l.example.test/l/{slug}')->toContain('LinkHop user guide')
        ->not->toContain('PayHop user guide')->not->toContain('pay.hel.ink');
});

test('hel.ink itself keeps its texts', function () {
    config(['hop.hub_url' => 'https://hub.hel.ink', 'hop-ui.hub_url' => 'https://hub.hel.ink']);
    expect(hop_own_hosts('note.hel.ink, n.hel.ink/{slug} and hel.ink/status'))->toBe('note.hel.ink, n.hel.ink/{slug} and hel.ink/status');
});

test('the page after sign-up names the address that sent the mail', function () {
    config(['mail.from.address' => 'post@example.test']);
    $this->withoutVite()->actingAs(User::factory()->unverified()->create())->get('/verify-email')->assertOk()
        ->assertSee('post@example.test')->assertDontSee('no-reply@hel.ink');
});

<?php

use App\Models\User;

test('a signed-in account is not told it was deleted', function () {
    $this->actingAs(User::factory()->create())->get('/goodbye')->assertRedirect(route('dashboard'));
});

test('a signed-out visitor still sees the goodbye page', function () {
    $this->get('/goodbye')->assertOk();
});

test('a signed-in account does not see the suspended page', function () {
    $this->actingAs(User::factory()->create())->get('/suspended')->assertRedirect();
});

test('the suspended page is translated and names this hub\'s support address', function (string $lang) {
    config(['mail.addresses.support' => 'help@id.example.org']);
    $html = $this->withoutVite()->get('/suspended?lang='.$lang)->assertOk()->getContent();

    expect($html)->toContain('<html lang="'.$lang.'"')
        ->toContain(e(__('Account suspended', [], $lang)))
        ->toContain('mailto:help@id.example.org')
        ->not->toContain('support@hel.ink');
    if ($lang !== 'en') {
        expect(__('Account suspended', [], $lang))->not->toBe('Account suspended');
        expect($html)->not->toContain('Why was my account suspended?');
    }
})->with(['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);

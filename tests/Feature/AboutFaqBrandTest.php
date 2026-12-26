<?php

/** The about and FAQ pages use one name: HOP ID for the account, HEL.ink for the site. */
test('about and FAQ no longer spell out "Hop Easy Link" in any language', function (string $lang) {
    foreach (['/about', '/faq'] as $path) {
        $html = $this->withoutVite()->get($path.'?lang='.$lang)->assertOk()->getContent();
        expect($html)->not->toContain('Hop Easy Link')->toContain('HOP ID');
    }
    expect($this->withoutVite()->get('/about?lang='.$lang)->getContent())->toContain('<strong>HEL.ink</strong>');
})->with(['en', 'id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN']);

test('about, FAQ and help name this hub, not hub.hel.ink, on a self-hosted hub', function () {
    config(['hop.hub_url' => 'https://id.example.org']);
    foreach (['/about', '/faq', '/help'] as $path) {
        expect($this->withoutVite()->get($path.'?lang=id')->assertOk()->getContent())
            ->toContain('id.example.org')->not->toContain('hub.hel.ink');
    }
});

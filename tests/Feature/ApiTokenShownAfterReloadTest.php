<?php

use App\Models\User;

/*
 * A Settings page that was open before the list updated itself creates a key with fetch() and reloads ten seconds
 * later to list it. The key is shown only once, so that reloaded page must still show it. The page of today says
 * `in_page`: it keeps the key on screen itself, and the next visit must not show it again.
 */
test('a key made from an older open Settings page is still shown after that page reloads', function () {
    $page = $this->withoutVite()->actingAs(User::factory()->create())->withSession(['2fa_verified' => true]);

    $token = $page->postJson('/api-tokens', ['name' => 'my script', 'scopes' => ['link:create']])->assertOk()->json('token');
    expect($token)->toStartWith('hlk_');

    $page->get('/settings')->assertOk()->assertSee($token);
    $page->get('/settings')->assertOk()->assertDontSee($token);
});

test('a key made from the current page is not shown again on the next visit', function () {
    $page = $this->withoutVite()->actingAs(User::factory()->create())->withSession(['2fa_verified' => true]);

    $token = $page->postJson('/api-tokens', ['name' => 'my script', 'scopes' => ['link:create'], 'in_page' => '1'])->assertOk()->json('token');
    $page->get('/settings')->assertOk()->assertDontSee($token)->assertSee('my script');
});

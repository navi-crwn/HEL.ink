<?php

use App\Models\User;

/*
 * Settings creates a token with fetch() and reloads the page a few seconds later to list it.
 * The token is shown only once, so the reloaded page must still show it.
 */
test('a token made from Settings is still shown after the page reloads', function () {
    $user = User::factory()->create();
    $page = $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true]);

    $token = $page->postJson('/api-tokens', ['name' => 'my script'])->assertOk()->json('token');
    expect($token)->toStartWith('hlk_');

    $page->get('/settings')->assertOk()->assertSee($token);
    // Only once: the next visit no longer has it.
    $page->get('/settings')->assertOk()->assertDontSee($token);
});

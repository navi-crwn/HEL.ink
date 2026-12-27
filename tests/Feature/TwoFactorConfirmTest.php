<?php

use App\Models\User;

/*
 * The code box of the two-factor setup can still be open in another tab after the setup was cancelled
 * or finished. Sending a code from there must explain what happened, not fail with a server error.
 */
test('a code sent after the setup was cancelled asks to start again', function () {
    $user = User::factory()->create(['two_factor_secret' => null, 'two_factor_confirmed_at' => null]);

    $this->actingAs($user)->withSession(['2fa_verified' => true])
        ->from('/settings')
        ->post('/settings/2fa/confirm', ['code' => '123456'])
        ->assertRedirect('/settings')
        ->assertSessionHasErrors('code')
        ->assertSessionHas('active_tab', '2fa');

    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
});

test('a code sent after the setup was finished leaves two-factor as it is', function () {
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_confirmed_at' => now()->subDay(),
    ]);
    $confirmed = $user->two_factor_confirmed_at->toDateTimeString();

    $this->actingAs($user)->withSession(['2fa_verified' => true])
        ->from('/settings')
        ->post('/settings/2fa/confirm', ['code' => '123456'])
        ->assertRedirect('/settings')
        ->assertSessionHasErrors('code');

    expect($user->fresh()->two_factor_confirmed_at->toDateTimeString())->toBe($confirmed);
});

test('a wrong code at sign-in is explained in the reader language', function () {
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['AAAAAAAAAA'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $id = json_decode(file_get_contents(lang_path('id.json')), true)['That code did not work. Check the time on your phone and enter the newest code.'];

    $this->actingAs($user)->from('/two-factor-challenge')
        ->post('/two-factor-challenge?lang=id', ['code' => '000000'])
        ->assertRedirect('/two-factor-challenge')
        ->assertSessionHasErrors(['code' => $id]);
});

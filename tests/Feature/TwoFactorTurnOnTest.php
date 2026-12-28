<?php

use App\Models\User;
use PragmaRX\Google2FA\Google2FA;

/*
 * Turning two-factor on, and what happens to a page that asks for a code when the account has none (any more).
 */
const TF_SECRET = 'JBSWY3DPEHPK3PXP';

function tfUser(bool $on): User
{
    return User::factory()->create([
        'two_factor_secret' => encrypt(TF_SECRET),
        'two_factor_recovery_codes' => encrypt(json_encode(['ABCDEF1234', 'BBBBBBBBBB'])),
        'two_factor_confirmed_at' => $on ? now() : null,
    ]);
}

test('a session without the two-factor mark sees the confirmation and the recovery codes right after turning it on', function () {
    // As after a sign-up or a sign-in with Google: nobody asked this session for a code yet.
    $user = tfUser(false);
    $this->withoutVite()->actingAs($user)->from('/settings')
        ->post('/settings/2fa/confirm', ['code' => (new Google2FA)->getCurrentOtp(TF_SECRET)])
        ->assertRedirect('/settings')->assertSessionHasNoErrors();

    $this->get('/settings')->assertOk()->assertSee('Two-factor is on')->assertSee('ABCDEF1234')->assertSee('BBBBBBBBBB');
    expect($user->fresh()->hasTwoFactor())->toBeTrue();
});

test('the code to turn it on may have a space, as the authenticator shows it', function () {
    $user = tfUser(false);
    $code = (new Google2FA)->getCurrentOtp(TF_SECRET);
    $this->withoutVite()->actingAs($user)->from('/settings')->post('/settings/2fa/confirm', ['code' => substr($code, 0, 3).' '.substr($code, 3)])->assertSessionHasNoErrors();
    expect($user->fresh()->hasTwoFactor())->toBeTrue();
    $this->actingAs($other = tfUser(false))->post('/settings/2fa/confirm', ['code' => ['x']])->assertSessionHasErrors('code');

    // The browser must let it through as well.
    preg_match('/<input[^>]*name="code"[^>]*>/', $this->actingAs($other)->get('/settings')->assertOk()->getContent(), $field);
    expect($field[0])->not->toContain('maxlength')->not->toContain('pattern');
});

test('a wrong code gives no mark', function () {
    $this->actingAs(tfUser(false))->from('/settings')->post('/settings/2fa/confirm', ['code' => '000000'])
        ->assertSessionHasErrors('code')->assertSessionMissing('2fa_verified');
});

test('the code page sends an account without two-factor on instead of failing', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->withSession(['url.intended' => url('/settings')])
        ->post('/two-factor-challenge', ['code' => '123456'])->assertRedirect('/settings')->assertSessionHasNoErrors();
    $this->actingAs($user)->get('/two-factor-challenge')->assertRedirect();
});

test('a code with spaces and a recovery code in small letters are accepted', function () {
    $user = tfUser(true);
    $code = (new Google2FA)->getCurrentOtp(TF_SECRET);
    $this->actingAs($user)->post('/two-factor-challenge', ['code' => substr($code, 0, 3).' '.substr($code, 3).' '])
        ->assertSessionHasNoErrors()->assertSessionHas('2fa_verified', true);
    $this->flushSession();
    $this->actingAs($user->fresh())->post('/two-factor-challenge', ['code' => 'abcdef 1234'])
        ->assertSessionHasNoErrors()->assertSessionHas('2fa_verified', true);
    expect($user->fresh()->recoveryCodes())->toBe(['BBBBBBBBBB']);
});

test('the code field does not force a number pad: recovery codes have letters', function () {
    $html = $this->withoutVite()->actingAs(tfUser(true))->get('/two-factor-challenge')->assertOk()->getContent();
    preg_match('/<input[^>]*name="code"[^>]*>/', $html, $field);
    expect($field[0])->not->toContain('inputmode')->toContain('autocomplete="one-time-code"');
});

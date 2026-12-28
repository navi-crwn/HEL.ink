<?php

use App\Jobs\SendHopEvent;
use App\Models\ApiToken;
use App\Models\HopApp;
use App\Models\User;
use App\Rules\AccountPassword;
use App\Services\Suspension;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use PragmaRX\Google2FA\Google2FA;

/*
 * One count of wrong passwords for every form that asks for it; API keys that end with a new password; and sign-in that
 * tells only the owner that an account is suspended.
 */

const PK_PASSWORD = 'right-password-1';

function pkUser(array $with = []): User
{
    return User::factory()->create($with + ['password' => Hash::make(PK_PASSWORD)]);
}

function pkAs(User $user)
{
    return test()->actingAs($user->fresh())->withSession(['2fa_verified' => true]);
}

/** Every form that asks for the password of the signed-in account: [method, path, field, extra, error bag]. */
function pkForms(): array
{
    return [
        'confirm password' => ['post', '/confirm-password', 'password', [], 'default'],
        'change password' => ['put', '/password', 'current_password', ['password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1'], 'updatePassword'],
        'change email' => ['patch', '/profile', 'current_password', ['name' => 'N', 'email' => 'fresh@example.org'], 'default'],
        'two-factor on' => ['post', '/settings/2fa/enable', 'password', [], 'default'],
        'two-factor off' => ['delete', '/settings/2fa/disable', 'password', [], 'default'],
        'recovery codes' => ['post', '/settings/2fa/recovery-codes', 'password', [], 'default'],
        'delete account' => ['delete', '/profile', 'password', [], 'userDeletion'],
    ];
}

beforeEach(fn () => Queue::fake());

test('ten wrong passwords in an hour, on whatever form, and then not even the right one is looked at', function (string $form) {
    $user = pkUser();
    [$method, $path, $field, $extra, $bag] = pkForms()[$form];
    $tries = array_values(pkForms());
    foreach (range(1, 10) as $i) {
        [$m, $p, $f, $x, $b] = $tries[$i % count($tries)];
        pkAs($user)->{$m}($p, [$f => 'wrong-'.$i] + $x)->assertSessionHasErrorsIn($b, $f);
        $this->flushSession();
    }
    $before = $user->fresh()->getAttributes();
    $res = pkAs($user)->{$method}($path, [$field => PK_PASSWORD] + $extra)->assertSessionHasErrorsIn($bag, $field);
    expect(session('errors')->getBag($bag)->first($field))->toContain('Too many wrong passwords. Try again in 60 minutes')
        ->and($user->fresh()?->getAttributes())->toBe($before);

    // Somebody else is not affected, and after an hour the right password works.
    $this->flushSession();
    pkAs(pkUser())->post('/confirm-password', ['password' => PK_PASSWORD])->assertSessionHasNoErrors();
    $this->travel(61)->minutes();
    $this->flushSession();
    pkAs($user)->{$method}($path, [$field => PK_PASSWORD] + $extra)->assertSessionDoesntHaveErrors([$field], null, $bag);
})->with(array_keys(pkForms()));

test('right passwords do not count, and a reset by e-mail clears the count', function () {
    $user = pkUser();
    foreach (range(1, 15) as $i) {
        pkAs($user)->post('/confirm-password', ['password' => PK_PASSWORD])->assertSessionHasNoErrors();
    }
    foreach (range(1, 10) as $i) {
        pkAs($user)->post('/confirm-password', ['password' => 'wrong']);
    }
    auth()->logout();
    $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1'])->assertSessionHasNoErrors();
    $this->flushSession();
    pkAs($user)->post('/confirm-password', ['password' => 'Brand-new-pass-1'])->assertSessionHasNoErrors();
});

test('saving the profile with a password the browser filled in by itself uses up no try', function () {
    $user = pkUser(['username' => 'autofill']);
    foreach (range(1, 12) as $i) {
        pkAs($user)->patch('/profile', ['name' => 'N'.$i, 'email' => $user->email, 'username' => 'autofill', 'current_password' => 'an-old-one'])->assertSessionHasNoErrors();
    }
    expect(RateLimiter::attempts(AccountPassword::key($user)))->toBe(0);
});

test('the code that turns two-factor on can be tried ten times in 15 minutes', function () {
    $user = pkUser();
    $secret = (new Google2FA)->generateSecretKey();
    $user->forceFill(['two_factor_secret' => Crypt::encrypt($secret)])->save();
    foreach (range(1, 10) as $i) {
        pkAs($user)->post('/settings/2fa/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
    }
    $code = (new Google2FA)->getCurrentOtp($secret);
    pkAs($user)->post('/settings/2fa/confirm', ['code' => $code])->assertSessionHasErrors('code');
    expect($user->fresh()->two_factor_confirmed_at)->toBeNull();
    $this->travel(16)->minutes();
    $this->flushSession();
    pkAs($user)->post('/settings/2fa/confirm', ['code' => (new Google2FA)->getCurrentOtp($secret)]);
    expect($user->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

// ---- API keys -----------------------------------------------------------------

test('changing the password ends the API keys when the box is ticked, and leaves them when it is not', function () {
    HopApp::factory()->payhop()->create();
    $user = pkUser();
    ApiToken::generate($user->id, 'one');
    ApiToken::generate($user->id, 'two');
    ApiToken::generate($user->id, 'over', expiresAt: now()->subDay());
    $this->withoutVite();
    pkAs($user)->get('/settings')->assertSee('End my API keys too (2)');

    pkAs($user)->put('/password', ['current_password' => PK_PASSWORD, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1'])->assertSessionHasNoErrors();
    expect($user->apiTokens()->count())->toBe(3);
    pkAs($user)->put('/password', ['current_password' => 'Brand-new-pass-1', 'password' => 'Brand-new-pass-2', 'password_confirmation' => 'Brand-new-pass-2', 'end_api_keys' => '1'])
        ->assertSessionHas('status', 'Password changed. All your API keys were ended.');
    expect($user->apiTokens()->count())->toBe(0);
    Queue::assertPushed(SendHopEvent::class, fn ($j) => $j->type === 'api_tokens.revoked' && $j->data['sub'] === (string) $user->id && $j->data['token_hashes'] === []);
    pkAs($user)->get('/settings')->assertDontSee('End my API keys too');
});

test('the reset form offers it ticked, with the number, only to who holds the link', function () {
    HopApp::factory()->payhop()->create();
    $user = pkUser();
    ApiToken::generate($user->id, 'one');
    $token = Password::createToken($user);
    $this->withoutVite();
    $this->get('/reset-password/'.$token.'?email='.urlencode($user->email))->assertSee('End my API keys too (1)')->assertSeeHtml('mt-0.5" checked');
    $this->get('/reset-password/not-the-token?email='.urlencode($user->email))->assertOk()->assertDontSee('End my API keys too');

    $this->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1', 'end_api_keys' => '1'])->assertSessionHasNoErrors();
    expect($user->apiTokens()->count())->toBe(0);
    Queue::assertPushed(SendHopEvent::class, fn ($j) => $j->type === 'api_tokens.revoked');

    ApiToken::generate($user->id, 'kept');
    $this->post('/reset-password', ['token' => Password::createToken($user->fresh()), 'email' => $user->email, 'password' => 'Brand-new-pass-2', 'password_confirmation' => 'Brand-new-pass-2'])->assertSessionHasNoErrors();
    expect($user->apiTokens()->count())->toBe(1);
});

// ---- sign-in to a suspended account -------------------------------------------

test('only the right password learns that an account is suspended', function () {
    $user = pkUser(['email' => 'gone@example.com']);
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();

    $this->post('/login', ['email' => 'gone@example.com', 'password' => 'wrong'])->assertSessionHasErrors(['email' => __('auth.failed')]);
    $wrong = session('errors')->first('email');
    $this->flushSession();
    $this->post('/login', ['email' => 'nobody@example.com', 'password' => 'wrong'])->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toBe($wrong);
    $this->flushSession();
    $this->post('/login', ['email' => 'gone@example.com', 'password' => PK_PASSWORD, 'remember' => 'on'])->assertRedirect(route('suspended'))->assertCookieMissing(auth()->guard()->getRecallerName());
    $this->assertGuest();
});

test('wrong passwords for a suspended account are counted like any other', function () {
    $user = pkUser(['email' => 'gone@example.com']);
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
    foreach (range(1, 5) as $i) {
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])->post('/login', ['email' => 'gone@example.com', 'password' => 'wrong']);
    }
    expect(RateLimiter::attempts('gone@example.com|203.0.113.7'))->toBe(5);
});

test('every way of ending all keys tells the apps once, not twice', function (string $way) {
    HopApp::factory()->payhop()->create();
    $user = pkUser();
    ApiToken::generate($user->id, 'one');
    ApiToken::generate($user->id, 'two');
    if ($way === 'reset') {
        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1', 'end_api_keys' => '1'])->assertSessionHasNoErrors();
    } elseif ($way === 'reset of an unconfirmed account') {
        $user->forceFill(['email_verified_at' => null])->save();
        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1', 'end_api_keys' => '1'])->assertSessionHasNoErrors();
    } elseif ($way === 'change') {
        pkAs($user)->put('/password', ['current_password' => PK_PASSWORD, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1', 'end_api_keys' => '1'])->assertSessionHasNoErrors();
    } elseif ($way === 'suspend') {
        Suspension::suspend($user);
        Suspension::suspend($user); // the second time there is no key left to tell about
    } else {
        pkAs($user)->delete('/profile', ['password' => PK_PASSWORD])->assertRedirect(route('goodbye'));
    }
    expect(DB::table('api_tokens')->where('user_id', $user->id)->count())->toBe(0);
    Queue::assertPushed(SendHopEvent::class, fn ($j) => $j->type === 'api_tokens.revoked');
    expect(Queue::pushed(SendHopEvent::class, fn ($j) => $j->type === 'api_tokens.revoked' && $j->data['sub'] === (string) $user->id)->count())->toBe(1);
})->with(['reset', 'reset of an unconfirmed account', 'change', 'suspend', 'delete']);

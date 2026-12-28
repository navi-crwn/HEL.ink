<?php

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Schema;
use Laravel\Socialite\Facades\Socialite;

/*
 * Whether a Google account has a password of its own is kept with the account, not read from a log that is emptied after 90 days.
 */

const OP_HINT = 'Signed up with Google? You have no password yet.';

function opGoogle(string $email, string $id = 'G-9'): void
{
    $g = Mockery::mock(Laravel\Socialite\Contracts\User::class);
    [$g->id, $g->email, $g->name, $g->avatar, $g->user] = [$id, $email, 'Gina', 'https://example.com/a.png', ['email_verified' => true]];
    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('user')->andReturn($g);
}

function opPages(User $user): string
{
    test()->flushSession();
    test()->withoutVite();
    $as = fn () => test()->actingAs($user->fresh())->withSession(['2fa_verified' => true]);

    return $as()->get('/settings')->assertOk()->getContent().$as()->get('/confirm-password')->assertOk()->getContent();
}

test('a Google account keeps its password after the log is emptied', function () {
    $user = User::factory()->googleOnly()->create();
    // Beside "change password", "delete account", "turn on two-factor" and on the confirm page.
    expect(substr_count(opPages($user), OP_HINT))->toBe(4);
    auth()->logout();
    $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'a-new-Password-77!', 'password_confirmation' => 'a-new-Password-77!'])->assertSessionHasNoErrors();
    $this->travel(120)->days();
    $this->artisan('hop:prune-logs')->assertSuccessful();
    expect(ActivityLog::count())->toBe(0)->and($user->fresh()->hasOwnPassword())->toBeTrue()->and(opPages($user))->not->toContain(OP_HINT);
});

test('a sign-up through Google has no password of its own', function () {
    Mail::fake();
    opGoogle('gina@example.com');
    $this->get('/auth/google/callback');
    $gina = User::where('email', 'gina@example.com')->sole();
    expect($gina->hasOwnPassword())->toBeFalse()->and($gina->password)->not->toBeEmpty();
});

test('linking Google later changes nothing about the password', function () {
    $user = User::factory()->create(['email' => 'pat@example.com']);
    opGoogle('pat@example.com');
    $this->get('/auth/google/callback');
    expect($user->fresh()->google_id)->toBe('G-9')->and($user->fresh()->hasOwnPassword())->toBeTrue();
});

test('Google taking over an unconfirmed sign-up leaves no password of its own', function () {
    $user = User::factory()->unverified()->create(['email' => 'claimed@example.com']);
    opGoogle('claimed@example.com');
    $this->get('/auth/google/callback');
    expect($user->fresh()->hasOwnPassword())->toBeFalse()->and(Hash::check('password', $user->fresh()->password))->toBeFalse();
});

test('the right password, typed anywhere, fills it in for an account the update could not tell', function () {
    $user = User::factory()->googleOnly()->create();
    $this->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    expect($user->fresh()->hasOwnPassword())->toBeFalse();
    $this->post('/login', ['email' => $user->email, 'password' => 'password']);
    expect($user->fresh()->hasOwnPassword())->toBeTrue();

    $other = User::factory()->googleOnly('g-2')->create();
    $this->flushSession();
    $this->actingAs($other)->withSession(['2fa_verified' => true])->post('/confirm-password', ['password' => 'password'])->assertSessionHasNoErrors();
    expect($other->fresh()->hasOwnPassword())->toBeTrue();
});

test('the update fills it in for present accounts where something shows it', function () {
    $this->travelTo('2027-01-05'); // the sign-ins below lie after the split of the apps
    $made = fn (string $id) => User::factory()->googleOnly($id)->create(['created_at' => now()->subYear()]);
    [$nothing, $reset, $twoFactor, $form, $signedIn, $claimed, $claimedThenReset] = array_map($made, ['a', 'b', 'c', 'd', 'e', 'f', 'g']);
    $plain = User::factory()->create();
    $log = fn (User $u, string $model, string $text, int $days) => DB::table('activity_logs')->insert(['user_id' => $u->id, 'action' => 'updated', 'model' => $model,
        'model_id' => $u->id, 'description' => $text, 'created_at' => now()->subDays($days), 'updated_at' => now()]);
    $login = fn (User $u, ?string $provider, int $days) => DB::table('login_histories')->insert(['user_id' => $u->id, 'kind' => 'login', 'provider' => $provider, 'logged_in_at' => now()->subDays($days), 'created_at' => now(), 'updated_at' => now()]);
    $log($reset, 'Password', 'Reset password by email', 10);
    $twoFactor->forceFill(['two_factor_confirmed_at' => now()->subDays(100)])->saveQuietly();
    DB::table('legal_acceptances')->insert(['user_id' => $form->id, 'policy' => 'terms', 'version' => '1', 'sha256' => str_repeat('a', 64), 'source' => 'web', 'accepted_at' => now()->subDays(200)]);
    $login($signedIn, 'Some Provider Ltd', 5);
    $login($nothing, 'google', 5);
    foreach ([$claimed, $claimedThenReset] as $u) {
        $login($u, null, 20);
        $log($u, 'Account', 'Claimed through Google: the password, sessions', 10);
    }
    $log($claimedThenReset, 'Password', 'Reset password by email', 3);

    Schema::table('users', fn (Blueprint $t) => $t->dropColumn('password_set_at'));
    (require database_path('migrations/2026_12_28_000011_users_password_set_at.php'))->up();
    $has = fn (User $u) => $u->fresh()->hasOwnPassword();
    expect(array_map($has, [$plain, $reset, $twoFactor, $form, $signedIn, $claimedThenReset]))->toBe(array_fill(0, 6, true))
        ->and($has($nothing))->toBeFalse()->and($has($claimed))->toBeFalse()
        ->and($plain->fresh()->password_set_at->equalTo($plain->created_at))->toBeTrue();
});

<?php

use App\Http\Controllers\FeedbackController;
use App\Mail\ConfirmNewEmail;
use App\Mail\EmailChangedNotice;
use App\Models\HopApp;
use App\Models\User;
use App\Support\HopSignature;
use Hop\Safety\ClientAddress;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;

/*
 * Limits that count the visitor (an IPv6 /64 is one), do not let a stranger lock the owner out, and keep the hub from
 * mailing strangers.
 */

const VL_HOME = '203.0.113.5';
const VL_STRANGER = '198.51.100.9';

function vlFrom(string $ip)
{
    test()->flushSession();
    auth()->logout();

    return test()->withServerVariables(['REMOTE_ADDR' => $ip]);
}

function vlReset(string $ip, User $user, string $token)
{
    return vlFrom($ip)->post('/reset-password', ['token' => $token, 'email' => $user->email, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1']);
}

beforeEach(function () {
    Mail::fake();
    Notification::fake();
    Queue::fake();
});

test('the part of an address that is one visitor', function () {
    expect(ClientAddress::group('203.0.113.5'))->toBe('203.0.113.5')
        ->and(ClientAddress::group('2001:db8:1:2:aaaa::1'))->toBe(ClientAddress::group('2001:0DB8:1:2::ffff'))
        ->and(ClientAddress::group('2001:db8:1:3::1'))->not->toBe(ClientAddress::group('2001:db8:1:2::1'))
        ->and(ClientAddress::group('::ffff:203.0.113.5'))->toBe('203.0.113.5')
        ->and(ClientAddress::group(ClientAddress::group('2001:db8:1:2::1')))->toBe(ClientAddress::group('2001:db8:1:2::1'))
        ->and(ClientAddress::same('2001:db8:1:2::1', '2001:db8:1:2:3:4:5:6'))->toBeTrue()
        ->and(ClientAddress::same('203.0.113.5', '203.0.113.6'))->toBeFalse()
        ->and(ClientAddress::same(null, null))->toBeFalse()
        ->and(FeedbackController::addressKey('2001:db8:1:2::1'))->toBe(ClientAddress::group('2001:db8:1:2::1'));
});

test('a stranger who sends wrong reset links does not stop the owner, and is stopped after five', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    foreach (range(1, 5) as $i) {
        vlReset(VL_STRANGER, $user, 'wrong-'.$i)->assertSessionHasErrors('email');
    }
    vlReset(VL_STRANGER, $user, $token)->assertSessionHasErrors('email');
    expect(session('errors')->first('email'))->toStartWith('Too many tries. Try again in');
    vlReset(VL_HOME, $user, $token)->assertSessionHasNoErrors()->assertRedirect(route('login'));
});

test('another address of the same /64 gets no new tries; another /64 does', function () {
    $user = User::factory()->create();
    $token = Password::createToken($user);
    foreach (range(1, 5) as $i) {
        vlReset('2001:db8:1:2::'.$i, $user, 'wrong-'.$i);
    }
    vlReset('2001:db8:1:2:9:9:9:9', $user, $token)->assertSessionHasErrors('email');
    vlReset('2001:db8:1:3::1', $user, $token)->assertSessionHasNoErrors();
});

test('sign-in and sign-up count a /64 as one visitor', function () {
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    foreach (range(1, 5) as $i) {
        vlFrom('2001:db8:1:2::'.$i)->post('/login', ['email' => $user->email, 'password' => 'wrong']);
    }
    vlFrom('2001:db8:1:2::77')->post('/login', ['email' => $user->email, 'password' => 'right-password-1'])->assertStatus(429);
    vlFrom('2001:db8:1:3::1')->post('/login', ['email' => $user->email, 'password' => 'right-password-1'])->assertSessionHasNoErrors();

    config(['abuse.register_per_ip_per_hour' => 2]);
    foreach ([1, 2, 3] as $i) {
        $res = vlFrom('2001:db8:5:5::'.$i)->post('/register', ['name' => 'u', 'email' => "u{$i}@example.com", 'password' => 'password', 'password_confirmation' => 'password', 'tos_accepted' => '1']);
    }
    $res->assertSessionHasErrors('email');
    expect(User::where('email', 'u3@example.com')->exists())->toBeFalse();
});

test('a plain throttled page counts a /64 as one visitor, and a member by account', function () {
    $user = User::factory()->create();
    foreach (range(1, 20) as $i) {
        vlFrom('2001:db8:1:2::'.dechex($i))->get('/email-change/1/undo')->assertStatus(410);
    }
    vlFrom('2001:db8:1:2::ffff')->get('/email-change/1/undo')->assertStatus(429);
    vlFrom('2001:db8:1:3::1')->get('/email-change/1/undo')->assertStatus(410);
    $this->flushSession();
    $this->actingAs($user)->withServerVariables(['REMOTE_ADDR' => '2001:db8:1:2::ffff'])->get('/email-change/1/undo')->assertStatus(410);
});

// ---- signing in through an app ---------------------------------------------------

function vlAppLogin(string $ip, string $email, string $password)
{
    $secret = 'pixelhop-secret-that-is-long-enough-12345';
    HopApp::where('slug', 'pixelhop')->exists() || HopApp::factory()->pixelhop($secret)->create(['capabilities' => ['account_api']]);
    [$body, $ts] = [json_encode(['email' => $email, 'password' => $password, 'ip' => $ip]), (string) time()];

    return test()->call('POST', '/api/pixelhop/login', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_PIXELHOP_TIMESTAMP' => $ts,
        'HTTP_X_PIXELHOP_SIGNATURE' => HopSignature::b64(hash_hmac('sha256', 'pixelhop-api|'.$ts.'|'.$body, $secret, true))], $body);
}

test('wrong passwords through an app stop the visitor who sends them, not the owner', function () {
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    foreach (range(1, 10) as $i) {
        vlAppLogin('2001:db8:1:2::'.$i, $user->email, 'wrong')->assertStatus(401);
    }
    vlAppLogin('2001:db8:1:2::99', $user->email, 'right-password-1')->assertStatus(429);
    vlAppLogin(VL_HOME, $user->email, 'right-password-1')->assertOk();
});

test('many addresses together get 100 guesses an hour at one account; the owner still gets in from the usual place', function () {
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    $user->forceFill(['last_login_ip' => VL_HOME])->saveQuietly();
    foreach (range(1, 100) as $i) {
        vlAppLogin('198.51.100.'.$i, $user->email, 'wrong')->assertStatus(401);
    }
    vlAppLogin('198.51.100.200', $user->email, 'right-password-1')->assertStatus(429);
    vlAppLogin(VL_HOME, $user->email, 'right-password-1')->assertOk();
});

test('an IP ban counts for the whole /64 and however the address is written; a ban that ran out does not', function () {
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    $ban = fn (string $ip, $until = null) => DB::table('ip_bans')->insert(['ip_address' => $ip, 'reason' => 'x', 'expires_at' => $until, 'created_at' => now(), 'updated_at' => now()]);
    $try = fn (string $ip) => vlAppLogin($ip, $user->email, 'right-password-1');
    $ban('2001:0DB8:0001:0002::1');
    $ban('198.51.100.9');
    $ban('2001:db8:7:7::1', now()->subMinute());
    $try('2001:db8:1:2:abcd::9')->assertForbidden()->assertJson(['error' => 'banned']);
    $try('198.51.100.9')->assertForbidden();
    $try('::ffff:198.51.100.9')->assertForbidden();
    foreach (['2001:db8:1:3::1', '198.51.100.10', '2001:db8:7:7::1'] as $free) {
        $try($free)->assertOk();
    }
});

// ---- mail to strangers ----------------------------------------------------------

function vlAsk(User $user, string $email)
{
    test()->flushSession();
    $res = test()->actingAs($user->fresh())->withSession(['2fa_verified' => true])->patch('/profile', ['name' => $user->name, 'email' => $email, 'current_password' => 'password']);
    app(DeferredCallbackCollection::class)->invoke();

    return $res;
}

test('one account can make the hub mail five new addresses an hour and ten a day', function () {
    $user = User::factory()->create();
    foreach (range(1, 5) as $i) {
        vlAsk($user, "stranger{$i}@example.org")->assertSessionHasNoErrors();
    }
    vlAsk($user, 'stranger6@example.org')->assertSessionHasErrors('email');
    $this->travel(61)->minutes();
    foreach (range(6, 10) as $i) {
        vlAsk($user, "stranger{$i}@example.org")->assertSessionHasNoErrors();
    }
    $this->travel(61)->minutes();
    vlAsk($user, 'stranger11@example.org')->assertSessionHasErrors('email');
    Mail::assertSent(ConfirmNewEmail::class, 10);
    // Every accepted change was told to the owner.
    Mail::assertSent(EmailChangedNotice::class, 10);
    $this->travel(24)->hours();
    vlAsk($user, 'stranger12@example.org')->assertSessionHasNoErrors();
});

test('one address gets three such mails a day, from all accounts and ways together', function () {
    vlAsk(User::factory()->create(), 'victim@example.org')->assertSessionHasNoErrors();
    vlAsk(User::factory()->create(), 'victim+a@example.org')->assertSessionHasNoErrors();
    vlFrom(VL_STRANGER)->post('/register', ['name' => 'V', 'email' => 'victim@example.org', 'password' => 'password-9', 'password_confirmation' => 'password-9', 'tos_accepted' => '1'])->assertSessionHasNoErrors();
    app(DeferredCallbackCollection::class)->invoke();
    $victim = User::where('email', 'victim@example.org')->sole();
    Notification::assertSentToTimes($victim, VerifyEmail::class, 1);

    vlAsk(User::factory()->create(), 'victim+b@example.org')->assertSessionHasErrors('email');
    $this->flushSession();
    $this->withoutVite()->actingAs($victim)->get('/verify-email')->assertOk()->assertSee('This address has had all the emails we send it in a day.');
    $this->actingAs($victim)->post('/email/verification-notification')->assertSessionHasErrors('email');
    vlFrom(VL_STRANGER)->post('/forgot-password', ['email' => 'victim@example.org']);
    Notification::assertSentToTimes($victim, VerifyEmail::class, 1);
    Notification::assertNotSentTo($victim, ResetPassword::class);
    Mail::assertSent(ConfirmNewEmail::class, 2);

    $this->travel(25)->hours();
    $this->flushSession();
    $this->actingAs($victim)->post('/email/verification-notification')->assertSessionHasNoErrors();
    Notification::assertSentToTimes($victim, VerifyEmail::class, 2);
});

test('a stranger who asks for reset links does not use up the owner\'s', function () {
    $user = User::factory()->create(['email' => 'member@example.com']);
    $ask = fn (string $ip) => vlFrom($ip)->post('/forgot-password', ['email' => 'member@example.com']);
    foreach (range(1, 3) as $i) {
        $ask(VL_STRANGER)->assertSessionHasNoErrors();
    }
    $ask(VL_STRANGER)->assertSessionHasErrors('email');
    $before = Notification::sent($user, ResetPassword::class)->count();
    $this->travel(2)->minutes(); // the broker itself sends at most one a minute
    $ask(VL_HOME)->assertSessionHasNoErrors();
    expect(Notification::sent($user, ResetPassword::class)->count())->toBe($before + 1);
});

test('reset links to one member stop at 20 a day for strangers, never for the place of the last sign-in, and nobody is told', function () {
    $user = User::factory()->create(['email' => 'member@example.com']);
    $user->forceFill(['last_login_ip' => VL_HOME])->saveQuietly();
    foreach (range(1, 25) as $i) {
        $this->travel(2)->minutes();
        $res = vlFrom('198.51.100.'.$i)->post('/forgot-password', ['email' => 'member@example.com'])->assertSessionHasNoErrors();
    }
    $member = $res->getSession()->get('status');
    expect(Notification::sent($user, ResetPassword::class)->count())->toBe(20);
    expect(vlFrom(VL_STRANGER)->post('/forgot-password', ['email' => 'nobody@example.com'])->getSession()->get('status'))->toBe($member);
    $this->travel(2)->minutes();
    vlFrom(VL_HOME)->post('/forgot-password', ['email' => 'member@example.com']);
    expect(Notification::sent($user, ResetPassword::class)->count())->toBe(21);
});

<?php

use App\Jobs\SendHopEvent;
use App\Mail\ConfirmNewEmail;
use App\Mail\EmailChangedNotice;
use App\Mail\WelcomeEmail;
use App\Models\EmailChange;
use App\Models\HopApp;
use App\Models\User;
use App\Services\EmailChanges;
use App\Services\UserDeletion;
use Hop\Ui\Locales;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

/*
 * A new e-mail address counts for nothing until its link is opened; the old address keeps working and can stop the change.
 */

const EC_PASSWORD = 'the-old-password-1';

function ecUser(array $with = []): User
{
    $user = User::factory()->create($with + ['email' => 'owner@example.com', 'username' => 'owner1', 'password' => Hash::make(EC_PASSWORD)]);
    $user->forceFill(['two_factor_secret' => Crypt::encrypt('SECRET'), 'two_factor_recovery_codes' => Crypt::encrypt('[]'), 'two_factor_confirmed_at' => now()])->save();

    return $user->fresh();
}

function ecAsk(User $user, string $email = 'new@example.org')
{
    $res = test()->actingAs($user->fresh())->withSession(['2fa_verified' => true])
        ->patch('/profile', ['name' => $user->name, 'email' => $email, 'current_password' => EC_PASSWORD]);
    app(DeferredCallbackCollection::class)->invoke();

    return $res;
}

function ecGoogle(string $email): void
{
    $g = Mockery::mock(Laravel\Socialite\Contracts\User::class);
    $g->id = 'gid-'.Str::random(6);
    $g->email = $email;
    $g->name = 'Somebody';
    $g->avatar = 'https://example.com/a.png';
    $g->user = ['email_verified' => true];
    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('user')->andReturn($g);
}

beforeEach(function () {
    Mail::fake();
    Notification::fake();
    Queue::fake();
    HopApp::factory()->payhop()->create();
});

test('asking for another address changes nothing yet: both mailboxes get a mail and the old one still signs in and resets', function () {
    $user = ecUser(['google_id' => 'G-1']);
    ecAsk($user)->assertSessionHasNoErrors()->assertSessionHas('status', 'Profile saved. We sent a link to new@example.org.');

    $fresh = $user->fresh();
    expect($fresh->email)->toBe('owner@example.com')->and($fresh->hasVerifiedEmail())->toBeTrue()
        ->and($fresh->google_id)->toBe('G-1')->and($fresh->two_factor_secret)->not->toBeNull();
    Mail::assertSent(ConfirmNewEmail::class, fn ($m) => $m->hasTo('new@example.org'));
    Mail::assertSent(EmailChangedNotice::class, fn ($m) => $m->hasTo('owner@example.com') && ! $m->done);
    Queue::assertNotPushed(SendHopEvent::class, fn ($j) => str_contains(json_encode($j->data), 'new@example.org'));

    auth()->logout();
    $this->post('/login', ['email' => 'new@example.org', 'password' => EC_PASSWORD])->assertSessionHasErrors('email');
    $this->assertGuest();
    $this->post('/login', ['email' => 'owner@example.com', 'password' => EC_PASSWORD]);
    $this->assertAuthenticatedAs($fresh);
    auth()->logout();
    $this->post('/forgot-password', ['email' => 'owner@example.com']);
    Notification::assertSentTo($user, ResetPassword::class);
    $this->post('/forgot-password', ['email' => 'new@example.org']);
    Notification::assertSentToTimes($user, ResetPassword::class, 1);
});

test('the link in the new mailbox moves the account, only for somebody signed in to it', function () {
    $user = ecUser(['google_id' => 'G-1']);
    ecAsk($user);
    $url = EmailChanges::confirmUrl(EmailChange::sole());
    auth()->logout();
    $this->flushSession();
    $this->get($url)->assertRedirect(route('login'));

    $other = User::factory()->create(['email' => 'other@example.net']);
    $this->actingAs($other)->withSession(['2fa_verified' => true])->get($url)->assertSessionHasErrors('email');
    expect($user->fresh()->email)->toBe('owner@example.com')->and($other->fresh()->email)->toBe('other@example.net');

    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);
    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->get($url)
        ->assertRedirect(route('settings').'#account')->assertSessionHas('status', 'Your email address is new@example.org.');
    app(DeferredCallbackCollection::class)->invoke();
    $fresh = $user->fresh();
    expect($fresh->email)->toBe('new@example.org')->and($fresh->hasVerifiedEmail())->toBeTrue()->and($fresh->google_id)->toBeNull()
        ->and($fresh->two_factor_secret)->not->toBeNull()
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    Mail::assertSent(EmailChangedNotice::class, fn ($m) => $m->hasTo('owner@example.com') && $m->done);
    Mail::assertNotSent(WelcomeEmail::class);
    Queue::assertPushed(SendHopEvent::class, fn ($j) => $j->type === 'profile.updated' && ($j->data['email'] ?? null) === 'new@example.org');

    // Opened twice: the same answer, nothing breaks.
    $this->actingAs($fresh)->withSession(['2fa_verified' => true])->get($url)->assertSessionHas('status', 'Your email address is new@example.org.');
});

test('a link that ran out, was changed or was replaced by a newer one does nothing', function () {
    $user = ecUser();
    ecAsk($user);
    $first = EmailChanges::confirmUrl(EmailChange::sole());
    ecAsk($user, 'second@example.org');
    expect(EmailChange::pluck('new_email')->all())->toBe(['second@example.org']);
    $second = EmailChanges::confirmUrl(EmailChange::sole());

    $open = fn (string $url) => $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->get($url);
    $open($first)->assertSessionHasErrors('email');
    $open($second.'x')->assertSessionHasErrors('email');
    $this->travel(73)->hours();
    $this->flushSession(); // signed out by the idle time, and in again
    $open($second)->assertSessionHasErrors('email');
    expect($user->fresh()->email)->toBe('owner@example.com');
});

test('Settings shows the address that waits, sends the link again and drops it', function () {
    $user = ecUser();
    ecAsk($user);
    $page = fn () => $this->withoutVite()->actingAs($user->fresh())->withSession(['2fa_verified' => true])->get('/settings');
    $page()->assertOk()->assertSee('Waiting for you to confirm new@example.org.')->assertSee('Until then you sign in with owner@example.com.');

    $this->travel(70)->hours();
    $this->flushSession();
    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->post('/email-change/resend')->assertSessionHas('status', 'We sent a link to new@example.org.');
    app(DeferredCallbackCollection::class)->invoke();
    Mail::assertSent(ConfirmNewEmail::class, 2);
    Mail::assertSent(EmailChangedNotice::class, 1);
    $this->travel(70)->hours(); // the time started again
    $this->flushSession();
    expect(EmailChange::sole()->isWaiting())->toBeTrue();

    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->delete('/email-change')->assertSessionHas('status', 'Your email address stays owner@example.com.');
    expect(EmailChange::count())->toBe(0);
    $page()->assertDontSee('Waiting for you to confirm');
});

test('the old mailbox stops a change that waits: opening the page does nothing, the button ends every session', function () {
    $user = ecUser();
    ecAsk($user);
    $url = EmailChanges::undoUrl(EmailChange::sole());
    auth()->logout();
    $this->flushSession();
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);

    $this->get($url)->assertOk()->assertSee('Keep your old email address?')->assertHeader('X-Robots-Tag');
    expect(EmailChange::count())->toBe(1);
    $this->post($url)->assertOk()->assertSee('Your account keeps this address');
    app(DeferredCallbackCollection::class)->invoke();
    expect(EmailChange::count())->toBe(0)->and($user->fresh()->email)->toBe('owner@example.com')
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    Notification::assertSentTo($user, ResetPassword::class);
    $this->get($url)->assertStatus(410);
    $this->post($url)->assertStatus(410);
    $this->post(preg_replace('/signature=\w+/', 'signature=0', $url))->assertStatus(410);
});

test('for seven days the old mailbox takes back an account that was moved, two-factor included', function () {
    $user = ecUser();
    ecAsk($user);
    $change = EmailChange::sole();
    expect(EmailChanges::confirm($change))->toBeTrue();
    $url = EmailChanges::undoUrl($change->fresh());
    $this->flushSession();
    auth()->logout();

    $this->travel(6)->days();
    $this->get($url)->assertOk()->assertSee('Your HOP ID was moved away from owner@example.com.');
    $this->post($url)->assertOk();
    $fresh = $user->fresh();
    expect($fresh->email)->toBe('owner@example.com')->and($fresh->hasVerifiedEmail())->toBeTrue()->and($fresh->two_factor_secret)->not->toBeNull();
});

test('after seven days the link has run out and the old address is free', function () {
    $user = ecUser();
    ecAsk($user);
    $change = EmailChange::sole();
    EmailChanges::confirm($change);
    $url = EmailChanges::undoUrl($change->fresh());
    auth()->logout();
    $this->flushSession();
    $register = fn () => $this->post('/register', ['name' => 'Somebody', 'email' => 'owner@example.com', 'password' => 'password-9', 'password_confirmation' => 'password-9', 'tos_accepted' => '1']);

    $register()->assertSessionHasErrors('email');
    ecGoogle('owner@example.com');
    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHas('error', fn ($m) => str_contains($m, 'kept for it'));
    expect(User::where('email', 'owner@example.com')->exists())->toBeFalse();

    $this->travel(8)->days();
    $this->get($url)->assertStatus(410);
    $this->artisan('hop:prune-logs')->assertSuccessful();
    expect(EmailChange::count())->toBe(0);
    $register()->assertSessionHasNoErrors();
    expect(User::where('email', 'owner@example.com')->exists())->toBeTrue();
});

test('an address that only waits blocks nobody: its owner signs up, and the change then ends', function () {
    $user = ecUser();
    ecAsk($user);
    $url = EmailChanges::confirmUrl(EmailChange::sole());
    auth()->logout();
    $this->flushSession();
    $this->post('/register', ['name' => 'Real', 'email' => 'new@example.org', 'password' => 'password-9', 'password_confirmation' => 'password-9', 'tos_accepted' => '1'])->assertSessionHasNoErrors();
    $real = User::where('email', 'new@example.org')->sole();

    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->get($url)->assertSessionHasErrors('email');
    expect($user->fresh()->email)->toBe('owner@example.com')->and($real->fresh()->email)->toBe('new@example.org');
});

test('Google with the address that waits makes its own account and never touches this one', function () {
    $user = ecUser();
    ecAsk($user);
    auth()->logout();
    $this->flushSession();
    ecGoogle('new@example.org');
    $this->get('/auth/google/callback');
    expect(User::where('email', 'new@example.org')->sole()->id)->not->toBe($user->id)
        ->and($user->fresh()->two_factor_secret)->not->toBeNull()->and($user->fresh()->password)->toBe($user->password);
});

test('an account that waits since before this rule keeps two-factor through a reset and through Google', function (string $way) {
    $user = ecUser();
    $user->forceFill(['email' => 'limbo@example.org', 'email_verified_at' => null, 'email_proven_at' => now()])->save();

    if ($way === 'reset') {
        $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => 'limbo@example.org', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])->assertSessionHasNoErrors();
    } else {
        ecGoogle('limbo@example.org');
        $this->get('/auth/google/callback');
    }
    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()->and($user->fresh()->two_factor_secret)->not->toBeNull();
})->with(['reset', 'google']);

test('an account whose address was never confirmed still loses the two-factor somebody else put on it', function () {
    $user = ecUser();
    $user->forceFill(['email_verified_at' => null])->save();
    $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])->assertSessionHasNoErrors();
    expect($user->fresh()->two_factor_secret)->toBeNull();
});

test('accounts that wait at the moment of the update are found, and their link still works', function () {
    $waits = User::factory()->unverified()->create();
    $never = User::factory()->unverified()->create();
    DB::table('activity_logs')->insert(['user_id' => $waits->id, 'action' => 'updated', 'model' => 'Profile', 'model_id' => $waits->id,
        'description' => 'Updated profile: email: a@example.com → b@example.com', 'created_at' => now(), 'updated_at' => now()]);
    Schema::table('users', fn ($t) => $t->dropColumn('email_proven_at'));
    (require database_path('migrations/2026_12_28_000010_account_safety.php'))->up();

    expect($waits->fresh()->provedAnAddress())->toBeTrue()->and($never->fresh()->provedAnAddress())->toBeFalse();
    $url = URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $waits->id, 'hash' => sha1($waits->email)]);
    $this->actingAs($waits->fresh())->get($url);
    expect($waits->fresh()->hasVerifiedEmail())->toBeTrue();
});

test('a typing mistake at sign-up is corrected at once, and the link goes to the right address', function () {
    $user = User::factory()->unverified()->create(['email' => 'tpyo@example.com', 'password' => Hash::make(EC_PASSWORD)]);
    ecAsk($user, 'typo@example.com')->assertSessionHasNoErrors();
    expect($user->fresh()->email)->toBe('typo@example.com')->and(EmailChange::count())->toBe(0);
    Notification::assertSentTo($user, VerifyEmail::class);
    Mail::assertNotSent(EmailChangedNotice::class);
});

test('a new password ends a change that waits', function () {
    $user = ecUser();
    ecAsk($user);
    auth()->logout();
    $this->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])->assertSessionHasNoErrors();
    expect(EmailChange::count())->toBe(0);
});

test('the account export names the change, and deleting the account removes it', function () {
    $user = ecUser();
    ecAsk($user);
    $json = $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->post(route('settings.export.account'))->assertOk()->streamedContent();
    expect(json_decode($json, true)['email_changes'][0]['new_email'])->toBe('new@example.org');
    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->delete('/profile', ['password' => EC_PASSWORD]);
    expect($user->fresh())->toBeNull()->and(EmailChange::count())->toBe(0);
});

test('the mails and the undo page are written in every language and show no full new address', function () {
    $change = EmailChanges::start(ecUser(), 'secret.new@beispiel.de');
    $english = ['Somebody asked', 'If this was you', 'This was not me', 'Confirm this address', 'The link works', 'Keep my old address'];
    foreach (Locales::codes() as $code) {
        $notice = (new EmailChangedNotice($change, $code))->render();
        $confirm = (new ConfirmNewEmail($change, $code))->render();
        $page = $this->withoutVite()->get(EmailChanges::undoUrl($change).'&lang='.$code);
        expect($notice)->toContain('s•••@b•••.de')->not->toContain('secret.new@')->and($confirm)->not->toContain('owner@example.com');
        if ($code !== 'en') {
            expect($notice.$confirm)->not->toContain(...$english);
        }
    }
});

test('an account that is deleted while an address waits: both links stop working and both addresses are free', function () {
    $user = ecUser();
    ecAsk($user);
    $change = EmailChange::sole();
    [$confirm, $undo] = [EmailChanges::confirmUrl($change), EmailChanges::undoUrl($change)];
    $this->flushSession();
    $this->actingAs($user->fresh())->withSession(['2fa_verified' => true])->delete('/profile', ['password' => EC_PASSWORD])->assertRedirect(route('goodbye'));
    Queue::assertPushed(SendHopEvent::class, fn ($j) => $j->type === 'account.deleted' && $j->data['email'] === 'owner@example.com');
    Queue::assertNotPushed(SendHopEvent::class, fn ($j) => str_contains(json_encode($j->data), 'new@example.org'));
    expect(EmailChange::count())->toBe(0);
    $this->flushSession();
    $this->get($undo)->assertStatus(410);
    $this->post($undo)->assertStatus(410);
    $other = User::factory()->create();
    $this->actingAs($other)->withSession(['2fa_verified' => true])->get($confirm)->assertSessionHasErrors('email');
    expect($other->fresh()->email)->toBe($other->email);
    foreach (['owner@example.com', 'new@example.org'] as $email) {
        auth()->logout();
        $this->flushSession();
        $this->post('/register', ['name' => 'Somebody', 'email' => $email, 'password' => 'password-9', 'password_confirmation' => 'password-9', 'tos_accepted' => '1'])->assertSessionHasNoErrors();
        expect(User::where('email', $email)->exists())->toBeTrue();
    }
});

test('the same when the change was confirmed a moment ago', function () {
    $user = ecUser();
    ecAsk($user);
    $change = EmailChange::sole();
    EmailChanges::confirm($change);
    $undo = EmailChanges::undoUrl($change->fresh());
    app(UserDeletion::class)->delete($user->fresh());
    auth()->logout();
    $this->flushSession();
    $this->post($undo)->assertStatus(410);
    expect(EmailChange::count())->toBe(0)->and(User::where('email', 'owner@example.com')->exists())->toBeFalse();
});

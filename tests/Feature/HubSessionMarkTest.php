<?php

use App\Models\Role;
use App\Models\User;
use App\Services\AccountSessions;
use App\Services\Suspension;
use App\Services\UserDeletion;
use Hop\Auth\SessionRevoker;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
 * The hub, LinkHop and BioHop share the sessions table. On session.revoked an app deletes the rows of the account, except
 * the hub's own, which carry a mark: the hub ends those itself.
 */

/** A row of the shared table: the hub's (with the mark) or an app's. */
function hsRow(User $user, bool $hub): string
{
    $id = Str::random(40);
    $data = ['login_web_x' => $user->id] + ($hub ? [SessionRevoker::OWNER_KEY => SessionRevoker::HUB] : []);
    DB::table('sessions')->insert(['id' => $id, 'user_id' => $user->id, 'payload' => base64_encode(serialize($data)), 'last_activity' => time()]);

    return $id;
}

/** @return list<string> */
function hsRows(User $user): array
{
    return DB::table('sessions')->where('user_id', $user->id)->pluck('id')->all();
}

function hsUseTable(): void
{
    config(['session.driver' => 'database']);
    app('session')->forgetDrivers();
}

beforeEach(fn () => Queue::fake());

test('a password sign-in, a sign-up and the "remember me" cookie mark the session', function () {
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    $res = $this->post('/login', ['email' => $user->email, 'password' => 'right-password-1', 'remember' => 'on'])->assertSessionHas(SessionRevoker::OWNER_KEY, SessionRevoker::HUB);
    $cookie = collect($res->headers->getCookies())->first(fn ($c) => str_starts_with($c->getName(), 'remember_web_'));

    $this->flushSession();
    auth()->forgetGuards();
    $this->withoutVite()->withUnencryptedCookie($cookie->getName(), $cookie->getValue())->get('/dashboard')->assertOk()
        ->assertSessionHas(SessionRevoker::OWNER_KEY, SessionRevoker::HUB);

    $this->flushSession();
    auth()->forgetGuards();
    $this->withUnencryptedCookies([$cookie->getName() => ''])->post('/register', ['name' => 'New', 'email' => 'new@example.com', 'password' => 'password-12', 'password_confirmation' => 'password-12', 'tos_accepted' => '1'])
        ->assertSessionHas(SessionRevoker::OWNER_KEY, SessionRevoker::HUB);
});

test('a session from before the mark gets it at the next page, and signing out takes it away', function () {
    $user = User::factory()->create();
    $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true])->get('/dashboard')->assertSessionHas(SessionRevoker::OWNER_KEY, SessionRevoker::HUB);
    $this->post('/logout')->assertSessionMissing(SessionRevoker::OWNER_KEY);
    $this->withoutVite()->get('/login')->assertOk()->assertSessionMissing(SessionRevoker::OWNER_KEY);
});

test('an app that ends its sessions leaves the row of a real sign-in at the hub alone', function () {
    hsUseTable();
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    $this->post('/login', ['email' => $user->email, 'password' => 'right-password-1'])->assertSessionHasNoErrors();
    [$hub] = hsRows($user);
    hsRow($user, false);

    SessionRevoker::revoke($user->id, time());

    expect(hsRows($user))->toBe([$hub]);
});

test('the window that changes the password stays, the other hub windows and the app sessions end', function () {
    hsUseTable();
    $user = User::factory()->create(['password' => Hash::make('right-password-1')]);
    $this->post('/login', ['email' => $user->email, 'password' => 'right-password-1']);
    [$here] = hsRows($user);
    [$elsewhere, $app] = [hsRow($user, true), hsRow($user, false)];

    $this->withCookie(config('session.cookie'), $here)
        ->put('/password', ['current_password' => 'right-password-1', 'password' => 'brand-New-pass-22', 'password_confirmation' => 'brand-New-pass-22'])->assertSessionHasNoErrors();
    $left = hsRows($user);
    expect($left)->toHaveCount(1)->not->toContain($elsewhere)->not->toContain($app);

    // LinkHop handles the event, and handles it again hours later.
    SessionRevoker::revoke($user->id, time());
    SessionRevoker::revoke($user->id, time() - 7200);
    expect(hsRows($user))->toBe($left);
});

test('the hub ends its own rows itself wherever it relied on the apps', function (string $how) {
    $user = User::factory()->create();
    hsRow($user, true);
    hsRow($user, false);
    $admin = User::factory()->create();
    $admin->roles()->create(['role' => Role::OWNER, 'app_slug' => null]);

    match ($how) {
        'revoke' => AccountSessions::end($user),
        'suspend' => Suspension::suspend($user),
        'delete' => app(UserDeletion::class)->delete($user),
        'admin page' => $this->actingAs($admin)->withSession(['2fa_verified' => true])->post(route('admin.users.suspend', $user)),
    };

    expect(hsRows($user))->toBe([]);
})->with(['revoke', 'suspend', 'delete', 'admin page']);

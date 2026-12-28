<?php

use App\Jobs\SendHopEvent;
use App\Models\ApiToken;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

/*
 * Suspending an account from an app's abuse scan (POST /api/hop/accounts/suspend), and telling every app on every press.
 */

const SE_SECRET = 'linkhop-test-secret-that-is-long-enough-123';

function seApp(string $slug, string $secret = SE_SECRET, array $capabilities = ['events']): HopApp
{
    return HopApp::create(['slug' => $slug, 'name' => ucfirst($slug), 'url' => "https://{$slug}.example.test", 'callback_path' => '/auth/sso/callback',
        'start_path' => '/login', 'status' => 'active', 'secret' => $secret, 'capabilities' => $capabilities]);
}

function seCall(string $path, array $payload, string $app = 'linkhop', string $secret = SE_SECRET, string $actor = 'system')
{
    $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    [$body, $ts, $nonce] = [json_encode($payload), (string) time(), $b64(random_bytes(16))];
    $sig = $b64(hash_hmac('sha256', implode('|', ['hop1', $app, $ts, $nonce, 'POST', $path, hash('sha256', $body)]), $secret, true));

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => $app,
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => $actor, 'HTTP_X_HOP_SIGNATURE' => $sig], $body);
}

function seSuspend(array $payload, string $app = 'linkhop', string $secret = SE_SECRET)
{
    return seCall('/api/hop/accounts/suspend', $payload + ['reason' => '5 links to blocked sites in a day', 'source' => 'linkhop'], $app, $secret);
}

function seStatusEvents(User $user, string $status): int
{
    return Queue::pushed(SendHopEvent::class, fn ($j) => $j->type === 'account.status' && $j->data['sub'] === (string) $user->id && $j->data['status'] === $status)->count();
}

beforeEach(function () {
    Queue::fake();
    seApp('linkhop');
});

test('an app that scans for abuse suspends an account: sessions and keys end and every app hears of it', function () {
    $user = User::factory()->create();
    ApiToken::generate($user->id, 'x');
    DB::table('sessions')->insert(['id' => Str::random(40), 'user_id' => $user->id, 'payload' => 'x', 'last_activity' => time()]);

    seSuspend(['sub' => (string) $user->id])->assertOk()->assertJson(['ok' => true, 'data' => ['status' => 'suspended', 'changed' => true]]);
    expect($user->fresh()->isSuspended())->toBeTrue()->and($user->apiTokens()->count())->toBe(0)
        ->and(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)->and(seStatusEvents($user, 'suspended'))->toBe(1);
    $audit = HopAudit::sole();
    expect([$audit->actor, $audit->app_slug, $audit->action, $audit->target_id, $audit->reason])->toBe(['system', 'linkhop', 'suspend', (string) $user->id, '5 links to blocked sites in a day'])
        ->and($audit->params['source'])->toBe('linkhop');

    // Sent again: no error, the apps hear it again, no second line in the audit.
    seSuspend(['sub' => $user->id])->assertOk()->assertJsonPath('data.changed', false);
    expect(seStatusEvents($user, 'suspended'))->toBe(2)->and(HopAudit::count())->toBe(1);
    // The keys ended the first time, and the apps heard of that once.
    expect(Queue::pushed(SendHopEvent::class, fn ($j) => $j->type === 'api_tokens.revoked')->count())->toBe(1);
});

test('an account the app had to suspend by itself, because the hub was down, still gets its line in the audit', function () {
    $user = User::factory()->create();
    DB::table('users')->where('id', $user->id)->update(['status' => User::STATUS_SUSPENDED]);
    seSuspend(['sub' => (string) $user->id])->assertOk()->assertJsonPath('data.changed', false);
    expect(HopAudit::where('action', 'suspend')->count())->toBe(1)->and(seStatusEvents($user, 'suspended'))->toBe(1);
});

test('an account that holds a role, and the owner by address, are refused with 409', function (string $role) {
    $user = User::factory()->create();
    $role === 'env' ? config(['auth.superadmin_email' => $user->email]) : $user->roles()->create(['role' => $role, 'app_slug' => null]);
    seSuspend(['sub' => (string) $user->id])->assertStatus(409)->assertJson(['ok' => false, 'error' => 'protected_account']);
    expect($user->fresh()->isSuspended())->toBeFalse()->and(HopAudit::count())->toBe(0);
})->with([Role::OWNER, Role::ADMIN, 'support', 'env']);

test('the call needs a signature, an app that may do it, an account and a reason', function () {
    $user = User::factory()->create();
    $this->postJson('/api/hop/accounts/suspend', ['sub' => (string) $user->id, 'reason' => 'x'])->assertStatus(404);
    seSuspend(['sub' => (string) $user->id], 'linkhop', 'a-wrong-secret-that-is-long-enough-1234')->assertStatus(401);
    seApp('notehop', 'notehop-secret-that-is-long-enough-98765');
    seSuspend(['sub' => (string) $user->id], 'notehop', 'notehop-secret-that-is-long-enough-98765')->assertForbidden();
    seSuspend(['sub' => '999999'])->assertNotFound()->assertJsonPath('error', 'unknown_account');
    foreach ([['sub' => ['1']], ['sub' => '1 OR 1'], ['sub' => ''], ['sub' => (string) $user->id, 'reason' => ' ']] as $bad) {
        seSuspend($bad)->assertStatus(422);
    }
    config(['hop.suspend_apps' => []]);
    seSuspend(['sub' => (string) $user->id])->assertForbidden();
    expect($user->fresh()->isSuspended())->toBeFalse();
});

test('an admin who presses Suspend or Reinstate again tells the apps again', function () {
    $admin = User::factory()->create();
    $admin->roles()->create(['role' => Role::ADMIN, 'app_slug' => null]);
    $user = User::factory()->create();
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->saveQuietly();
    $as = fn () => $this->actingAs($admin)->withSession(['2fa_verified' => true]);

    $as()->post(route('admin.users.suspend', $user))->assertSessionHas('status');
    expect(seStatusEvents($user, 'suspended'))->toBe(1);
    $as()->post(route('admin.users.activate', $user));
    $as()->post(route('admin.users.activate', $user));
    expect(seStatusEvents($user, 'active'))->toBe(2);
});

test('so does Imperium', function () {
    $admin = User::factory()->create();
    $admin->roles()->create(['role' => Role::ADMIN, 'app_slug' => null]);
    seApp('imperium', 'imperium-secret-that-is-long-enough-4567', ['admin_client']);
    $user = User::factory()->create();
    foreach (['suspend', 'suspend', 'activate', 'activate'] as $action) {
        seCall('/api/hop/users/'.$user->id.'/actions', ['action' => $action, 'reason' => 'test'], 'imperium', 'imperium-secret-that-is-long-enough-4567', $admin->id.':admin')->assertOk();
    }
    expect(seStatusEvents($user, 'suspended'))->toBe(2)->and(seStatusEvents($user, 'active'))->toBe(2);
});

// ---- lifting it again (POST /api/hop/accounts/activate) ---------------------------------------------------

function seActivate(array $payload, string $app = 'linkhop', string $secret = SE_SECRET, string $actor = '7:rani')
{
    return seCall('/api/hop/accounts/activate', $payload + ['reason' => 'false alarm', 'source' => 'linkhop:finding-restored'], $app, $secret, $actor);
}

test('restoring a finding lifts what the scan did, tells every app and names the admin', function () {
    $user = User::factory()->create();
    seSuspend(['sub' => (string) $user->id])->assertOk();

    seActivate(['sub' => (string) $user->id])->assertOk()->assertExactJson(['ok' => true, 'data' => ['sub' => (string) $user->id, 'status' => 'active', 'changed' => true]]);
    expect($user->fresh()->isSuspended())->toBeFalse()->and(seStatusEvents($user, 'active'))->toBe(1);
    $audit = HopAudit::latest('id')->first();
    expect([$audit->actor, $audit->app_slug, $audit->action, $audit->target_id, $audit->reason, $audit->params])
        ->toBe(['7:rani', 'linkhop', 'activate', (string) $user->id, 'false alarm', ['source' => 'linkhop:finding-restored']]);

    // Sent again: the apps hear it again, nothing else.
    seActivate(['sub' => $user->id])->assertOk()->assertJsonPath('data.changed', false);
    expect(seStatusEvents($user, 'active'))->toBe(2)->and(HopAudit::count())->toBe(2);
    // The scan may find something again, and that one can be lifted too.
    seSuspend(['sub' => (string) $user->id])->assertJsonPath('data.changed', true);
    seActivate(['sub' => (string) $user->id])->assertJsonPath('data.changed', true);
});

test('suspended by a scan and then again by an admin: the app may not lift it', function (string $where) {
    $admin = User::factory()->create();
    $admin->roles()->create(['role' => Role::ADMIN, 'app_slug' => null]);
    $user = User::factory()->create();
    seSuspend(['sub' => (string) $user->id])->assertOk();
    if ($where === 'hub') {
        $this->actingAs($admin)->withSession(['2fa_verified' => true])->post(route('admin.users.suspend', $user))->assertSessionHas('status');
    } else {
        seApp('imperium', 'imperium-secret-that-is-long-enough-4567', ['admin_client']);
        seCall('/api/hop/users/'.$user->id.'/actions', ['action' => 'suspend', 'reason' => 'my decision'], 'imperium', 'imperium-secret-that-is-long-enough-4567', $admin->id.':admin')->assertOk();
    }
    // The scan comes by again; the admin's decision still counts.
    seSuspend(['sub' => (string) $user->id])->assertOk();

    seActivate(['sub' => (string) $user->id])->assertStatus(409)->assertJson(['ok' => false, 'error' => 'suspended_by_admin']);
    expect($user->fresh()->isSuspended())->toBeTrue()->and(seStatusEvents($user, 'active'))->toBe(0);
    // An app on the hub's database that changed the status by itself does not get past the log.
    DB::table('users')->where('id', $user->id)->update(['status' => User::STATUS_ACTIVE]);
    seActivate(['sub' => (string) $user->id])->assertStatus(409);

    // Once an admin reinstated it, a later finding is the app's again.
    $this->actingAs($admin)->withSession(['2fa_verified' => true])->post(route('admin.users.activate', $user));
    seActivate(['sub' => (string) $user->id])->assertOk()->assertJsonPath('data.changed', false);
    seSuspend(['sub' => (string) $user->id])->assertJsonPath('data.changed', true);
    seActivate(['sub' => (string) $user->id])->assertOk()->assertJsonPath('data.changed', true);
})->with(['hub', 'imperium']);

test('a suspension nobody wrote down is not lifted by an app', function () {
    $user = User::factory()->create(['status' => User::STATUS_SUSPENDED]);
    seActivate(['sub' => (string) $user->id])->assertStatus(409)->assertJsonPath('error', 'suspended_by_admin');
    expect($user->fresh()->isSuspended())->toBeTrue();
});

test('lifting needs a signature, an app that may do it, an account and a reason', function () {
    $user = User::factory()->create();
    seSuspend(['sub' => (string) $user->id])->assertOk();
    $this->postJson('/api/hop/accounts/activate', ['sub' => (string) $user->id, 'reason' => 'x'])->assertStatus(404);
    seActivate(['sub' => (string) $user->id], 'linkhop', 'a-wrong-secret-that-is-long-enough-1234')->assertStatus(401);
    seApp('notehop', 'notehop-secret-that-is-long-enough-98765');
    seActivate(['sub' => (string) $user->id], 'notehop', 'notehop-secret-that-is-long-enough-98765')->assertForbidden()->assertJsonPath('error', 'forbidden');
    seActivate(['sub' => '999999'])->assertNotFound()->assertJsonPath('error', 'unknown_account');
    foreach ([['sub' => ['1']], ['sub' => '1 OR 1'], ['sub' => (string) $user->id, 'reason' => ' ']] as $bad) {
        seActivate($bad)->assertStatus(422)->assertJsonPath('error', 'bad_params');
    }
    expect($user->fresh()->isSuspended())->toBeTrue();
});

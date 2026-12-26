<?php

use App\Models\HopApp;
use App\Models\Role;
use App\Models\User;

/** Imperium's "Roles = owner" filter must find the owner named by SUPERADMIN_EMAIL. */
function imperiumGet(string $path)
{
    $secret = 'imperium-secret-that-is-long-enough-1234567890';
    HopApp::query()->firstOrCreate(['slug' => 'imperium'], [
        'name' => 'Imperium', 'url' => 'https://imperium.example.test', 'callback_path' => '/auth/sso/callback',
        'start_path' => '/login', 'status' => 'active', 'secret' => $secret, 'capabilities' => ['admin_client'], 'hidden' => true,
    ]);
    $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $ts = (string) time();
    $nonce = $b64(random_bytes(16));
    $sig = $b64(hash_hmac('sha256', implode('|', ['hop1', 'imperium', $ts, $nonce, 'GET', $path, hash('sha256', '')]), $secret, true));

    return test()->call('GET', $path, [], [], [], [
        'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium', 'HTTP_X_HOP_TIMESTAMP' => $ts,
        'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => '1', 'HTTP_X_HOP_SIGNATURE' => $sig,
    ]);
}

test('role=owner lists the SUPERADMIN_EMAIL owner, who has no roles row', function () {
    $owner = User::factory()->create(['email' => 'Owner@Example.test']);
    User::factory()->create(['email' => 'someone@example.test']);
    config(['auth.superadmin_email' => 'owner@example.test']);

    $res = imperiumGet('/api/hop/users?role=owner')->assertOk()->assertJsonPath('page.total', 1);
    expect($res->json('data.0.sub'))->toBe((string) $owner->id);
    expect($res->json('data.0.roles'))->toContain(Role::OWNER);
});

test('role=owner skips an unverified SUPERADMIN_EMAIL account', function () {
    User::factory()->unverified()->create(['email' => 'owner@example.test']);
    config(['auth.superadmin_email' => 'owner@example.test']);

    imperiumGet('/api/hop/users?role=owner')->assertOk()->assertJsonPath('page.total', 0);
});

test('once an owner role row exists, only role rows count', function () {
    $mailOwner = User::factory()->create(['email' => 'owner@example.test']);
    $realOwner = User::factory()->create();
    $realOwner->roles()->create(['role' => Role::OWNER, 'app_slug' => null]);
    config(['auth.superadmin_email' => $mailOwner->email]);

    $res = imperiumGet('/api/hop/users?role=owner')->assertOk()->assertJsonPath('page.total', 1);
    expect($res->json('data.0.sub'))->toBe((string) $realOwner->id);
});

test('other role filters ignore SUPERADMIN_EMAIL', function () {
    User::factory()->create(['email' => 'owner@example.test']);
    config(['auth.superadmin_email' => 'owner@example.test']);

    imperiumGet('/api/hop/users?role=admin')->assertOk()->assertJsonPath('page.total', 0);
});

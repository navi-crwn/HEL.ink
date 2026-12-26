<?php

use App\Models\Role;
use App\Models\User;
use App\Services\Watchdog;

test('an unverified account with the SUPERADMIN_EMAIL address is not the owner', function () {
    $squatter = User::factory()->unverified()->create(['email' => 'owner@example.test']);
    config(['auth.superadmin_email' => 'owner@example.test']);

    expect($squatter->fresh()->isOwner())->toBeFalse();
    $this->actingAs($squatter)->get('/admin/users')->assertRedirect();
});

test('a verified account with the SUPERADMIN_EMAIL address is the owner until an owner role exists', function () {
    $owner = User::factory()->create(['email' => 'owner@example.test']);
    config(['auth.superadmin_email' => 'owner@example.test']);
    expect($owner->fresh()->isOwner())->toBeTrue();

    $real = User::factory()->create();
    $real->roles()->create(['role' => Role::OWNER, 'app_slug' => null]);
    expect($owner->fresh()->isOwner())->toBeFalse();
    expect($real->fresh()->isOwner())->toBeTrue();
});

test('the password cannot be changed while the second factor is still pending', function () {
    $user = User::factory()->create([
        'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'),
        'two_factor_recovery_codes' => encrypt(json_encode(['AAAAAAAAAA'])),
        'two_factor_confirmed_at' => now(),
    ]);
    $hash = $user->password;

    $this->actingAs($user)
        ->put('/password', ['current_password' => 'password', 'password' => 'N3w-long-passphrase!', 'password_confirmation' => 'N3w-long-passphrase!'])
        ->assertRedirect(route('two-factor.show'));
    expect($user->fresh()->password)->toBe($hash);
    $this->actingAs($user)->get('/confirm-password')->assertRedirect(route('two-factor.show'));
});

test('the public status error is a short kind without hosts, ports or URLs', function () {
    expect(Watchdog::errorKind('cURL error 7: Failed to connect to 10.0.0.5 port 8002 after 0 ms: Connection refused for http://10.0.0.5:8002/up'))->toBe('refused');
    expect(Watchdog::errorKind('cURL error 28: Operation timed out after 8001 milliseconds for https://link.example/up'))->toBe('timeout');
    expect(Watchdog::errorKind('cURL error 6: Could not resolve host: link.internal'))->toBe('dns');
    expect(Watchdog::errorKind('cURL error 60: SSL certificate problem'))->toBe('tls');
    expect(Watchdog::errorKind('something else at 192.168.1.1'))->toBe('unreachable');
});

test('an admin who is not the owner cannot suspend, reinstate or delete another admin', function () {
    $admin = User::factory()->admin()->create();
    $other = User::factory()->admin()->create();
    $this->actingAs($admin)->withSession(['2fa_verified' => true]);

    $this->post(route('admin.users.suspend', $other))->assertSessionHasErrors('user');
    expect($other->fresh()->status)->toBe(User::STATUS_ACTIVE);
    $this->delete(route('admin.users.destroy', $other))->assertSessionHasErrors('user');
    expect(User::find($other->id))->not->toBeNull();

    $other->forceFill(['status' => User::STATUS_SUSPENDED])->save();
    $this->post(route('admin.users.activate', $other))->assertSessionHasErrors('user');
    expect($other->fresh()->status)->toBe(User::STATUS_SUSPENDED);
});

test('the owner can still suspend an admin', function () {
    $owner = User::factory()->owner()->create();
    $admin = User::factory()->admin()->create();
    $this->actingAs($owner)->withSession(['2fa_verified' => true]);

    $this->post(route('admin.users.suspend', $admin))->assertSessionHasNoErrors();
    expect($admin->fresh()->status)->toBe(User::STATUS_SUSPENDED);
});

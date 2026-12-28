<?php

use App\Models\Announcement;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\LocalDate;
use Illuminate\Support\Carbon;

test('the zone of the browser is saved once, and a zone the person chose stays', function () {
    $user = User::factory()->create(['timezone' => null]);
    $version = $user->profile_version;
    $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true]);
    $this->get('/dashboard')->assertOk()->assertSee('<meta name="hop-timezone-save" content="/settings/timezone">', false);

    $this->putJson('/settings/timezone', ['timezone' => 'Nowhere/City', 'detected' => true])->assertNoContent();
    expect($user->refresh()->timezone)->toBeNull();
    $this->putJson('/settings/timezone', ['timezone' => 'Asia/Jakarta', 'detected' => true])->assertNoContent();
    expect($user->refresh()->timezone)->toBe('Asia/Jakarta')->and($user->profile_version)->toBe($version);
    $this->get('/dashboard')->assertOk()->assertDontSee('hop-timezone-save');

    $this->put('/settings/timezone', ['timezone' => 'Europe/Berlin'])->assertRedirect(route('settings').'#account')->assertSessionHasNoErrors();
    $this->putJson('/settings/timezone', ['timezone' => 'Asia/Jakarta', 'detected' => true])->assertNoContent();
    expect($user->refresh()->timezone)->toBe('Europe/Berlin');
    $this->put('/settings/timezone', ['timezone' => ['x']])->assertSessionHasErrors('timezone');
    $this->get('/settings')->assertOk()->assertSee('<option value="Europe/Berlin" selected>', false);
});

test('an unknown zone in the account counts as none, also on the pages of an admin', function () {
    $owner = User::factory()->owner()->create(['timezone' => 'Nowhere/City', 'last_login_at' => now()]);
    $this->withoutVite()->actingAs($owner)->withSession(['2fa_verified' => true]);
    foreach (['/dashboard', '/settings', '/admin/users', '/admin/users/'.User::factory()->create()->id, '/admin/announcements'] as $page) {
        $this->get($page)->assertOk()->assertSee('hop-timezone-save');
    }
    $this->putJson('/settings/timezone', ['timezone' => 'asia/calcutta', 'detected' => true])->assertNoContent();
    expect($owner->refresh()->timezone)->toBe('Asia/Calcutta')->and(LocalDate::zones('Asia/Calcutta')['Asia/Calcutta'])->toBe('Asia/Calcutta (UTC+05:30)');
});

test('a permanent superadmin can set the zone too, though the rest of the account is read-only', function () {
    config(['auth.superadmin_email' => 'root@example.test']);
    $root = User::factory()->owner()->create(['email' => 'root@example.test', 'timezone' => null]);
    expect($root->isSuperAdmin())->toBeTrue();
    $this->withoutVite()->actingAs($root)->withSession(['2fa_verified' => true])->get('/settings')->assertOk()->assertSee('name="timezone"', false);
    $this->put('/settings/timezone', ['timezone' => 'Asia/Jakarta'])->assertSessionHasNoErrors();
    expect($root->refresh()->timezone)->toBe('Asia/Jakarta');
});

test('the times of an announcement are in the zone the form named, also before one is saved', function () {
    Carbon::setTestNow('2026-12-28 12:00:00');
    $owner = User::factory()->owner()->create(['timezone' => null]);
    $this->withoutVite()->actingAs($owner)->withSession(['2fa_verified' => true]);
    $this->get('/admin/announcements')->assertOk()->assertSee('name="timezone" value="UTC" data-browser-zone', false)->assertSee('UTC (UTC+00:00)');
    $this->post('/admin/announcements', ['title' => 'Maintenance', 'body' => 'x', 'level' => 'info', 'published_at' => '2026-12-29T09:00', 'timezone' => 'Asia/Jakarta'])->assertSessionHasNoErrors();
    expect(Announcement::firstOrFail()->published_at->toIso8601String())->toBe('2026-12-29T02:00:00+00:00')
        ->and($owner->refresh()->timezone)->toBe('Asia/Jakarta');
});

test('a day is the day of the reader: announcements and API keys', function () {
    Announcement::create(['title' => 'Late news', 'body' => 'x', 'level' => 'info', 'published_at' => '2026-12-01 20:00:00']);
    $this->withoutVite()->get('/announcements')->assertOk()->assertSee('Dec 1, 2026');
    $user = User::factory()->create(['timezone' => 'Asia/Jakarta']);
    ApiToken::generate($user->id, 'laptop')['model']->forceFill(['created_at' => '2026-12-02 20:00:00'])->save();
    $this->actingAs($user)->withSession(['2fa_verified' => true])->get('/announcements')->assertOk()->assertSee('Dec 2, 2026');
    $this->get('/announcements/'.Announcement::firstOrFail()->id)->assertOk()->assertSee('Dec 2, 2026');
    $this->get('/settings')->assertOk()->assertSee('Created Dec 3, 2026');
});

<?php

use App\Models\ServiceCheck;
use App\Models\User;
use App\Services\Watchdog;

/* When the checks stop, the last result must not go on as "operational". */

beforeEach(function () {
    foreach (['biohop', 'pixelhop', 'notehop', 'filehop', 'payhop'] as $slug) {
        config()->set("hop.apps.$slug.enabled", false);
    }
    config()->set('hop.apps.linkhop.url', 'https://link.example.com');
    $this->check = fn (int $seconds, bool $ok) => ServiceCheck::create(['app_slug' => 'linkhop', 'kind' => 'health', 'ok' => $ok, 'latency_ms' => 87, 'error' => $ok ? null : 'timeout', 'checked_at' => now()->subSeconds($seconds)]);
    $this->owner = User::factory()->create(['email_verified_at' => now()]);
    $this->owner->roles()->create(['role' => 'owner']);
});

test('a result of the last minutes counts', function () {
    ($this->check)(240, true);
    expect(app(Watchdog::class)->summary()['linkhop'])->toMatchArray(['ok' => true, 'latency_ms' => 87]);
    $this->withoutVite()->get('/status')->assertOk()->assertDontSee('not checked');
});

test('an older result, good or bad, is "not checked" everywhere it is shown', function (bool $ok) {
    ($this->check)(20 * 60, $ok);

    $this->getJson('/status.json')->assertOk()->assertJsonPath('apps.linkhop.ok', null);
    $this->withoutVite()->get('/status')->assertOk()->assertSee('not checked, last check 20 minutes ago')->assertDontSee('operational')->assertDontSee('87 ms');
    $this->withoutVite()->get('/apps/linkhop')->assertDontSee('Status: Online');
    $this->withoutVite()->actingAs($this->owner)->withSession(['2fa_verified' => true])->get(route('dashboard'))->assertOk()
        ->assertSee('App checks are not running.')->assertSee('Not checked');
    $this->withoutVite()->actingAs($this->owner)->withSession(['2fa_verified' => true])->get(route('admin.apps'))->assertOk()
        ->assertSee('not checked, last check 20 minutes ago');
})->with(['was up' => true, 'was down' => false]);

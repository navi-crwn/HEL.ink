<?php

use App\Jobs\PurgeAppAccount;
use App\Jobs\SendHopEvent;
use App\Models\HopApp;
use App\Models\UndeliveredEvent;
use App\Models\User;
use App\Services\UserDeletion;
use App\Support\EventRegistry;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/*
 * A deletion, a suspension or a revoked key that an app did not accept is kept and sent again every day until that same
 * event is accepted or the app is deleted from the hub. Until then the owner and the admins see it.
 */

beforeEach(function () {
    config()->set('hop.sso_secret', str_repeat('k', 40));
    $this->answer = 500;
    Http::fake(fn () => Http::response(['ok' => true], $this->answer));
    $this->payhop = HopApp::factory()->payhop()->create();
});

/** The last try of a job failed for good. */
function gaveUp(object $job): void
{
    try {
        $job->handle();
    } catch (Throwable $e) {
        $job->failed($e);
    }
}

function warningsFor(string $slug): array
{
    return array_values(array_filter(EventRegistry::warnings(), fn ($l) => str_starts_with($l, $slug.':')));
}

/** What Laravel leaves in failed_jobs. */
function failedJobRow(object $job, int $daysAgo): void
{
    DB::table('failed_jobs')->insert([
        'uuid' => (string) Str::uuid(), 'connection' => 'database', 'queue' => 'default', 'exception' => 'x', 'failed_at' => now()->subDays($daysAgo),
        'payload' => json_encode(['displayName' => $job::class, 'data' => ['commandName' => $job::class, 'command' => serialize($job)]]),
    ]);
}

test('an undelivered deletion stays outstanding when a later event arrives, and goes when it is accepted itself', function () {
    gaveUp(new SendHopEvent($this->payhop->id, 'account.deleted', ['sub' => '77', 'hop_id' => '77', 'email' => 'rani@example.com'], 'del-1', '2026-12-01T10:00:00+00:00'));
    expect(json_encode(UndeliveredEvent::sole()->toArray()))->not->toContain('rani@example.com');

    $this->answer = 200;
    (new SendHopEvent($this->payhop->id, 'session.revoked', ['sub' => '5'], 'other', now()->toIso8601String()))->handle();
    expect(warningsFor('payhop'))->toHaveCount(1)->and(warningsFor('payhop')[0])->toContain('account.deleted')->toContain('every day')->not->toContain('77');

    $this->answer = 503;
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::sole()->tries)->toBe(1)->and(warningsFor('payhop'))->toHaveCount(1);

    $this->answer = 200;
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(0)->and(warningsFor('payhop'))->toBe([]);
    $sent = json_decode(Http::recorded()->last()[0]->body(), true);
    expect($sent)->toMatchArray(['id' => 'del-1', 'type' => 'account.deleted', 'at' => '2026-12-01T10:00:00+00:00'])->and($sent['data']['sub'])->toBe('77');
});

test('a revoked key is kept the same way, a profile change is not', function () {
    $u = User::factory()->create();
    gaveUp(new SendHopEvent($this->payhop->id, 'api_tokens.revoked', ['sub' => '5'], 'key-1', now()->toIso8601String()));
    gaveUp(new SendHopEvent($this->payhop->id, 'profile.updated', ['sub' => (string) $u->id], 'p-1', now()->toIso8601String()));

    expect(UndeliveredEvent::pluck('type')->all())->toBe(['api_tokens.revoked'])
        ->and(warningsFor('payhop')[0])->toContain('2 account event(s)');
});

test('a late status or profile event carries the account as it is now, with the time of the try', function () {
    $this->answer = 200;
    $u = User::factory()->create(['name' => 'Old name']);
    $status = new SendHopEvent($this->payhop->id, 'account.status', ['sub' => (string) $u->id, 'hop_id' => (string) $u->id, 'status' => 'suspended'], 'st-1', '2026-12-01T10:00:00+00:00');
    $profile = new SendHopEvent($this->payhop->id, 'profile.updated', $u->hopProfile(), 'pr-1', '2026-12-01T10:00:00+00:00');
    $u->forceFill(['name' => 'New name'])->saveQuietly();
    $this->travelTo('2026-12-02 08:00:00');

    $status->handle();
    $profile->handle();

    $bodies = Http::recorded()->map(fn ($r) => json_decode($r[0]->body(), true))->values();
    expect($bodies)->toHaveCount(2)
        ->and($bodies[0]['data'])->toBe(['sub' => (string) $u->id, 'hop_id' => (string) $u->id, 'status' => 'active'])
        ->and($bodies[1]['data']['name'])->toBe('New name')
        ->and(array_keys($bodies[1]['data']))->toBe(array_keys($u->hopProfile()));
    foreach ($bodies as $body) {
        expect(strtotime($body['at']))->toBe(now()->getTimestamp());
    }
});

test('a status or profile event for an account deleted since is not sent', function () {
    foreach (['account.status', 'profile.updated'] as $type) {
        (new SendHopEvent($this->payhop->id, $type, ['sub' => '999999', 'status' => 'active'], $type, now()->toIso8601String()))->handle();
    }
    Http::assertNothingSent();
});

test('a deletion is outstanding for an app that is off, not configured or without events, and is sent once it can be', function (array $state) {
    Queue::fake();
    $this->payhop->update($state);
    $u = User::factory()->create();
    $u->delete();

    Queue::assertNotPushed(SendHopEvent::class);
    expect(warningsFor('payhop'))->not->toBeEmpty()
        ->and(collect(EventRegistry::problems())->firstWhere('problem', 'waiting'))->toMatchArray(['slug' => 'payhop', 'count' => 1, 'type' => 'account.deleted']);
    $this->answer = 200;
    $this->artisan('hop:events-retry')->assertSuccessful();
    Http::assertNothingSent();
    expect(UndeliveredEvent::count())->toBe(1);

    $this->payhop->update(['status' => 'active', 'secret' => str_repeat('s', 40), 'capabilities' => ['events']]);
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(0);
    Http::assertSent(fn ($r) => str_ends_with($r->url(), '/hop/events') && json_decode($r->body(), true)['data']['sub'] === (string) $u->id);
})->with([
    'switched off' => [['status' => 'off']],
    'no secret' => [['secret' => 'short']],
    'no events' => [['capabilities' => ['admin_api']]],
]);

test('an app switched off after the event was queued keeps the deletion', function () {
    $job = new SendHopEvent($this->payhop->id, 'account.deleted', ['sub' => '7'], 'del-7', now()->toIso8601String());
    $this->payhop->update(['capabilities' => []]);
    $job->handle();
    expect(UndeliveredEvent::sole()->event_id)->toBe('del-7');
});

test('the hidden control centre, which keeps nothing of a member, is not waited for', function () {
    HopApp::factory()->imperium()->create();
    Queue::fake();
    User::factory()->create()->delete();
    expect(UndeliveredEvent::where('app_slug', 'imperium')->exists())->toBeFalse();
});

test('an app deleted from the hub is not outstanding any more, nor one whose data the owner removed by hand', function () {
    $file = HopApp::factory()->filehop()->create();
    foreach ([$this->payhop, $file] as $app) {
        gaveUp(new SendHopEvent($app->id, 'account.deleted', ['sub' => '7'], 'del-7', now()->toIso8601String()));
    }
    $this->payhop->delete();
    expect(UndeliveredEvent::pluck('app_slug')->all())->toBe(['filehop'])->and(warningsFor('payhop'))->not->toContain('account.deleted');

    $this->artisan('hop:events-retry', ['--forget' => 'filehop'])->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(0);
});

test('the clean-up call to LinkHop and BioHop is kept, repeated with the same files and dropped with the app', function () {
    config()->set('hop.apps.linkhop.url', 'https://link.example.com');
    $files = ['qr_codes' => ['qrcodes/a.svg'], 'bio_uploads' => []];
    gaveUp(new PurgeAppAccount('linkhop', 42, $files));
    gaveUp(new PurgeAppAccount('linkhop', 42, $files));
    expect(UndeliveredEvent::sole()->type)->toBe('account.purge')->and(warningsFor('linkhop'))->not->toBeEmpty();

    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(1);
    $this->answer = 200;
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(0);
    $last = Http::recorded()->last()[0];
    expect($last->method())->toBe('DELETE')->and($last->url())->toBe('https://link.example.com/internal/accounts/42')->and(json_decode($last->body(), true))->toBe($files);

    (new PurgeAppAccount('linkhop', 43, $files))->keep();
    HopApp::where('slug', 'linkhop')->delete();
    config()->set('hop.apps.linkhop.enabled', false);
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(0);
});

test('deleting an account while LinkHop has no secret leaves its clean-up outstanding', function () {
    Queue::fake();
    config()->set('hop.sso_secret', null);
    config()->set('hop.apps.linkhop.secret', null);
    config()->set('hop.apps.linkhop.url', 'https://link.example.com');
    app(UserDeletion::class)->delete($u = User::factory()->create());
    $row = UndeliveredEvent::where('app_slug', 'linkhop')->sole();
    expect($row->type)->toBe('account.purge')->and($row->data['user_id'])->toBe($u->id);
});

test('one app that refuses does not keep another from getting its events', function () {
    $file = HopApp::factory()->filehop()->create();
    foreach (range(1, 5) as $i) {
        UndeliveredEvent::keep('payhop', 'account.deleted', "p{$i}", '', ['sub' => (string) $i]);
    }
    UndeliveredEvent::keep('filehop', 'account.deleted', 'f1', '', ['sub' => '1']);
    Http::swap(new Factory);
    Http::fake(['pay.example.com/*' => Http::response('no', 500), 'file.example.com/*' => Http::response(['ok' => true])]);

    $this->artisan('hop:events-retry')->assertSuccessful();
    Http::assertSentCount(4);   // three tries for PayHop, then it is left alone until the next day
    expect(UndeliveredEvent::where('app_slug', 'filehop')->exists())->toBeFalse()
        ->and(UndeliveredEvent::where('tries', 1)->pluck('event_id')->all())->toBe(['p1', 'p2', 'p3']);

    $this->artisan('hop:events-retry')->assertSuccessful();   // the next day starts with those that were not tried
    expect(UndeliveredEvent::where('tries', 1)->count())->toBe(4)->and(UndeliveredEvent::whereIn('event_id', ['p4', 'p5'])->pluck('tries')->all())->toBe([1, 1]);
});

test('deletions that failed before are taken over from failed_jobs, other old rows are deleted after 30 days', function () {
    failedJobRow(new SendHopEvent($this->payhop->id, 'account.deleted', ['sub' => '7', 'email' => 'rani@example.com'], 'del-7', now()->toIso8601String()), 90);
    failedJobRow(new PurgeAppAccount('linkhop', 8, ['qr_codes' => []]), 2);
    failedJobRow(new SendHopEvent($this->payhop->id, 'session.revoked', ['sub' => '7'], 's', now()->toIso8601String()), 31);
    failedJobRow(new SendHopEvent($this->payhop->id, 'session.revoked', ['sub' => '7'], 's', now()->toIso8601String()), 29);
    $broken = ['connection' => 'database', 'queue' => 'default', 'exception' => 'x', 'failed_at' => now()->subDays(90)];
    DB::table('failed_jobs')->insert($broken + ['uuid' => 'other', 'payload' => json_encode(['displayName' => 'App\\Jobs\\RecordClick', 'data' => ['command' => '203.0.113.9']])]);
    DB::table('failed_jobs')->insert($broken + ['uuid' => 'unreadable', 'payload' => json_encode(['displayName' => SendHopEvent::class, 'data' => ['command' => 'cut off']])]);

    $this->artisan('hop:prune-logs')->assertSuccessful();

    expect(UndeliveredEvent::orderBy('id')->pluck('event_id')->all())->toBe(['del-7', 'purge-8'])
        ->and(DB::table('failed_jobs')->where('uuid', 'other')->exists())->toBeFalse()
        ->and(DB::table('failed_jobs')->where('uuid', 'unreadable')->exists())->toBeTrue()   // may be a deletion: never thrown away
        ->and(DB::table('failed_jobs')->count())->toBe(2);
});

test('the admin sees what waits and what is sent again', function () {
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->roles()->create(['role' => 'owner']);
    gaveUp(new SendHopEvent($this->payhop->id, 'account.deleted', ['sub' => '7'], 'del-7', now()->toIso8601String()));
    HopApp::factory()->filehop()->create(['status' => 'off']);
    UndeliveredEvent::keep('filehop', 'account.deleted', 'del-8', '', ['sub' => '8']);
    $this->withoutVite()->actingAs($admin)->withSession(['2fa_verified' => true])->get(route('admin.users.index'))->assertOk()
        ->assertSee('PayHop missed 1 account change (an account deletion', false)
        ->assertSee('are sent again every day until PayHop accepts them.')
        ->assertSee('Account changes that wait for FileHop: 1 (last: an account deletion');
});

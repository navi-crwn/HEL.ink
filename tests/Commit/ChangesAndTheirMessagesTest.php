<?php

use App\Jobs\PurgeAppAccount;
use App\Jobs\SendHopEvent;
use App\Models\ApiToken;
use App\Models\FeedbackReport;
use App\Models\HopApp;
use App\Models\HopAudit;
use App\Models\UndeliveredEvent;
use App\Models\User;
use App\Models\UsernameHistory;
use App\Services\ApiKeys;
use App\Services\Suspension;
use App\Services\UserDeletion;
use Illuminate\Database\DatabaseTransactionsManager;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Testing\Fakes\QueueFake;

/*
 * A deletion, a suspension or a revoked key, and what the apps are told about it, are saved together or not at all, with
 * every kind of queue. These tests really commit (no surrounding transaction), so they stand outside tests/Feature.
 */

const CM_IMPERIUM = 'imperium-secret-that-is-long-enough-1234';

beforeEach(function () {
    Storage::fake('public');
    Storage::fake('local');
    config()->set('hop.sso_secret', str_repeat('k', 40));
    config()->set('hop.apps.linkhop.url', 'https://link.example.test');
    config()->set('hop.apps.biohop.url', 'https://bio.example.test');
    HopApp::factory()->payhop()->create();
    HopApp::factory()->imperium(CM_IMPERIUM)->create();
    $this->answer = 200;
    $this->sent = [];
    Http::preventStrayRequests();
    Http::fake(function ($request) {
        $this->sent[] = $request->method() === 'DELETE' ? 'purge '.parse_url($request->url(), PHP_URL_HOST) : json_decode($request->body(), true)['type'];

        return Http::response(['ok' => true], $this->answer);
    });
    // The tables of LinkHop and BioHop in the shared database, as far as a deletion touches them.
    Schema::create('links', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
        $table->string('slug')->unique();
        $table->string('qr_code_path')->nullable();
    });
    Schema::create('bio_pages', function (Blueprint $table) {
        $table->id();
        $table->foreignId('user_id')->constrained()->cascadeOnDelete();
        $table->string('avatar_url')->nullable();
    });
    Schema::create('retired_slugs', function (Blueprint $table) {
        $table->id();
        $table->string('slug')->unique();
        $table->timestamp('retired_at')->nullable();
        $table->timestamp('reusable_after')->nullable();
        $table->unsignedBigInteger('user_id')->nullable();
        $table->boolean('guest')->default(true);
    });
});

afterEach(function () {
    foreach (['links', 'bio_pages', 'retired_slugs'] as $table) {
        Schema::dropIfExists($table);
    }
});

/** The queue drivers that differ in what a rollback does to a job: run at once, same database, another database, elsewhere (redis, SQS). */
function cmQueue(string $kind): void
{
    if ($kind === 'elsewhere') {
        Queue::fake();

        return;
    }
    if ($kind === 'other database') {
        config()->set('database.connections.queue_db', ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => '', 'foreign_key_constraints' => true]);
        Schema::connection('queue_db')->create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
        config()->set('queue.connections.database.connection', 'queue_db');
    }
    config()->set('queue.default', $kind === 'sync' ? 'sync' : 'database');
}

/** Jobs that left, whichever queue is in use. */
function cmJobs(): int
{
    if (Queue::getFacadeRoot() instanceof QueueFake) {
        return Queue::pushed(SendHopEvent::class, fn ($j) => in_array($j->type, UndeliveredEvent::KEPT, true))->count() + Queue::pushed(PurgeAppAccount::class)->count();
    }

    return DB::connection(config('queue.connections.database.connection'))->table('jobs')->count();
}

/** An account with something in every place a deletion touches. */
function cmAccount(array $state = []): User
{
    $user = User::factory()->create($state + ['avatar_path' => 'avatars/me.jpg', 'username' => 'rani', 'created_at' => now()->subYear()]);
    Storage::disk('public')->put('avatars/me.jpg', 'x');
    Storage::disk('public')->put('qrcodes/MyLink.png', 'x');
    Storage::disk('local')->put('feedback/shot.jpg', 'x');
    FeedbackReport::create(['kind' => 'idea', 'status' => 'new', 'app' => 'hub', 'message' => 'hello', 'user_id' => $user->id, 'screenshot_path' => 'feedback/shot.jpg']);
    ApiToken::generate($user->id, 'key');
    DB::table('links')->insert(['user_id' => $user->id, 'slug' => 'MyLink', 'qr_code_path' => 'qrcodes/MyLink.png']);
    DB::table('bio_pages')->insert(['user_id' => $user->id, 'avatar_url' => 'bio-images/me.jpg']);

    return $user;
}

/** Everything that says whether the account is as it was. */
function cmState(User $user): array
{
    return [
        'user' => (array) DB::table('users')->find($user->id), 'keys' => DB::table('api_tokens')->where('user_id', $user->id)->count(),
        'links' => DB::table('links')->where('user_id', $user->id)->count(), 'pages' => DB::table('bio_pages')->count(), 'held links' => DB::table('retired_slugs')->count(),
        'names' => UsernameHistory::count(), 'reports' => FeedbackReport::count(), 'rows' => UndeliveredEvent::count(), 'audits' => HopAudit::count(),
        'files' => [Storage::disk('public')->exists('avatars/me.jpg'), Storage::disk('public')->exists('qrcodes/MyLink.png'), Storage::disk('local')->exists('feedback/shot.jpg')],
    ];
}

/** The commit of the transaction in which $when is true fails. */
function cmFailCommit(callable $when): void
{
    Event::listen(TransactionCommitting::class, function () use ($when) {
        throw_if($when(), new RuntimeException('forced: the commit failed'));
    });
}

/** The process stops after the database has saved the change and before anything is sent. */
function cmCrashAfterCommit(callable $when): void
{
    $manager = new class extends DatabaseTransactionsManager
    {
        public ?Closure $when = null;

        public function commit($connection, $levelBeingCommitted, $newTransactionLevel)
        {
            if ($newTransactionLevel === 0 && ($this->when)()) {
                $this->rollback($connection, 0);   // the callbacks die with the process
                throw new RuntimeException('forced: stopped right after the commit');
            }

            return parent::commit($connection, $levelBeingCommitted, $newTransactionLevel);
        }
    };
    $manager->when = $when(...);
    app()->instance('db.transactions', $manager);
    DB::connection()->setTransactionManager($manager);
}

function cmImperium(User $actor, User $target, string $action)
{
    $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $path = "/api/hop/users/{$target->id}/actions";
    [$body, $ts, $nonce] = [json_encode(['action' => $action, 'reason' => 'test']), (string) time(), $b64(random_bytes(16))];
    $sig = $b64(hash_hmac('sha256', implode('|', ['hop1', 'imperium', $ts, $nonce, 'POST', $path, hash('sha256', $body)]), CM_IMPERIUM, true));

    return test()->call('POST', $path, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => 'imperium',
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => $actor->id.':owner', 'HTTP_X_HOP_SIGNATURE' => $sig], $body);
}

/** Deletes the account the way each caller does. Nothing else in the hub deletes accounts: unverified ones are not cleaned up by themselves. */
function cmDelete(string $from, User $user)
{
    $owner = User::where('email', 'owner@example.com')->first() ?? User::factory()->owner()->create(['email' => 'owner@example.com', 'username' => 'theowner']);

    return match ($from) {
        'settings' => test()->actingAs($user)->withSession(['2fa_verified' => true])->delete('/profile', ['password' => 'password']),
        'hub admin', 'hub admin, unverified account' => test()->actingAs($owner)->withSession(['2fa_verified' => true])->delete(route('admin.users.destroy', $user)),
        'imperium' => cmImperium($owner, $user, 'delete'),
    };
}

dataset('queues', ['sync', 'same database', 'other database', 'elsewhere']);
dataset('callers', ['settings', 'hub admin', 'hub admin, unverified account', 'imperium']);

test('a deletion whose commit fails changes nothing and tells nobody', function (string $from, string $queue) {
    cmQueue($queue);
    $user = cmAccount(str_contains($from, 'unverified') ? ['email_verified_at' => null] : []);
    $before = cmState($user);
    $fail = true;
    $reached = false;
    cmFailCommit(function () use (&$fail, &$reached, $user) {
        return $fail && DB::table('users')->where('id', $user->id)->doesntExist() && $reached = true;
    });

    $response = cmDelete($from, $user);
    expect($reached)->toBeTrue();
    match ($from) {
        'settings' => $response->assertRedirect(route('settings').'#account')->assertSessionHasErrors('delete'),
        'imperium' => $response->assertStatus(500),
        default => $response->assertRedirect()->assertSessionHasErrors('user'),
    };
    if ($from === 'settings') {
        $this->assertAuthenticatedAs($user);
    }
    expect(cmState($user))->toEqual($before)->and($this->sent)->toBe([])->and(cmJobs())->toBe(0)
        ->and(DB::connection()->getPdo()->inTransaction())->toBeFalse();

    // Neither the next transaction of this process nor the retry brings it back.
    $fail = false;
    DB::transaction(fn () => DB::table('users')->where('id', $user->id)->update(['name' => 'Still here']));
    $this->travel(1)->days();
    $this->artisan('hop:events-retry', ['--untried' => true])->assertSuccessful();
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect($this->sent)->toBe([])->and(cmJobs())->toBe(0)->and(User::find($user->id)?->name)->toBe('Still here');

    // And the same press works once the database does.
    $this->travelBack();
    cmDelete($from, $user->fresh());
    expect(User::find($user->id))->toBeNull();
})->with('callers')->with('queues');

test('a commit the database itself refuses is handled the same way', function () {
    if (DB::getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Uses a deferred foreign key, which SQLite checks at the commit.');
    }
    $user = cmAccount();
    $before = cmState($user);
    Schema::create('cm_child', fn (Blueprint $table) => $table->foreignId('user_id')->constrained());
    User::deleted(function () {
        DB::statement('PRAGMA defer_foreign_keys = ON');
        DB::table('cm_child')->insert(['user_id' => 999999]);
    });

    expect(fn () => app(UserDeletion::class)->delete($user))->toThrow(PDOException::class);
    expect(cmState($user))->toEqual($before)->and($this->sent)->toBe([])->and($user->exists)->toBeTrue();
    DB::transaction(fn () => DB::table('users')->where('id', $user->id)->update(['name' => 'Still here']));
    expect($this->sent)->toBe([])->and(User::find($user->id)->name)->toBe('Still here');
    Schema::drop('cm_child');
});

test('a deletion that is saved reaches everybody although the process stopped before sending', function (string $from, string $queue) {
    cmQueue($queue);
    $user = cmAccount(str_contains($from, 'unverified') ? ['email_verified_at' => null] : []);
    $crash = true;
    cmCrashAfterCommit(function () use (&$crash, $user) {
        return $crash && DB::table('users')->where('id', $user->id)->doesntExist();
    });
    cmDelete($from, $user);
    $crash = false;
    expect(User::find($user->id))->toBeNull()->and($this->sent)->toBe([])->and(cmJobs())->toBe(0);
    expect(UndeliveredEvent::orderBy('id')->get()->map(fn ($r) => $r->app_slug.' '.$r->type)->all())
        ->toEqualCanonicalizing(['-hub account.files', 'linkhop account.purge', 'biohop account.purge', 'payhop account.deleted', 'payhop api_tokens.revoked']);
    expect(json_encode(UndeliveredEvent::all()))->not->toContain($user->email);
    expect(DB::table('retired_slugs')->where('slug', 'mylink')->whereNull('user_id')->where('guest', false)->exists())->toBeTrue();

    $this->artisan('hop:events-retry', ['--untried' => true])->assertSuccessful();
    expect($this->sent)->toBe([]);   // too early: the request may still be busy sending it
    $this->travel(11)->minutes();
    $this->artisan('hop:events-retry', ['--untried' => true])->assertSuccessful();
    expect($this->sent)->toEqualCanonicalizing(['purge link.example.test', 'purge bio.example.test', 'account.deleted', 'api_tokens.revoked'])
        ->and(UndeliveredEvent::count())->toBe(0)
        ->and(Storage::disk('public')->allFiles())->toBe([])->and(Storage::disk('local')->allFiles())->toBe([]);

    $this->artisan('hop:events-retry')->assertSuccessful();
    expect($this->sent)->toHaveCount(4);
})->with('callers')->with('queues');

test('a deletion that goes well is sent once, and a job that comes late sends nothing', function (string $queue) {
    cmQueue($queue);
    $user = cmAccount();
    app(UserDeletion::class)->delete($user);
    expect(UndeliveredEvent::outstanding()->count())->toBe(0);   // no warning while the queue is at work
    if ($queue === 'elsewhere') {
        expect($this->sent)->toBe(['purge link.example.test', 'purge bio.example.test']);
        $jobs = Queue::pushed(SendHopEvent::class);
        $jobs->each->handle();
        $jobs->each->handle();
    } elseif ($queue !== 'sync') {
        // The worker stops above 128 MB, and this process holds the whole test run.
        $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 2048])->assertSuccessful();
    }
    expect($this->sent)->toEqualCanonicalizing(['purge link.example.test', 'purge bio.example.test', 'account.deleted', 'api_tokens.revoked'])
        ->and(UndeliveredEvent::count())->toBe(0)->and(Storage::disk('public')->allFiles())->toBe([])->and(Storage::disk('local')->allFiles())->toBe([]);
    $this->travel(2)->days();
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect($this->sent)->toHaveCount(4);
})->with('queues');

test('no app is asked anything before the rows are gone', function () {
    $user = cmAccount();
    $seen = [];
    Http::swap(new Factory);
    Http::fake(function () use ($user, &$seen) {
        $seen[] = [User::whereKey($user->id)->exists(), DB::transactionLevel()];

        return Http::response(['ok' => true]);
    });
    app(UserDeletion::class)->delete($user);
    expect($seen)->toBe([[false, 0], [false, 0], [false, 0], [false, 0]]);
});

test('an app that is down keeps its row, quiet while the queue tries and shown after that', function (string $queue) {
    cmQueue($queue);
    $this->answer = 503;
    $user = cmAccount();
    app(UserDeletion::class)->delete($user);
    expect(User::find($user->id))->toBeNull()->and(UndeliveredEvent::where('type', '!=', UndeliveredEvent::FILES)->count())->toBe(4);
    expect(UndeliveredEvent::outstanding()->count())->toBe($queue === 'sync' ? 4 : 0);   // sync has no later tries
    $this->travel(18)->hours();   // the queue was emptied, or its worker never ran
    expect(UndeliveredEvent::outstanding()->count())->toBe(4);
    $this->answer = 200;
    $this->artisan('hop:events-retry')->assertSuccessful();
    expect(UndeliveredEvent::count())->toBe(0);
})->with('queues');

test('no message about a deletion leaves while the account exists, whatever is in the queue', function () {
    $user = cmAccount();
    $app = HopApp::where('slug', 'payhop')->first();
    (new SendHopEvent($app->id, 'account.deleted', ['sub' => (string) $user->id], 'old', now()->toIso8601String()))->handle();
    (new PurgeAppAccount('linkhop', $user->id, []))->handle();
    (new SendHopEvent($app->id, 'account.deleted', ['sub' => (string) $user->id], 'undone', now()->toIso8601String(), true))->handle();
    expect($this->sent)->toBe([]);
});

/* The same promise for a suspension, a reinstatement and revoked keys. */

function cmChange(string $change, User $user): void
{
    $owner = User::where('email', 'owner@example.com')->first() ?? User::factory()->owner()->create(['email' => 'owner@example.com', 'username' => 'theowner']);
    match ($change) {
        'suspend' => test()->actingAs($owner)->withSession(['2fa_verified' => true])->post(route('admin.users.suspend', $user)),
        'suspend from imperium' => cmImperium($owner, $user, 'suspend'),
        'reinstate' => rescue(fn () => Suspension::activate($user), report: false),
        'revoke all keys' => rescue(fn () => ApiKeys::revokeAll($user), report: false),
        'revoke one key' => rescue(fn () => ApiKeys::revoke(ApiToken::where('user_id', $user->id)->first()), report: false),
        'reset with keys' => test()->post('/reset-password', ['token' => Password::createToken($user), 'email' => $user->email, 'password' => 'Brand-new-pass-1', 'password_confirmation' => 'Brand-new-pass-1', 'end_api_keys' => '1']),
    };
}

dataset('changes', [
    'suspend' => ['suspend', ['account.status', 'api_tokens.revoked']],
    'suspend from imperium' => ['suspend from imperium', ['account.status', 'api_tokens.revoked']],
    'reinstate' => ['reinstate', ['account.status']],
    'revoke all keys' => ['revoke all keys', ['api_tokens.revoked']],
    'revoke one key' => ['revoke one key', ['api_tokens.revoked']],
    'reset with keys' => ['reset with keys', ['api_tokens.revoked']],
]);

test('another change whose commit fails tells nobody', function (string $change, array $types, string $queue) {
    cmQueue($queue);
    $user = cmAccount($change === 'reinstate' ? ['status' => 'suspended'] : []);
    $before = Arr::except(cmState($user), 'audits');
    $fail = true;
    $reached = false;
    cmFailCommit(function () use (&$fail, &$reached) {
        return $fail && UndeliveredEvent::count() > 0 && $reached = true;
    });
    cmChange($change, $user);
    $fail = false;
    expect($reached)->toBeTrue();
    if (DB::connection()->getPdo()->inTransaction()) {
        DB::connection()->getPdo()->rollBack();   // the request ends here, and the database drops what was not saved
    }
    expect(Arr::except(cmState($user), 'audits'))->toEqual($before)->and(array_intersect($this->sent, UndeliveredEvent::KEPT))->toBe([])->and(cmJobs())->toBe(0);
    DB::transaction(fn () => DB::table('users')->where('id', $user->id)->update(['name' => 'Still here']));
    expect(array_intersect($this->sent, UndeliveredEvent::KEPT))->toBe([])->and(cmJobs())->toBe(0);
})->with('changes')->with('queues');

test('another change that is saved reaches the apps although the process stopped before sending', function (string $change, array $types, string $queue) {
    cmQueue($queue);
    $user = cmAccount($change === 'reinstate' ? ['status' => 'suspended'] : []);
    $crash = true;
    cmCrashAfterCommit(function () use (&$crash) {
        return $crash && UndeliveredEvent::count() > 0;
    });
    cmChange($change, $user);
    $crash = false;
    expect(array_intersect($this->sent, UndeliveredEvent::KEPT))->toBe([])->and(cmJobs())->toBe(0)
        ->and(UndeliveredEvent::pluck('type')->all())->toEqualCanonicalizing($types);
    $this->travel(11)->minutes();
    $this->artisan('hop:events-retry', ['--untried' => true])->assertSuccessful();
    expect(array_values(array_intersect($this->sent, UndeliveredEvent::KEPT)))->toEqualCanonicalizing($types)->and(UndeliveredEvent::count())->toBe(0);
})->with('changes')->with('queues');

test('a job that was queued before an update still works after it', function () {
    $app = HopApp::where('slug', 'payhop')->first();
    $old = [
        serialize(new SendHopEvent($app->id, 'account.deleted', ['sub' => '77'], 'before', now()->toIso8601String())),
        serialize(new PurgeAppAccount('linkhop', 77, [])),
    ];
    foreach ($old as $payload) {
        // The jobs of the version before had no such property.
        $payload = preg_replace_callback('/^O:(\d+):"([^"]+)":(\d+):/', fn ($m) => "O:{$m[1]}:\"{$m[2]}\":".($m[3] - 1).':', str_replace('s:6:"hasRow";b:0;', '', $payload));
        expect($payload)->not->toContain('hasRow');
        unserialize($payload)->handle();
    }
    expect($this->sent)->toBe(['account.deleted', 'purge link.example.test']);
});

<?php

use App\Jobs\QueueHeartbeat;
use App\Jobs\SendHopEvent;
use App\Models\HopApp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/*
| The hub, LinkHop and BioHop share one jobs table. With one queue name a worker took the jobs of the other apps, could not
| read them and put them back, so a suspension reached the apps minutes late or not at all.
*/

beforeEach(fn () => config(['queue.default' => 'database']));

/** A row of the old shared queue, as another app or another worker left it. */
function sharedJob(string $class, string $command, ?int $reservedAt = null): int
{
    return DB::table('jobs')->insertGetId(['queue' => 'default', 'attempts' => 0, 'reserved_at' => $reservedAt, 'available_at' => time(), 'created_at' => time(),
        'payload' => json_encode(['uuid' => 'x', 'displayName' => $class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call', 'data' => ['commandName' => $class, 'command' => $command]])]);
}

test('jobs go to the queue of the hub', function () {
    QueueHeartbeat::dispatch();
    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['hub'])
        ->and((include config_path('queue.php'))['connections']['redis']['queue'])->toBe('hub');
});

test('what waits in the old shared queue is taken over, and the jobs of the other apps stay where they are', function () {
    Http::fake(['*' => Http::response(['ok' => true])]);
    $app = HopApp::create(['slug' => 'filehop', 'name' => 'FileHop', 'url' => 'https://filehop.example.test', 'enabled' => true, 'secret' => 'a-secret-that-is-long-enough-123456', 'capabilities' => ['events']]);
    SendHopEvent::dispatch($app->id, 'user.status', ['sub' => '5', 'status' => 'suspended'], 'event-id-1', now()->toIso8601String())->onQueue('default');
    $theirs = [sharedJob('App\\Jobs\\LogLinkClick', 'O:21:"App\\Jobs\\LogLinkClick":0:{}'), sharedJob('Broken', '')];
    $held = sharedJob(QueueHeartbeat::class, serialize(new QueueHeartbeat), time());
    $left = sharedJob(QueueHeartbeat::class, serialize(new QueueHeartbeat), time() - 3600);

    $this->artisan('queue:claim')->expectsOutputToContain('Moved 2 waiting jobs from the queue default to hub.')->assertSuccessful();
    expect(DB::table('jobs')->where('queue', 'default')->pluck('id')->all())->toBe([...$theirs, $held])
        ->and(DB::table('jobs')->find($left)->reserved_at)->toBeNull();
    $this->artisan('queue:claim')->expectsOutputToContain('Moved 0 waiting jobs')->assertSuccessful();

    $this->artisan('queue:work', ['--stop-when-empty' => true, '--sleep' => 0, '--memory' => 2048])->assertSuccessful();
    Http::assertSentCount(1);
    expect(DB::table('jobs')->pluck('id')->all())->toBe([...$theirs, $held])->and(DB::table('failed_jobs')->count())->toBe(0);
});

test('with the old queue name in .env there is nothing to move', function () {
    config(['queue.connections.database.queue' => 'default']);
    QueueHeartbeat::dispatch();
    $this->artisan('queue:claim')->expectsOutputToContain('Nothing to move')->assertSuccessful();
    expect(DB::table('jobs')->pluck('queue')->all())->toBe(['default']);
});

test('the installer and the updater give the hub its own queue', function () {
    expect(file_get_contents(base_path('.env.example')))->toContain("\nDB_QUEUE=hub\n")
        ->and(file_get_contents(base_path('install.sh')))->toContain('set_env .env DB_QUEUE hub')->not->toContain('--queue=')
        ->and(file_get_contents(base_path('update.sh')))->toContain('set_env .env DB_QUEUE hub')->toContain('artisan queue:claim');
});

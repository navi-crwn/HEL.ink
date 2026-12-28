<?php

use Hop\Auth\ApiLimits;
use Hop\Auth\Models\ApiToken;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;

/*
| Requests that arrive together, as real processes on a cache they share. The
| `file` store is the hard case: its increment is a read and a write.
*/

/** @return int how many of the tries were allowed, over all processes */
function allowedInParallel(string $store, string $directory, array $env = [], int $processes = 8, int $tries = 12): int
{
    $start = microtime(true) + 1.5;
    $running = [];
    foreach (range(1, $processes) as $ignored) {
        $running[] = $process = new Process([PHP_BINARY, __DIR__.'/../fixtures/take-allowance.php', base_path(), $store, $directory, (string) $start, (string) $tries], env: $env);
        $process->setTimeout(60)->start();
    }
    $allowed = 0;
    foreach ($running as $process) {
        $process->wait();
        expect($process->getOutput())->toMatch('/^\d+$/', $process->getErrorOutput());
        $allowed += (int) $process->getOutput();
    }

    return $allowed;
}

beforeEach(function () {
    $this->dir = sys_get_temp_dir().'/hop-auth-parallel-'.bin2hex(random_bytes(6));
    File::ensureDirectoryExists($this->dir);
});

afterEach(fn () => File::deleteDirectory($this->dir));

test('parallel requests cannot pass the limit together on the file cache store', function () {
    // 96 tries at once, 30 writes a minute.
    expect(allowedInParallel('file', $this->dir))->toBe(30);
});

// SQLite refuses a transaction while another one writes, so this one needs the database the apps run on:
// HOP_TEST_MYSQL_HOST with an empty database "hop_test", user "root" and no password.
test('parallel requests cannot pass the limit together on the database cache store', function () {
    $host = (string) getenv('HOP_TEST_MYSQL_HOST');
    $db = new PDO("mysql:host={$host};dbname=hop_test", 'root', '');
    $db->exec('DROP TABLE IF EXISTS cache, cache_locks');
    $db->exec('CREATE TABLE cache (`key` varchar(255) primary key, value mediumtext not null, expiration int not null)');
    $db->exec('CREATE TABLE cache_locks (`key` varchar(255) primary key, owner varchar(255) not null, expiration int not null)');
    expect(allowedInParallel('database', $this->dir, ['DB_CONNECTION' => 'mysql', 'DB_HOST' => $host, 'DB_DATABASE' => 'hop_test', 'DB_USERNAME' => 'root', 'DB_PASSWORD' => '']))->toBe(30);
})->skip(! getenv('HOP_TEST_MYSQL_HOST'), 'HOP_TEST_MYSQL_HOST is not set');

test('a request is counted without the lock when it cannot be had', function () {
    $token = (new ApiToken)->forceFill(['id' => 1, 'user_id' => 1, 'rate_limit' => 100]);
    $lock = Cache::lock('hop:api:'.config('hop.current', config('hop-auth.app')).':1:lock', 60);
    expect($lock->get())->toBeTrue();
    $started = microtime(true);
    $usage = ApiLimits::take($token, false);
    expect($usage->allowed)->toBeTrue()->and($usage->remaining)->toBe(59)
        ->and(microtime(true) - $started)->toBeGreaterThan(2.5)->toBeLessThan(5.0);
    $lock->release();
    expect(ApiLimits::take($token, false)->remaining)->toBe(58);
    // The lock is free again after each request.
    expect(Cache::lock('hop:api:'.config('hop.current', config('hop-auth.app')).':1:lock', 1)->get())->toBeTrue();
});

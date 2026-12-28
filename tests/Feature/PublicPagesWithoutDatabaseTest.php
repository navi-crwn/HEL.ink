<?php

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

// As .env.example ships it: sessions and cache in the database, and then a database that cannot be reached.
function databaseGone(): void
{
    config([
        'database.connections.gone' => ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 1, 'database' => 'x', 'username' => 'x', 'password' => 'x', 'charset' => 'utf8mb4', 'collation' => 'utf8mb4_unicode_ci', 'prefix' => ''],
        'database.default' => 'gone', 'session.driver' => 'database', 'cache.default' => 'database',
        'cache.stores.database.connection' => null, 'session.connection' => null,
    ]);
    app('session')->forgetDrivers();
    Cache::purge('database');
}

function databaseBack(string $default): void
{
    DB::purge('gone');
    config(['database.default' => $default, 'session.driver' => 'array', 'cache.default' => 'array']);
}

test('the public pages answer while the database is down', function (string $page) {
    $default = config('database.default');
    databaseGone();
    try {
        $response = $this->withoutVite()->get($page);
    } finally {
        databaseBack($default);
    }
    $response->assertOk();
    expect($response->headers->getCookies())->toBe([]);
})->with(['/', '/status', '/status.json', '/help', '/plans', '/privacy', '/terms', '/changelog', '/security', '/about', '/contact', '/faq', '/products', '/how-it-works', '/open-source', '/signup', '/sitemap.xml', '/robots.txt', '/stats/uptime.json']);

test('a signed-in browser keeps its cookies while the database is down', function () {
    $recaller = auth()->guard('web')->getRecallerName();
    $user = User::factory()->create();
    $default = config('database.default');
    databaseGone();
    try {
        $response = $this->withoutVite()->withCookies([config('session.cookie') => str_repeat('a', 40), $recaller => $user->id.'|token|hash'])->get('/status?lang=de');
    } finally {
        databaseBack($default);
    }
    $response->assertOk();
    expect(collect($response->headers->getCookies())->map->getName()->all())->toBe(['hop_lang']);
});

test('with a database nothing changes: the page has its session', function () {
    $this->withoutVite()->get('/status')->assertOk()->assertCookie(config('session.cookie'));
});

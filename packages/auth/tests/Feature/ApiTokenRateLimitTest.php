<?php

use App\Models\User;
use Hop\Auth\ApiLimits;
use Hop\Auth\Models\ApiToken;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

/*
| The limits belong to the account: every key a person has draws from one
| allowance per app, a key an app made for itself has its own, and refused
| keys are counted per address without touching a valid key.
*/

beforeEach(function () {
    Cache::flush();
    $this->travelTo(now()->startOfSecond());
    withServiceColumn();
    Route::middleware('hop.token')->match(['GET', 'POST', 'DELETE'], '/_test/rate', fn () => response()->json(['ok' => true]));
    Route::middleware('hop.token:link:write,link:delete')->get('/_test/scoped', fn () => response()->json(['ok' => true]));
    Route::middleware('hop.token')->get('/_test/missing', fn () => abort(404));
});

/** The column comes from a hub migration; the package is also tested against a hub that does not have it yet. */
function withServiceColumn(): void
{
    if (! Schema::hasColumn('api_tokens', 'service')) {
        Schema::table('api_tokens', fn (Blueprint $t) => $t->string('service', 32)->nullable());
    }
}

function withoutServiceColumn(): void
{
    // An index on the column has to go first, or SQLite refuses to drop it.
    foreach (Schema::getIndexes('api_tokens') as $index) {
        if (in_array('service', $index['columns'], true)) {
            Schema::table('api_tokens', fn (Blueprint $t) => $t->dropIndex($index['name']));
        }
    }
    Schema::table('api_tokens', fn (Blueprint $t) => $t->dropColumn('service'));
}

function apiKey(User $user, int $limit = ApiLimits::NO_OWN_LIMIT, ?array $scopes = null, ?string $service = null, ?DateTimeInterface $expires = null): array
{
    return ['Authorization' => 'Bearer '.ApiToken::generate($user->id, 'key', $limit, $expires, $scopes, $service)['plain_token']];
}

/** Sends $times requests and returns the statuses with how often each came back. */
function statuses($test, array $headers, int $times, string $method = 'GET', string $uri = '/_test/rate'): array
{
    $out = [];
    foreach (range(1, $times) as $ignored) {
        $status = $test->withHeaders($headers)->json($method, $uri)->status();
        $out[$status] = ($out[$status] ?? 0) + 1;
    }

    return $out;
}

test('an account may make 60 requests a minute, and a second key adds nothing', function () {
    $user = User::factory()->create();
    [$a, $b] = [apiKey($user), apiKey($user)];
    expect(statuses($this, $a, 40))->toBe([200 => 40])
        ->and(statuses($this, $b, 21))->toBe([200 => 20, 429 => 1])
        ->and(statuses($this, $a, 1))->toBe([429 => 1])
        ->and(statuses($this, apiKey(User::factory()->create()), 1))->toBe([200 => 1]);
    $this->travel(61)->seconds();
    expect(statuses($this, $a, 1))->toBe([200 => 1]);
});

test('an account may make 600 requests an hour, and the answer says how long to wait', function () {
    config(['hop-auth.api.per_minute' => 1000, 'hop-auth.api.per_hour' => 3]);
    $key = apiKey(User::factory()->create());
    $this->withHeaders($key)->getJson('/_test/rate')->assertOk();
    $this->travel(600)->seconds();
    expect(statuses($this, $key, 2))->toBe([200 => 2]);

    $res = $this->withHeaders($key)->getJson('/_test/rate')->assertStatus(429)
        ->assertExactJson(['success' => false, 'error' => 'Rate Limit Exceeded', 'message' => 'Rate limit of 3 requests per hour exceeded', 'retry_after' => 3000]);
    expect($res->headers->get('Retry-After'))->toBe('3000')
        ->and($res->headers->get('RateLimit-Remaining'))->toBe('0')
        ->and($res->headers->get('RateLimit-Reset'))->toBe('3000');
    $this->travel(3001)->seconds();
    $this->withHeaders($key)->getJson('/_test/rate')->assertOk();
});

test('writes have a smaller allowance of their own and reads go on after it is used up', function () {
    $key = apiKey(User::factory()->create());
    expect(statuses($this, $key, 20, 'POST'))->toBe([200 => 20])
        ->and(statuses($this, $key, 11, 'DELETE'))->toBe([200 => 10, 429 => 1]);
    $this->withHeaders($key)->postJson('/_test/rate')->assertStatus(429)->assertJsonPath('message', 'Rate limit of 30 writes per minute exceeded');
    expect(statuses($this, $key, 31))->toBe([200 => 30, 429 => 1]);
});

test('a refused request uses up nothing, so the hour is still there when the minute is over', function () {
    config(['hop-auth.api.per_minute' => 2, 'hop-auth.api.per_hour' => 4]);
    $key = apiKey(User::factory()->create());
    expect(statuses($this, $key, 20))->toBe([200 => 2, 429 => 18]);
    $this->travel(61)->seconds();
    expect(statuses($this, $key, 3))->toBe([200 => 2, 429 => 1]);
});

test('a request that fits the minute but not the hour waits for the hour', function () {
    config(['hop-auth.api.per_minute' => 2, 'hop-auth.api.per_hour' => 2]);
    $key = apiKey(User::factory()->create());
    statuses($this, $key, 2);
    expect($this->withHeaders($key)->getJson('/_test/rate')->assertStatus(429)->json('retry_after'))->toBe(3600);
});

test('every answer to a valid key says what is left in the window closest to its end', function () {
    config(['hop-auth.api.per_minute' => 5, 'hop-auth.api.per_hour' => 50, 'hop-auth.api.writes_per_minute' => 2]);
    $key = apiKey(User::factory()->create());
    $res = $this->withHeaders($key)->getJson('/_test/rate')->assertOk();
    expect($res->headers->get('RateLimit-Limit'))->toBe('5')
        ->and($res->headers->get('RateLimit-Remaining'))->toBe('4')
        ->and($res->headers->get('RateLimit-Reset'))->toBe('60')
        ->and($res->headers->get('X-RateLimit-Limit'))->toBe('5')
        ->and($res->headers->get('X-RateLimit-Remaining'))->toBe('4')
        ->and($res->headers->get('X-RateLimit-Reset'))->toBe((string) (now()->getTimestamp() + 60))
        ->and($res->headers->has('Retry-After'))->toBeFalse();

    $write = $this->withHeaders($key)->postJson('/_test/rate')->assertOk();
    expect($write->headers->get('RateLimit-Limit'))->toBe('2')->and($write->headers->get('RateLimit-Remaining'))->toBe('1');
    // An answer that is an error of the app itself carries them too.
    expect($this->withHeaders($key)->getJson('/_test/missing')->assertNotFound()->headers->get('RateLimit-Remaining'))->toBe('2');
});

test('a key with a limit of its own is held to it, and 100 is the old default that means none', function () {
    $user = User::factory()->create();
    $capped = apiKey($user, 2);
    expect(statuses($this, $capped, 3))->toBe([200 => 2, 429 => 1]);
    $this->withHeaders($capped)->getJson('/_test/rate')->assertJsonPath('message', 'Rate limit of 2 requests per hour for this key exceeded');
    expect(statuses($this, apiKey($user), 1))->toBe([200 => 1]);

    config(['hop-auth.api.per_minute' => 1000]);
    foreach ([100, 0, 5000] as $limit) {
        expect(statuses($this, apiKey(User::factory()->create(), $limit), 110))->toBe([200 => 110]);
    }
    expect(ApiLimits::ownLimit(new ApiToken(['rate_limit' => null])))->toBeNull()
        ->and(ApiLimits::ownLimit(new ApiToken(['rate_limit' => -3])))->toBeNull()
        ->and(ApiLimits::ownLimit(new ApiToken(['rate_limit' => 300])))->toBe(300);
});

test('a limit that is missing or not above zero falls back to the default', function () {
    config(['hop-auth.api' => ['per_minute' => 0, 'per_hour' => -1]]);
    expect(ApiLimits::account())->toBe(['per_minute' => 60, 'per_hour' => 600, 'writes_per_minute' => 30, 'writes_per_hour' => 300])
        ->and(ApiLimits::get('max_keys'))->toBe(10);
});

test('a key an app made for itself does not share the person’s allowance', function () {
    config(['hop-auth.api.per_minute' => 2]);
    $user = User::factory()->create();
    [$own, $service] = [apiKey($user), apiKey($user, service: 'biohop')];
    expect(statuses($this, $own, 3))->toBe([200 => 2, 429 => 1])
        ->and(statuses($this, $service, 3))->toBe([200 => 2, 429 => 1]);
});

test('each app counts by itself, also in a cache they share', function () {
    config(['hop-auth.api.per_minute' => 1, 'hop.current' => 'linkhop']);
    $key = apiKey(User::factory()->create());
    expect(statuses($this, $key, 2))->toBe([200 => 1, 429 => 1]);
    config(['hop.current' => 'biohop']);
    expect(statuses($this, $key, 1))->toBe([200 => 1]);
});

test('a refused key is counted per address, and a valid key from there still works', function () {
    $user = User::factory()->create();
    $bad = ['Authorization' => 'Bearer hlk_nope'];
    expect(statuses($this, $bad, 10))->toBe([401 => 10])
        ->and(statuses($this, ['Authorization' => ''], 10))->toBe([401 => 10])
        ->and(statuses($this, apiKey($user, expires: now()->subDay()), 11))->toBe([401 => 10, 429 => 1]);
    $res = $this->withHeaders($bad)->getJson('/_test/rate')->assertStatus(429)->assertJsonPath('success', false)->assertJsonPath('error', 'Rate Limit Exceeded');
    expect($res->json('retry_after'))->toBe(60)->and($res->headers->get('Retry-After'))->toBe('60');

    $this->withHeaders(apiKey($user))->getJson('/_test/rate')->assertOk();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.9'])->withHeaders($bad)->getJson('/_test/rate')->assertUnauthorized();
});

test('a 401 or a 403 does not use up the allowance', function () {
    config(['hop-auth.api.per_minute' => 1]);
    $user = User::factory()->create();
    $key = apiKey($user, scopes: ['link:read']);
    $refused = $this->withHeaders($key)->getJson('/_test/scoped')->assertForbidden()->assertJsonPath('message', 'This token does not have the link:write or link:delete scope');
    expect($refused->headers->get('RateLimit-Remaining'))->toBe('1');
    $user->forceFill(['status' => 'suspended'])->save();
    $this->withHeaders($key)->getJson('/_test/rate')->assertForbidden()->assertJsonPath('message', 'Account suspended');
    $user->forceFill(['status' => 'active'])->save();
    $this->withHeaders($key)->getJson('/_test/rate')->assertOk();
});

test('a route may take any one of several scopes', function () {
    $user = User::factory()->create();
    foreach ([['link:write'], ['link:delete'], ['link:*'], null] as $scopes) {
        $this->withHeaders(apiKey($user, scopes: $scopes))->getJson('/_test/scoped')->assertOk();
    }
});

test('pixel:write covers uploading, and PixelHop needs a pixel scope by name', function () {
    $key = fn (?array $scopes) => new ApiToken(['scopes' => $scopes]);
    expect($key(['pixel:write'])->can('pixel:upload'))->toBeTrue()
        ->and($key(['pixel:upload'])->can('pixel:upload'))->toBeTrue()
        ->and($key(['pixel:upload'])->can('pixel:write'))->toBeFalse()
        ->and($key(['pixel:write'])->can('pixel:read'))->toBeFalse()
        ->and($key(['pixel:*'])->can('pixel:upload'))->toBeTrue()
        ->and(array_keys(ApiToken::SCOPES))->toContain('pixel:upload');
    foreach ([null, [], ['*'], ['link:*']] as $scopes) {
        expect($key($scopes)->can('link:create'))->toBeTrue()->and($key($scopes)->can('pixel:upload'))->toBeFalse();
    }
});

test('only keys that work and that a person made count towards the most an account may have', function () {
    $user = User::factory()->create();
    apiKey($user);
    apiKey($user, expires: now()->addDay());
    apiKey($user, expires: now()->subDay());
    apiKey($user, service: 'biohop');
    apiKey(User::factory()->create());
    expect(ApiToken::activeKeys($user->id)->count())->toBe(2);
});

test('everything works while the service column is missing', function () {
    withoutServiceColumn();
    $user = User::factory()->create();
    $made = ApiToken::generate($user->id, 'BioHop', 300, null, ['link:create'], 'biohop');
    expect($made['model']->fresh()->serviceName())->toBeNull()
        ->and(ApiToken::activeKeys($user->id)->count())->toBe(1);
    $this->withHeaders(['Authorization' => 'Bearer '.$made['plain_token']])->getJson('/_test/rate')->assertOk();
});

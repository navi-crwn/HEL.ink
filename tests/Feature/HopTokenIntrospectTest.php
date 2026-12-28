<?php

use App\Jobs\SendHopEvent;
use App\Models\ApiToken;
use App\Models\HopApp;
use App\Models\User;
use App\Support\HopSignature;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Testing\TestResponse;

/*
| POST /api/hop/tokens/introspect: an app with its own database asks the hub
| whether a key works there. It sends the SHA-256 of the key.
*/

const PIXEL_SECRET = 'pixelhop-secret-that-is-long-enough-12345';

beforeEach(function () {
    Cache::flush();
    HopApp::factory()->pixelhop(PIXEL_SECRET)->create();
});

function signedCall($test, string $path, array|string $body, string $app = 'pixelhop', string $secret = PIXEL_SECRET, string $actor = 'system'): TestResponse
{
    $raw = is_string($body) ? $body : json_encode($body);
    $ts = (string) time();
    $nonce = HopSignature::b64(random_bytes(16));
    $sig = HopSignature::b64(hash_hmac('sha256', HopSignature::stringToSign($app, $ts, $nonce, 'POST', $path, $raw), $secret, true));

    return $test->call('POST', $path, [], [], [], [
        'HTTP_X_HOP_APP' => $app, 'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_ACTOR' => $actor,
        'HTTP_X_HOP_SIGNATURE' => $sig, 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
    ], $raw);
}

function introspect($test, string $plain, string $app = 'pixelhop', string $secret = PIXEL_SECRET): TestResponse
{
    return signedCall($test, '/api/hop/tokens/introspect', ['token_hash' => hash('sha256', $plain)], $app, $secret);
}

test('a working key comes back with its scopes for the asking app, its account and the limits', function () {
    $user = User::factory()->create(['email' => 'ayu@example.com', 'username' => 'ayu']);
    $made = ApiToken::generate($user->id, 'ShareX', 100, now()->addDays(30)->startOfSecond(), ['link:create', 'pixel:upload']);
    $res = introspect($this, $made['plain_token'])->assertOk()
        ->assertJsonPath('active', true)
        ->assertJsonPath('token', ['id' => (string) $made['model']->id, 'name' => 'ShareX', 'scopes' => ['pixel:upload'],
            'expires_at' => $made['model']->fresh()->expires_at->toIso8601String(), 'service' => null])
        ->assertJsonPath('limits', ['per_minute' => 60, 'per_hour' => 600, 'writes_per_minute' => 30, 'writes_per_hour' => 300, 'key_per_hour' => null]);
    // The account has the fields of the hop profile and the ticket.
    expect($res->json('account'))->toMatchArray(['sub' => (string) $user->id, 'hop_id' => (string) $user->id, 'username' => 'ayu', 'email' => 'ayu@example.com', 'admin' => false, 'mfa' => false, 'verified' => true])
        ->and(array_keys($res->json('account')))->toEqualCanonicalizing([...array_keys($user->hopProfile(false)), 'admin'])
        ->and($res->getContent())->not->toContain($made['model']->token)
        ->and($res->headers->get('Cache-Control'))->toContain('no-store')
        ->and($made['model']->fresh()->last_used_at)->not->toBeNull();
});

test('a key with a limit of its own and a wildcard', function () {
    $made = ApiToken::generate(User::factory()->create()->id, 'x', 40, null, ['pixel:*']);
    introspect($this, $made['plain_token'])->assertJsonPath('token.scopes', ['pixel:*'])->assertJsonPath('limits.key_per_hour', 40);
});

test('a key that does not work there says why, and is not marked as used', function () {
    $user = User::factory()->create();
    $key = fn (?array $scopes, $expires = null) => ApiToken::generate($user->id, 'x', 100, $expires, $scopes);
    introspect($this, 'hlk_nothing')->assertOk()->assertExactJson(['active' => false, 'reason' => 'unknown']);
    introspect($this, $key(['pixel:write'], now()->subMinute())['plain_token'])->assertExactJson(['active' => false, 'reason' => 'expired']);
    // A key from before scopes existed, or one for LinkHop, is not a PixelHop key.
    foreach ([null, [], ['*'], ['link:*'], ['pixelx:write']] as $scopes) {
        $made = $key($scopes);
        introspect($this, $made['plain_token'])->assertExactJson(['active' => false, 'reason' => 'scope']);
        expect($made['model']->fresh()->last_used_at)->toBeNull();
    }
    $made = $key(['pixel:write']);
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->saveQuietly();
    introspect($this, $made['plain_token'])->assertExactJson(['active' => false, 'reason' => 'suspended']);
});

test('an app without an API learns nothing about a key', function () {
    HopApp::factory()->notehop('notehop-secret-that-is-long-enough-12345')->create();
    $made = ApiToken::generate(User::factory()->create()->id, 'x', scopes: ['pixel:write', 'link:read']);
    introspect($this, $made['plain_token'], 'notehop', 'notehop-secret-that-is-long-enough-12345')->assertExactJson(['active' => false, 'reason' => 'scope']);
});

test('only a signed request with a hash is answered', function () {
    $this->postJson('/api/hop/tokens/introspect', ['token_hash' => hash('sha256', 'x')])->assertNotFound()->assertJsonPath('error', 'not_configured');
    introspect($this, 'x', secret: 'some-other-secret-that-is-long-enough-1234')->assertUnauthorized();
    foreach ([[], ['token_hash' => 'hlk_plain'], ['token_hash' => ['x']], ['token_hash' => strtoupper(hash('sha256', 'x'))], ['token_hash' => hash('sha256', 'x').'0'], '', '[]'] as $body) {
        signedCall($this, '/api/hop/tokens/introspect', $body)->assertStatus(422)->assertJsonPath('error', 'bad_request');
    }
});

test('each app may ask 600 times a minute, counted apart from the other apps', function () {
    HopApp::factory()->notehop('notehop-secret-that-is-long-enough-12345')->create();
    foreach (range(1, 600) as $i) {
        RateLimiter::hit('hop-introspect:pixelhop', 60);
    }
    $res = introspect($this, 'x')->assertStatus(429)->assertJsonPath('error', 'rate_limited');
    expect($res->headers->get('Retry-After'))->toBe((string) $res->json('retry_after'));
    introspect($this, 'x', 'notehop', 'notehop-secret-that-is-long-enough-12345')->assertOk();
});

test('Imperium ends keys through the hub: the apps hear of it, and the key no longer works', function (string $action) {
    Queue::fake();
    HopApp::factory()->imperium('imperium-secret-that-is-long-enough-1234')->create();
    HopApp::where('slug', 'pixelhop')->update(['capabilities' => json_encode(['events'])]);
    $owner = User::factory()->owner()->create();
    $user = User::factory()->create();
    $made = ApiToken::generate($user->id, 'x', scopes: ['pixel:write']);
    introspect($this, $made['plain_token'])->assertJsonPath('active', true);
    signedCall($this, "/api/hop/users/{$user->id}/actions", ['action' => $action, 'reason' => 'test'], 'imperium', 'imperium-secret-that-is-long-enough-1234', $owner->id.':owner')->assertOk();
    $sent = Queue::pushed(SendHopEvent::class, fn ($job) => $job->type === 'api_tokens.revoked');
    expect($sent)->toHaveCount(1)
        ->and($sent->first()->data)->toBe(['sub' => (string) $user->id, 'hop_id' => (string) $user->id, 'token_hashes' => []]);
    introspect($this, $made['plain_token'])->assertExactJson(['active' => false, 'reason' => 'unknown']);
})->with(['revoke_tokens', 'suspend', 'delete']);

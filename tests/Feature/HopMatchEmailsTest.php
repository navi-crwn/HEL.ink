<?php

use App\Models\HopApp;
use App\Models\User;
use Illuminate\Support\Facades\RateLimiter;

/** POST /api/apps/{app}/match-emails: which local accounts of a joining app already have a verified HOP ID. */
function matchEmails(array $body, string $app = 'pixelhop', string $signer = 'pixelhop', string $secret = 'pixelhop-secret-that-is-long-enough-1234567')
{
    $path = '/api/apps/'.$app.'/match-emails';
    $json = json_encode($body);
    $b64 = fn (string $s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $ts = (string) time();
    $nonce = $b64(random_bytes(16));
    $sig = $b64(hash_hmac('sha256', implode('|', ['hop1', $signer, $ts, $nonce, 'POST', $path, hash('sha256', $json)]), $secret, true));

    return test()->call('POST', $path, [], [], [], [
        'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json', 'HTTP_X_HOP_APP' => $signer,
        'HTTP_X_HOP_TIMESTAMP' => $ts, 'HTTP_X_HOP_NONCE' => $nonce, 'HTTP_X_HOP_SIGNATURE' => $sig,
    ], $json);
}

beforeEach(function () {
    foreach (['pixelhop' => 'pixelhop-secret-that-is-long-enough-1234567', 'notehop' => 'notehop-secret-that-is-long-enough-12345678'] as $slug => $secret) {
        HopApp::create(['slug' => $slug, 'name' => ucfirst($slug), 'url' => 'https://'.$slug.'.example.test',
            'callback_path' => '/auth/sso/callback', 'start_path' => '/login', 'status' => 'active', 'secret' => $secret]);
    }
    RateLimiter::clear('hop-match-emails:pixelhop');
});

test('only verified accounts are matched, and nothing else about them is returned', function () {
    User::factory()->create(['email' => 'Rani@Example.test', 'name' => 'Rani']);
    User::factory()->unverified()->create(['email' => 'budi@example.test']);

    $res = matchEmails(['emails' => ['rani@example.test', 'BUDI@example.test', 'nobody@example.test', 'rani@example.test', 'not-an-email']])
        ->assertOk()
        ->assertExactJson(['ok' => true, 'data' => [
            'matched' => ['rani@example.test'],
            'missing' => ['budi@example.test', 'nobody@example.test'],
            'count' => ['sent' => 3, 'matched' => 1, 'missing' => 2],
        ]]);
    expect($res->getContent())->not->toContain('Rani"');
});

test('an unsigned request or one signed by another app is refused', function () {
    $this->postJson('/api/apps/pixelhop/match-emails', ['emails' => ['a@example.test']])->assertNotFound();
    matchEmails(['emails' => ['a@example.test']], 'pixelhop', 'notehop', 'notehop-secret-that-is-long-enough-12345678')
        ->assertNotFound()->assertJsonPath('error', 'not_configured');
    matchEmails(['emails' => ['a@example.test']], 'pixelhop', 'pixelhop', 'wrong-secret-that-is-long-enough-000000000')
        ->assertUnauthorized();
});

test('the list must hold 1 to 500 addresses', function () {
    matchEmails(['emails' => []])->assertStatus(422)->assertJsonPath('error', 'bad_params');
    matchEmails(['emails' => 'a@example.test'])->assertStatus(422);
    matchEmails(['emails' => array_map(fn ($i) => "u$i@example.test", range(1, 501))])->assertStatus(422);
});

test('an app may ask ten times a minute', function () {
    for ($i = 0; $i < 10; $i++) {
        matchEmails(['emails' => ['a@example.test']])->assertOk();
    }
    matchEmails(['emails' => ['a@example.test']])->assertStatus(429)->assertJsonPath('error', 'too_many_requests');
});

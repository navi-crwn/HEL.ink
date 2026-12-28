<?php

use App\Jobs\SendHopEvent;
use App\Models\ApiToken;
use App\Models\HopApp;
use App\Models\User;
use App\Services\UserDeletion;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/*
| Making keys (the most an account may have, new keys an hour, expiry), the list
| that updates itself, the word to the apps when a key stops working, and the
| migration that marks the keys BioHop made.
*/

beforeEach(fn () => Cache::flush());

function makeKey($test, User $user, array $form = [])
{
    return (fn () => $this->withoutVite())->call($test)->actingAs($user)->withSession(['2fa_verified' => true])
        ->postJson('/api-tokens', $form + ['name' => 'CLI', 'scopes' => ['link:create'], 'in_page' => '1']);
}

function keysFor(User $user, int $count, array $more = []): void
{
    foreach (range(1, $count) as $i) {
        ApiToken::generate($user->id, "key {$i}", ...$more + ['scopes' => ['link:read']]);
    }
}

function listeningApp(): HopApp
{
    return HopApp::factory()->create(['slug' => 'pixelhop', 'capabilities' => ['events']]);
}

/** @return list<array> the data of every api_tokens.revoked that was queued */
function revokedKeyEvents(): array
{
    return Queue::pushed(SendHopEvent::class, fn ($job) => $job->type === 'api_tokens.revoked')->map->data->values()->all();
}

test('the answer to a new key holds its row with Revoke and the count, and what it always held', function () {
    $user = User::factory()->create();
    keysFor($user, 2);
    $res = makeKey($this, $user, ['name' => 'Laptop <b>'])->assertOk()
        ->assertJsonPath('success', true)->assertJsonPath('name', 'Laptop <b>')->assertJsonPath('scopes', ['link:create'])
        ->assertJsonPath('active', 3)->assertJsonPath('max', 10)->assertJsonPath('expires_at', null)
        ->assertJsonStructure(['token', 'message', 'id', 'row']);
    $row = $res->json('row');
    expect($row)->toContain('Laptop &lt;b&gt;')->not->toContain('Laptop <b>')
        ->toContain('/api-tokens/'.$res->json('id').'"')->toContain('name="_method" value="DELETE"')->toContain('name="_token"')
        ->toContain('LinkHop: Create short links')->toContain('Does not expire')
        ->not->toContain($res->json('token'));
    $this->get('/settings')->assertSee('3 of 10 keys')->assertSee('data-api-key="'.$res->json('id').'"', false);
});

test('an account can have ten keys; expired keys and keys an app made do not count', function () {
    $user = User::factory()->create();
    keysFor($user, 9);
    keysFor($user, 3, ['expiresAt' => now()->subDay()]);
    keysFor($user, 1, ['service' => 'biohop']);
    makeKey($this, $user)->assertOk()->assertJsonPath('active', 10);
    makeKey($this, $user)->assertStatus(422)->assertJsonPath('success', false)->assertJsonPath('active', 10)
        ->assertJsonPath('message', 'An account can have 10 API keys. Revoke keys you no longer use until you have fewer than that, then make a new one.');
    expect(ApiToken::activeKeys($user->id)->count())->toBe(10);

    // Room again after a revoke, and another account is not affected.
    $this->deleteJson('/api-tokens/'.ApiToken::activeKeys($user->id)->value('id'))->assertOk()->assertJsonPath('active', 9);
    makeKey($this, $user)->assertOk();
    makeKey($this, User::factory()->create())->assertOk();
});

test('somebody with more than ten keys keeps them and cannot add one until there is room', function () {
    $user = User::factory()->create();
    keysFor($user, 14);
    makeKey($this, $user)->assertStatus(422);
    expect($user->apiTokens()->count())->toBe(14);
    $this->get('/settings')->assertOk()->assertSee('14 of 10 keys');
});

test('ten new keys an hour, also when they are revoked in between', function () {
    $user = User::factory()->create();
    foreach (range(1, 10) as $i) {
        $id = makeKey($this, $user)->assertOk()->json('id');
        $this->deleteJson('/api-tokens/'.$id)->assertOk();
    }
    $res = makeKey($this, $user)->assertStatus(429)->assertJsonPath('success', false);
    expect($res->json('retry_after'))->toBeGreaterThan(3500)->toBeLessThanOrEqual(3600)
        ->and($res->headers->get('Retry-After'))->toBe((string) $res->json('retry_after'))
        ->and($res->json('message'))->toContain('10 API keys an hour');
    $this->travel(61)->minutes();
    makeKey($this, $user)->assertOk();
});

test('without scripts a refused key says why on the API tab', function () {
    $user = User::factory()->create();
    keysFor($user, 10);
    $this->actingAs($user)->withSession(['2fa_verified' => true])->post('/api-tokens', ['name' => 'x', 'scopes' => ['link:read']])
        ->assertRedirect()->assertSessionHasErrors('limit')->assertSessionHas('active_tab', 'api');
    $this->get('/settings')->assertOk()->assertSee('An account can have 10 API keys. Revoke keys')->assertSee('value="x"', false);
});

test('a key can end after 30 days, 90 days or a year, or never', function () {
    $this->travelTo(now()->startOfSecond());
    $user = User::factory()->create();
    foreach (['30' => 30, '90' => 90, '365' => 365] as $choice => $days) {
        $id = makeKey($this, $user, ['expires_in' => (string) $choice])->assertOk()->json('id');
        expect(ApiToken::find($id)->expires_at->equalTo(now()->addDays($days)))->toBeTrue();
    }
    expect(ApiToken::find(makeKey($this, $user, ['expires_in' => 'never'])->assertOk()->json('id'))->expires_at)->toBeNull();
    // A page that was open before the choice existed sends nothing.
    expect(ApiToken::find(makeKey($this, $user)->assertOk()->json('id'))->expires_at)->toBeNull();
    makeKey($this, $user, ['expires_in' => '7'])->assertStatus(422);
});

test('a key an app made is listed apart, with what it is for', function () {
    $user = User::factory()->create();
    keysFor($user, 1, ['service' => 'biohop', 'rateLimit' => 300]);
    $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true])->get('/settings')->assertOk()
        ->assertSee('Made by BioHop')->assertSee('BioHop makes a new one the next time you do that.')->assertSee('0 of 10 keys')
        ->assertSee('at most 300 requests an hour');
});

test('settings and new keys still work while the service column is missing', function () {
    Schema::table('api_tokens', fn ($t) => $t->dropColumn('service'));
    $user = User::factory()->create();
    makeKey($this, $user)->assertOk()->assertJsonPath('active', 1);
    $this->get('/settings')->assertOk()->assertSee('1 of 10 keys');
    $this->post('/settings/export-account')->assertOk();
});

test('revoking one key tells the apps its hash and nobody else can revoke it', function () {
    Queue::fake();
    listeningApp();
    $user = User::factory()->create();
    $made = ApiToken::generate($user->id, 'x', scopes: ['pixel:upload']);
    $this->actingAs(User::factory()->create())->withSession(['2fa_verified' => true])->deleteJson('/api-tokens/'.$made['model']->id)->assertForbidden();
    expect(revokedKeyEvents())->toBe([]);

    $this->actingAs($user)->withSession(['2fa_verified' => true])->deleteJson('/api-tokens/'.$made['model']->id)
        ->assertOk()->assertExactJson(['success' => true, 'message' => 'Key revoked.', 'active' => 0, 'max' => 10]);
    expect(revokedKeyEvents())->toBe([['sub' => (string) $user->id, 'hop_id' => (string) $user->id, 'token_hashes' => [hash('sha256', $made['plain_token'])]]]);
});

test('suspending and deleting an account tell the apps that all its keys are gone', function (string $how) {
    Queue::fake();
    listeningApp();
    $user = User::factory()->create();
    keysFor($user, 2);
    $how === 'deleted'
        ? app(UserDeletion::class)->delete($user)
        : $this->actingAs(User::factory()->admin()->create())->withSession(['2fa_verified' => true])->post("/admin/users/{$user->id}/suspend")->assertRedirect();
    expect(ApiToken::where('user_id', $user->id)->count())->toBe(0)
        ->and(revokedKeyEvents())->toBe([['sub' => (string) $user->id, 'hop_id' => (string) $user->id, 'token_hashes' => []]]);
})->with(['suspended on the admin page', 'deleted']);

test('an account without keys causes no such event', function () {
    Queue::fake();
    listeningApp();
    app(UserDeletion::class)->delete(User::factory()->create());
    expect(revokedKeyEvents())->toBe([]);
});

test('the account download names the keys and the app that made one, never the key or its hash', function () {
    $user = User::factory()->create();
    $made = ApiToken::generate($user->id, 'mine', scopes: ['link:read']);
    ApiToken::generate($user->id, 'BioHop', scopes: ['link:read'], service: 'biohop');
    $json = $this->actingAs($user)->withSession(['2fa_verified' => true])->post('/settings/export-account')->assertOk()->streamedContent();
    $keys = json_decode($json, true)['api_tokens'];
    expect(array_column($keys, 'name'))->toBe(['mine', 'BioHop'])->and(array_column($keys, 'made_by'))->toBe([null, 'biohop'])
        ->and($json)->not->toContain($made['plain_token'])->not->toContain($made['model']->token);
});

test('the migration marks the keys BioHop made, runs twice and works without BioHop', function () {
    $migration = require database_path('migrations/2026_12_28_000001_api_tokens_service.php');
    Schema::table('api_tokens', fn ($t) => $t->dropColumn('service'));
    $user = User::factory()->create();
    $own = ApiToken::generate($user->id, 'BioHop')['model'];     // named like it, but the person's
    $bio = ApiToken::generate($user->id, 'BioHop')['model'];
    $migration->up();
    expect($bio->fresh()->serviceName())->toBeNull();

    Schema::create('bio_linkhop_tokens', function ($t) {
        $t->id();
        $t->unsignedBigInteger('user_id');
        $t->unsignedBigInteger('api_token_id')->nullable();
    });
    DB::table('bio_linkhop_tokens')->insert([['user_id' => $user->id, 'api_token_id' => $bio->id], ['user_id' => $user->id, 'api_token_id' => null]]);
    $migration->up();
    $migration->up();
    expect($bio->fresh()->serviceName())->toBe('biohop')->and($own->fresh()->serviceName())->toBeNull();
});

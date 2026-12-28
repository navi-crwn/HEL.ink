<?php

use App\Models\ApiToken;
use App\Models\User;
use Hop\Ui\Locales;
use Illuminate\Support\Facades\Route;

/** A signed-in member's requests, two-factor done. */
function keyMember($test, ?User $user = null)
{
    return (fn () => $this->withoutVite())->call($test)->actingAs($user ?? User::factory()->create())->withSession(['2fa_verified' => true]);
}

function keyApps(): void
{
    config([
        'hop.apps.linkhop.url' => 'https://link.example.test',
        'hop.apps.pixelhop.url' => 'https://pixel.example.test',
    ]);
}

test('keys are created with scopes at the hub and listed in settings in words', function () {
    $user = User::factory()->create();
    $res = keyMember($this, $user)->postJson('/api-tokens', ['name' => 'CLI', 'scopes' => ['link:create', 'pixel:upload']]);
    $res->assertOk()->assertJsonPath('scopes', ['link:create', 'pixel:upload']);
    $token = ApiToken::findByPlainToken($res->json('token'));
    expect($token->can('link:create'))->toBeTrue()
        ->and($token->can('link:write'))->toBeFalse()
        ->and($token->can('pixel:upload'))->toBeTrue()
        ->and($token->user->is($user))->toBeTrue();
    keyMember($this, $user)->get('/settings')->assertOk()->assertSee('LinkHop: Create short links')->assertSee('PixelHop: Upload images');
    keyMember($this, $user)->postJson('/api-tokens', ['name' => 'bad', 'scopes' => ['root:*']])->assertStatus(422);
});

test('a new key needs at least one scope, and says so in words an open page can show', function () {
    $user = User::factory()->create();
    foreach ([['name' => 'x'], ['name' => 'x', 'scopes' => []]] as $form) {
        keyMember($this, $user)->postJson('/api-tokens', $form)->assertStatus(422)->assertJsonPath('message', 'Choose at least one thing the key may do.');
    }
    expect($user->apiTokens()->count())->toBe(0);
});

test('a key made before scopes existed covers LinkHop and says so', function () {
    $user = User::factory()->create();
    $all = ApiToken::generate($user->id, 'all')['model'];
    $link = ApiToken::generate($user->id, 'links', scopes: ['link:*'])['model'];
    expect($all->can('link:write'))->toBeTrue()->and($all->can('pixel:upload'))->toBeFalse()
        ->and($link->can('link:read'))->toBeTrue()->and($link->can('bio:read'))->toBeFalse();
    $html = keyMember($this, $user)->get('/settings')->assertOk()->getContent();
    expect(substr_count($html, 'Everything in LinkHop'))->toBe(2)->and($html)->not->toContain('Everything in PixelHop');
});

test('the hop.token middleware validates shared tokens with a scope', function () {
    Route::middleware('hop.token:link:create')->get('/_test/api', fn () => response()->json(['user' => request()->attributes->get('api_user')->id]));
    $user = User::factory()->create();
    $plain = ApiToken::generate($user->id, 'x', scopes: ['link:read'])['plain_token'];
    $this->getJson('/_test/api')->assertStatus(401);
    $this->withHeader('Authorization', 'Bearer nope')->getJson('/_test/api')->assertStatus(401);
    $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/_test/api')->assertStatus(403);
    $ok = ApiToken::generate($user->id, 'y', scopes: ['link:*'])['plain_token'];
    $this->withHeader('Authorization', 'Bearer '.$ok)->getJson('/_test/api')->assertOk()->assertJsonPath('user', $user->id);
    $user->forceFill(['status' => User::STATUS_SUSPENDED])->save();
    $this->withHeader('Authorization', 'Bearer '.$ok)->getJson('/_test/api')->assertStatus(403);
});

test('the form offers the scopes of LinkHop and PixelHop, and older PixelHop keys are still managed there', function () {
    keyApps();
    $html = keyMember($this)->get('/settings')->assertOk()->getContent();
    expect($html)->toContain('value="link:read"')->toContain('value="link:write"')
        ->toContain('value="pixel:read"')->toContain('value="pixel:upload"')->toContain('value="pixel:write"')
        ->not->toContain('value="bio:read"')
        ->toContain('use LinkHop, PixelHop for you')
        ->toContain('href="https://pixel.example.test/settings#api"')
        ->toContain('60 requests a minute and 600 an hour')->toContain('30 a minute and 300 an hour');
});

test('an app can link to the form with scopes chosen; anything it cannot offer is left out', function () {
    keyApps();
    $checked = function (string $query): array {
        $html = keyMember($this)->get('/settings'.$query)->assertOk()->getContent();
        preg_match_all('/name="scopes\[\]" value="([^"]+)"\s+checked/', $html, $m);

        return [$m[1], str_contains($html, "tab: 'api'")];
    };
    expect($checked('?scopes=pixel:upload'))->toBe([['pixel:upload'], true])
        ->and($checked('?scopes=link:create,pixel:upload'))->toBe([['link:create', 'pixel:upload'], true])
        ->and($checked('?scopes=root:*,bio:read'))->toBe([[], false])
        ->and($checked('?scopes[]=pixel:upload'))->toBe([[], false])
        ->and($checked(''))->toBe([[], false]);
});

test('the API page states the limits, headers and addresses from the configuration', function () {
    keyApps();
    config(['hop-auth.api.per_minute' => 1234, 'hop-auth.api.max_keys' => 7]);
    $html = keyMember($this)->get('/api-docs')->assertOk()->getContent();
    expect($html)->toContain('One place for the keys of LinkHop, PixelHop.')
        ->toContain('https://link.example.test/api')->toContain('https://pixel.example.test/api/v1')
        ->toContain('href="https://pixel.example.test/docs"')->toContain('href="https://pixel.example.test/settings#api"')
        ->toContain('1,234 requests a minute')->toContain('An account can have 7 keys')
        ->toContain('RateLimit-Remaining')->toContain('Retry-After')->toContain('pixel:upload')
        ->toContain('everything in LinkHop. PixelHop needs a key that names its scopes.')
        ->not->toContain('100 requests per hour')->not->toContain('is not accepted there');
});

test('the API texts exist in all nine languages with the same placeholders', function () {
    $keys = [];
    foreach (['settings.blade.php', 'settings/api-key.blade.php', 'api-docs.blade.php'] as $view) {
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", file_get_contents(resource_path('views/'.$view)), $m);
        $keys = array_merge($keys, array_map('stripslashes', $m[1]));
    }
    foreach (['Services/ApiKeys.php', 'Http/Controllers/ApiTokenController.php'] as $file) {
        preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)*)'/", file_get_contents(app_path($file)), $m);
        $keys = array_merge($keys, array_map('stripslashes', $m[1]));
    }
    $keys = array_unique([...$keys, ...array_values(ApiToken::SCOPES), ...array_values(config('hop.service_keys')), ':app made this key for itself. If you revoke it, :app can no longer use your other apps with it.']);
    expect(count($keys))->toBeGreaterThan(50);
    foreach (Locales::codes() as $locale) {
        $lang = json_decode(file_get_contents(lang_path($locale.'.json')), true);
        foreach ($keys as $key) {
            expect(array_key_exists($key, $lang))->toBeTrue("{$locale}: {$key}");
            preg_match_all('/:[a-z]+/', $key, $want);
            preg_match_all('/:[a-z]+/', $lang[$key], $got);
            expect(array_unique($got[0]))->toEqualCanonicalizing(array_unique($want[0]), "{$locale}: {$key}");
        }
    }
});

<?php

use App\Http\Controllers\BrandAssetController;
use App\Models\User;
use Illuminate\Support\Facades\Route;

function filesForEverybody(): array
{
    $v = BrandAssetController::version();

    return ["/brand/{$v}/logo.png", "/brand/{$v}/logo-dark.png", "/brand/{$v}/favicon.png", "/brand/{$v}/logo.png?x=1", '/brand/logo.png',
        '/robots.txt', '/sitemap.xml', '/status.json', '/stats/github.json', '/stats/uptime.json', '/legal/terms/2026-11-11'];
}

test('brand images and the other files that are the same for everybody set no cookie and start no session', function () {
    config(['session.driver' => 'database']);
    $user = User::factory()->create();
    foreach (filesForEverybody() as $path) {
        foreach ([null, $user] as $who) {
            $response = ($who ? $this->actingAs($who) : $this)->get($path)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
            expect($response->headers->getCookies())->toBe([], $path)
                ->and($response->headers->get('Content-Security-Policy'))->toContain("object-src 'none'");
        }
    }
    $this->assertDatabaseCount('sessions', 0);
});

test('an answer that a cache on the way may keep never carries a cookie', function () {
    $v = BrandAssetController::version();
    $values = ['v' => $v, 'file' => 'logo.png', 'version' => '2026-11-11'];
    $public = 0;
    foreach (Route::getRoutes()->getRoutesByMethod()['GET'] as $route) {
        if (array_diff($route->parameterNames(), array_keys($values)) !== [] || $route->isFallback || str_starts_with($route->uri(), 'api/')) {
            continue;
        }
        $path = '/'.ltrim(strtr($route->uri(), ['{v}' => $v, '{file}' => 'logo.png', '{version}' => '2026-11-11']), '/');
        $response = $this->withoutVite()->get($path);
        if ($response->headers->hasCacheControlDirective('public')) {
            $public++;
            expect($response->headers->getCookies())->toBe([], $path);
        }
    }
    expect($public)->toBeGreaterThanOrEqual(8);
});

test('a brand image that does not exist is a plain 404', function () {
    $this->withoutVite()->get('/brand/nothing.png')->assertNotFound();
    $this->withoutVite()->get('/legal/terms/nothing')->assertNotFound();
});

test('pages keep their session', function () {
    $this->withoutVite()->get('/about')->assertOk()->assertCookie(config('session.cookie'));
});

<?php

use App\Models\User;
use App\Services\TurnstileService;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\MessageBag;
use Illuminate\Support\ViewErrorBag;

const SITEVERIFY = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

test('a valid token passes and the real client ip and secret are sent', function () {
    config(['services.turnstile.secret' => 'test-secret']);
    Http::fake([SITEVERIFY => Http::response(['success' => true])]);

    expect(app(TurnstileService::class)->verify('good-token', '203.0.113.9'))->toBeTrue();
    Http::assertSent(fn (Request $r) => $r['secret'] === 'test-secret' && $r['response'] === 'good-token' && $r['remoteip'] === '203.0.113.9');
});

test('a rejected token, a missing token or a network error fail', function () {
    config(['services.turnstile.secret' => 'test-secret']);
    Http::fake([SITEVERIFY => Http::response(['success' => false, 'error-codes' => ['invalid-input-response']])]);
    $turnstile = app(TurnstileService::class);

    expect($turnstile->verify('bad-token'))->toBeFalse()
        ->and($turnstile->verify(''))->toBeFalse()
        ->and($turnstile->verify(null))->toBeFalse();

    Http::fake([SITEVERIFY => fn () => throw new ConnectionException('down')]);
    expect($turnstile->verify('any'))->toBeFalse();
});

test('without a secret it fails open while developing and closed in production', function () {
    config(['services.turnstile.secret' => '']);
    $turnstile = app(TurnstileService::class);
    expect($turnstile->verify(null))->toBeTrue();

    app()->detectEnvironment(fn () => 'production');
    expect($turnstile->verify('anything'))->toBeFalse();
    app()->detectEnvironment(fn () => 'testing');
});

test('login, register and password reset require a valid token once configured', function () {
    config(['services.turnstile.secret' => 'test-secret', 'services.turnstile.site_key' => '1x00000000000000000000AA']);
    Http::fake([SITEVERIFY => fn (Request $r) => Http::response(['success' => $r['response'] === 'good'])]);
    $user = User::factory()->create();

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'cf-turnstile-response' => 'bad'])->assertSessionHasErrors('turnstile');
    $this->assertGuest();
    $this->post('/forgot-password', ['email' => $user->email, 'cf-turnstile-response' => 'bad'])->assertSessionHasErrors('turnstile');

    $this->post('/login', ['email' => $user->email, 'password' => 'password', 'cf-turnstile-response' => 'good']);
    $this->assertAuthenticated();
});

test('auth pages render the turnstile widget container when configured', function () {
    config(['services.turnstile.site_key' => '1x00000000000000000000AA']);

    foreach (['/login', '/register', '/forgot-password'] as $path) {
        $this->get($path)->assertOk()
            ->assertSee('turnstileForm(', false)
            ->assertSee('id="turnstile-script"', false)
            ->assertSee('name="cf-turnstile-response"', false);
    }
});

test('in production without keys the forms say why nobody can send them', function () {
    $this->withoutVite();
    config(['services.turnstile.secret' => '', 'services.turnstile.site_key' => '']);
    app()->detectEnvironment(fn () => 'production');
    foreach (['/login', '/register', '/forgot-password'] as $page) {
        $this->get($page)->assertOk()->assertSee('TURNSTILE_ENABLED=false')->assertDontSee('id="turnstile-script"', false);
    }
    $this->withoutMiddleware(ValidateCsrfToken::class);
    $this->post('/login', ['email' => 'a@example.test', 'password' => 'x'])->assertSessionHasErrors(['turnstile' => TurnstileService::message()]);
    // One key alone does not help either.
    config(['services.turnstile.secret' => 'only-the-secret']);
    $this->get('/login')->assertSee('TURNSTILE_ENABLED=false');
    app()->detectEnvironment(fn () => 'testing');
});

test('switched off on purpose, sign-in works in production and its limits stay', function () {
    $this->withoutVite();
    config(['services.turnstile.enabled' => false, 'services.turnstile.secret' => '', 'services.turnstile.site_key' => '']);
    app()->detectEnvironment(fn () => 'production');
    $user = User::factory()->create();
    $this->withoutMiddleware(ValidateCsrfToken::class);
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertSessionHasNoErrors();
    $this->assertAuthenticated();
    Auth::logout();
    Cache::flush();
    $this->get('/login')->assertOk()->assertDontSee('TURNSTILE_ENABLED')->assertDontSee('id="turnstile-script"', false);
    $this->get('/security')->assertOk()->assertDontSee('Cloudflare Turnstile');
    foreach (range(1, 5) as $i) {
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email')->assertSessionDoesntHaveErrors('turnstile');
    }
    $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertStatus(429);
    $this->assertGuest();
    app()->detectEnvironment(fn () => 'testing');
});

test('a refusal is shown on a page without the widget too', function () {
    config(['services.turnstile.site_key' => '']);
    $html = $this->withoutVite()->withSession(['errors' => (new ViewErrorBag)->put('default', new MessageBag(['turnstile' => ['The security check failed. Please try again.']]))])->get('/login')->getContent();
    expect($html)->toContain('The security check failed. Please try again.');
});

test('only false and 0 switch the check off, a line left empty does not', function (string $value, bool $on) {
    $before = [getenv('TURNSTILE_ENABLED'), $_ENV['TURNSTILE_ENABLED'] ?? null, $_SERVER['TURNSTILE_ENABLED'] ?? null];
    $_ENV['TURNSTILE_ENABLED'] = $_SERVER['TURNSTILE_ENABLED'] = $value;
    putenv('TURNSTILE_ENABLED='.$value);
    try {
        $enabled = (require config_path('services.php'))['turnstile']['enabled'];
    } finally {
        putenv($before[0] === false ? 'TURNSTILE_ENABLED' : 'TURNSTILE_ENABLED='.$before[0]);
        foreach ([1 => '_ENV', 2 => '_SERVER'] as $i => $name) {
            if ($before[$i] === null) {
                unset($GLOBALS[$name]['TURNSTILE_ENABLED']);
            } else {
                $GLOBALS[$name]['TURNSTILE_ENABLED'] = $before[$i];
            }
        }
    }
    expect($enabled)->toBe($on);
})->with([['', true], ['true', true], ['1', true], ['off', true], ['false', false], ['0', false]]);

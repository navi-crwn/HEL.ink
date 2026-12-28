<?php

use App\Models\User;
use App\Support\HopApps;
use Hop\Ui\Locales;
use Laravel\Socialite\Facades\Socialite;

/*
 * What a person reads when Google sign-in stops: in their language, and the page decides what to offer by the code
 * next to the text, never by the text itself.
 */

function gmGoogle(string $email, bool $verified = true): void
{
    $g = Mockery::mock(Laravel\Socialite\Contracts\User::class);
    [$g->id, $g->email, $g->name, $g->avatar, $g->user] = ['gid-'.$email, $email, 'Some One', 'https://example.com/a.png', ['email_verified' => $verified]];
    Socialite::shouldReceive('driver')->with('google')->andReturnSelf();
    Socialite::shouldReceive('user')->andReturn($g);
}

beforeEach(function () {
    $this->withoutVite();
    config()->set('services.google.client_id', 'test-client');
});

test('a failed Google sign-in offers to register, in every language', function (string $locale) {
    Socialite::shouldReceive('driver')->with('google')->andThrow(new Exception('state mismatch'));
    $res = $this->withUnencryptedCookie('hop_lang', $locale)->get('/auth/google/callback?lang='.$locale)
        ->assertRedirect(route('login'))->assertSessionHas('error_code', 'google_failed');
    $message = session('error');
    app()->setLocale($locale);
    expect($message)->toBe(__('Signing in with Google did not work. Please try again. If you do not have an account yet, register first.'));
    if ($locale !== 'en') {
        expect($message)->not->toContain('Signing in');
    }
    $this->get('/login?lang='.$locale)->assertOk()->assertSee($message)->assertSee(__('Register now'));
})->with(fn () => Locales::codes());

test('the other reasons do not offer to register, whatever words their translation uses', function () {
    gmGoogle('someone@example.com', verified: false);
    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHas('error_code', 'google_unverified');
    $this->get('/login')->assertSee('is not verified')->assertDontSee('Register now');

    $this->withSession(['error' => 'register not found', 'error_code' => 'google_other_link'])->get('/login')
        ->assertSee('register not found')->assertDontSee('Register now');
});

test('a suspended account lands on the suspended page', function () {
    User::factory()->create(['email' => 'held@example.com', 'status' => User::STATUS_SUSPENDED]);
    gmGoogle('held@example.com');
    $this->get('/auth/google/callback')->assertRedirect(route('suspended'))->assertSessionHas('error_code', 'suspended');
    $this->assertGuest();
});

test('an app that starts Google sign-in gets the same message, and signing in afterwards still returns to the app', function () {
    config()->set('hop.apps.linkhop.url', 'https://link.example.com');
    $query = http_build_query(['state' => str_repeat('s', 32), 'return_to' => HopApps::find('linkhop')->callbackUrl()]);
    $this->get('/sso/linkhop/google?'.$query)->assertRedirect(route('auth.google', ['from_app' => 1]));
    $intended = session('url.intended');
    Socialite::shouldReceive('driver')->with('google')->andThrow(new Exception('cancelled'));
    $this->get('/auth/google/callback')->assertRedirect(route('login'))->assertSessionHas('error_code', 'google_failed');
    $this->get('/login')->assertOk()->assertSee('Signing in with Google did not work')->assertSee('LinkHop');
    expect(session('url.intended'))->toBe($intended);
});

test('every message of the flow exists in every language', function () {
    $source = file_get_contents(app_path('Http/Controllers/Auth/GoogleAuthController.php'));
    preg_match_all("/__\\('((?:[^'\\\\]|\\\\.)+)'/", $source, $m);
    expect(count($m[1]))->toBeGreaterThan(8);
    foreach (Locales::codes() as $code) {
        $data = json_decode(file_get_contents(base_path("lang/{$code}.json")), true);
        foreach (array_unique($m[1]) as $key) {
            expect($data)->toHaveKey($key);
            if ($code !== 'en') {
                expect($data[$key])->not->toBe($key);
            }
        }
    }
});

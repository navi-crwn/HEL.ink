<?php

use App\Mail\WelcomeEmail;
use App\Models\User;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Foundation\Http\Middleware\InvokeDeferredCallbacks;
use Illuminate\Support\Defer\DeferredCallbackCollection;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;

test('registration screen can be rendered', function () {
    $response = $this->get('/register');
    $response->assertStatus(200);
});
test('new users can register', function () {
    $response = $this->post('/register', [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'tos_accepted' => '1',
    ]);
    $this->assertAuthenticated();
    $response->assertRedirect(route('verification.notice'));
});
test('admin-looking email domains do not grant a role', function () {
    $this->post('/register', [
        'name' => 'Sneaky',
        'email' => 'boss@superadmin.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'tos_accepted' => '1',
    ]);
    expect(User::where('email', 'boss@superadmin.com')->value('role'))->toBe('user');
});
test('disposable email addresses are rejected', function () {
    $this->post('/register', [
        'name' => 'Spam',
        'email' => 'x@mailinator.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'tos_accepted' => '1',
    ])->assertSessionHasErrors('email');
    $this->assertGuest();
});
test('registration is rate limited per ip', function () {
    config(['abuse.register_per_ip_per_hour' => 2]);
    foreach (range(1, 2) as $i) {
        $this->post('/register', ['name' => 'u', 'email' => "u{$i}@example.com", 'password' => 'password', 'password_confirmation' => 'password', 'tos_accepted' => '1']);
        auth()->logout();
    }
    // The form comes back with what was typed and says why, instead of a bare error page.
    $this->from('/register')->post('/register', ['name' => 'u', 'email' => 'u3@example.com', 'password' => 'password', 'password_confirmation' => 'password', 'tos_accepted' => '1'])
        ->assertRedirect('/register')->assertSessionHasErrors(['email' => 'Several accounts were just made from your connection. Try again in 60 minutes.'])->assertSessionHasInput('email', 'u3@example.com');
    expect(User::where('email', 'u3@example.com')->exists())->toBeFalse();
});
test('mistakes in the sign-up form do not use up the accounts one address may make', function () {
    config(['abuse.register_per_ip_per_hour' => 1, 'abuse.register_attempts_per_ip_per_hour' => 7]);
    $form = fn (string $email, array $more = []) => $this->post('/register', $more + ['name' => 'u', 'email' => $email, 'password' => 'password', 'password_confirmation' => 'password', 'tos_accepted' => '1']);
    foreach (range(1, 5) as $i) {
        $form('u@example.com', ['password_confirmation' => 'something else'])->assertSessionHasErrors('password');
    }
    $form('u@example.com')->assertSessionHasNoErrors()->assertRedirect(route('verification.notice'));
    auth()->logout();
    $form('v@example.com')->assertSessionHasErrors('email');
    // Sending the form over and over still ends on the limit for every press.
    $form('v@example.com')->assertStatus(429);
});
test('sign-up emails are sent after the response, not before it', function () {
    Mail::fake();
    Notification::fake();
    $deferred = app(DeferredCallbackCollection::class);
    $this->withoutMiddleware(InvokeDeferredCallbacks::class)->post('/register', [
        'name' => 'Slow Mail', 'email' => 'slow@example.com', 'password' => 'password', 'password_confirmation' => 'password', 'tos_accepted' => '1',
    ]);
    Notification::assertNothingSent();
    $deferred->invoke();
    $user = User::where('email', 'slow@example.com')->first();
    Notification::assertSentTo($user, VerifyEmail::class);
    // One mail to an address nobody confirmed; the welcome follows once it is.
    Mail::assertNotSent(WelcomeEmail::class);
    $this->actingAs($user)->withoutMiddleware(InvokeDeferredCallbacks::class)
        ->get(URL::temporarySignedRoute('verification.verify', now()->addHour(), ['id' => $user->id, 'hash' => sha1($user->email)]));
    $deferred->invoke();
    Mail::assertSent(WelcomeEmail::class, fn ($m) => $m->hasTo('slow@example.com'));
});

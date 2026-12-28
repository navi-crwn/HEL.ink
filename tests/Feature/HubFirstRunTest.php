<?php

use App\Models\HopApp;
use App\Models\Role;
use App\Models\User;
use App\Support\FamilyStory;
use App\Support\HubDashboard;
use App\Support\HubNav;

/**
 * A fresh self-hosted hub shows only what exists, the owner gets "Set up your hub",
 * and the small papercuts of sign-up, onboarding, 2FA, Feedback and the admin pages are gone.
 */
function emptyHub(): void
{
    foreach (['linkhop', 'biohop', 'pixelhop', 'notehop', 'filehop', 'payhop'] as $slug) {
        config()->set("hop.apps.{$slug}.enabled", false);   // what install.sh writes
    }
    config()->set('hop.imperium_url', '');
}

function firstRunOwner(): User
{
    $owner = User::factory()->create();
    $owner->roles()->create(['role' => Role::OWNER, 'app_slug' => null]);

    return $owner;
}

function page(User $user, string $uri): string
{
    return test()->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true])->get($uri)->assertOk()->getContent();
}

test('the owner of an empty hub gets "Set up your hub" instead of an empty My apps, with a link to Admin → Apps', function () {
    emptyHub();
    $html = page(firstRunOwner(), '/dashboard');

    expect($html)->toContain('data-hub-setup')->toContain('Set up your hub')
        ->toContain('data-setup-step="apps"')->toContain('data-setup-step="connect"')
        ->toContain('data-setup-step="two-factor"')->toContain('data-setup-step="invite"')
        ->toContain('href="'.HubNav::adminAppsUrl().'"')
        ->not->toContain('id="apps-title"')
        ->not->toContain('Status checks have not run yet');
});

test('a member of an empty hub reads that there are no apps yet, not an empty heading', function () {
    emptyHub();
    $html = page(User::factory()->create(), '/dashboard');

    expect($html)->toContain('data-no-apps')->toContain('No apps yet')->not->toContain('data-hub-setup');
});

test('an empty hub lists no apps and no production link anywhere on the dashboard', function () {
    emptyHub();
    $html = page(firstRunOwner(), '/dashboard');

    expect($html)->not->toContain('HOP family')->not->toContain('/apps/linkhop')
        ->not->toContain('data-imperium-shortcut')
        ->not->toMatch('#<a [^>]*href="https://[a-z.]*hel\.ink#');
});

test('the setup steps tick themselves off', function () {
    $owner = firstRunOwner();
    $owner->forceFill(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()])->save();
    User::factory()->create();
    emptyHub();

    $setup = (new HubDashboard($owner))->ownerSetup([], []);
    expect(collect($setup['steps'])->pluck('done', 'key')->all())->toBe(['apps' => false, 'connect' => false, 'two-factor' => true, 'invite' => true]);
});

test('admins get the Admin menu and an Admin entry in the account menu; members do not', function () {
    $admin = User::factory()->admin()->create();
    expect(page($admin, '/dashboard'))->toContain('data-nav-admin')->toContain('data-hop-account-admin');
    expect(page(User::factory()->create(), '/dashboard'))->not->toContain('data-nav-admin')->not->toContain('data-hop-account-admin');
});

test('Google sign-in is hidden and its routes answer 404 when it is not set up', function () {
    config()->set('services.google.client_id', null);

    $this->withoutVite()->get('/login')->assertOk()->assertDontSee('Continue with Google');
    $this->withoutVite()->get('/register')->assertOk()->assertDontSee('Continue with Google');
    $this->get('/auth/google')->assertNotFound();

    config()->set('services.google.client_id', 'test-client.apps.googleusercontent.com');
    $this->withoutVite()->get('/login')->assertOk()->assertSee('Continue with Google');
});

test('register: the terms open in a new tab outside the tick label, and the tick survives a failed submit', function () {
    $html = $this->withoutVite()->get('/register')->assertOk()->getContent();
    expect($html)->toMatch('#<a href="[^"]*/terms"[^>]*target="_blank"[^>]*data-terms-link#')
        ->and($html)->not->toMatch('#<label[^>]*>(?:(?!</label>).)*data-terms-link#s')
        ->and($html)->not->toContain('x-bind:disabled="!tosAccepted"')
        ->and($html)->toContain('tosAccepted: false');

    $again = $this->withoutVite()->withSession(['_old_input' => ['name' => 'Dewi', 'email' => 'dewi@example.test', 'tos_accepted' => '1']])
        ->get('/register')->assertOk()->getContent();
    expect($again)->toContain('tosAccepted: true')->toContain('value="Dewi"');
});

test('onboarding is a short translated HOP ID welcome, not the LinkHop tour', function () {
    $html = page(User::factory()->create(), '/onboarding');
    expect($html)->toContain('Welcome to your HOP ID')->toContain('Open my launcher')
        ->not->toContain('link shortening')->not->toContain('Organize with folders')->not->toContain('Skip');

    expect(page(User::factory()->create(), '/onboarding?lang=id'))->toContain('Selamat datang di HOP ID kamu');
    expect(page(firstRunOwner(), '/onboarding'))->toContain('You own this hub');
});

test('a started two-factor setup can be cancelled, a confirmed one is left alone', function () {
    $user = User::factory()->create(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt('[]')]);
    expect(page($user, '/settings'))->toContain('data-cancel-2fa')->toContain('Cancel setup');

    $this->actingAs($user)->withSession(['2fa_verified' => true])->delete('/settings/2fa/pending')->assertRedirect();
    expect($user->fresh()->two_factor_secret)->toBeNull();

    $on = User::factory()->create(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);
    $this->actingAs($on)->withSession(['2fa_verified' => true])->delete('/settings/2fa/pending')->assertRedirect();
    expect($on->fresh()->two_factor_secret)->not->toBeNull()->and($on->fresh()->two_factor_confirmed_at)->not->toBeNull();
});

test('a wrong 2FA code is shown under the code field', function () {
    $user = User::factory()->create(['two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_recovery_codes' => encrypt('[]')]);
    $this->actingAs($user)->withSession(['2fa_verified' => true])->from('/settings')->post('/settings/2fa/confirm', ['code' => '000000'])->assertSessionHasErrors('code');
    $html = $this->withoutVite()->get('/settings')->getContent();
    expect($html)->toContain('id="fsettin-8-error"');
});

test('Feedback starts with "Problem" ticked', function () {
    HopApp::create(['slug' => 'imperium', 'name' => 'Imperium', 'url' => 'https://imperium.example.test', 'callback_path' => '/auth/sso/callback',
        'start_path' => '/login', 'status' => 'active', 'secret' => 'local-test-imperium-secret-long-enough', 'capabilities' => ['admin_client'], 'hidden' => true]);
    $html = $this->withoutVite()->get('/feedback')->assertOk()->getContent();
    expect($html)->toMatch('#name="kind" value="problem" required\s+checked#');
});

test('a photo that does not load falls back to the initial', function () {
    $user = User::factory()->create(['name' => 'Uma', 'avatar' => 'https://example.com/missing.png']);
    expect(page($user, '/settings'))->toContain('x-on:error="broken = true"')->toMatch('#data-avatar-initial>U<#');
});

test('the accounts list shows unverified and two-factor, in the reader language, with cards on phones', function () {
    $admin = User::factory()->admin()->create();
    User::factory()->create(['name' => 'Nadia Pending', 'email_verified_at' => null]);
    User::factory()->create(['name' => 'Sekar Secure', 'two_factor_secret' => encrypt('JBSWY3DPEHPK3PXP'), 'two_factor_confirmed_at' => now()]);

    $html = page($admin, '/admin/users');
    expect($html)->toContain('Not verified')->toContain('Two-factor')->toContain('data-accounts-cards');
    expect(page($admin, '/admin/users?lang=id'))->toContain('Belum verifikasi')->toContain('Hanya yang ditangguhkan')->not->toContain('Suspended only');

    $someone = User::factory()->create();
    expect(page($admin, '/admin/users/'.$someone->id))->toContain('data-back-accounts')->toContain('<dialog id="delete-account"');
});

test('roles read as words, not codes', function () {
    $u = User::factory()->create();
    $u->roles()->create(['role' => Role::ADMIN, 'app_slug' => 'linkhop']);
    expect(HubNav::roles($u))->not->toContain('admin:linkhop')->toContain('Admin');
});

test('the 404 page is the family error page with Back and the way home', function () {
    $html = $this->withoutVite()->get('/nope-nope')->assertNotFound()->getContent();
    expect($html)->toContain('data-hop-error="404"')->toContain('data-hop-back')->toContain('HOP ID');
});

test('the public product pages of a self-hosted hub show only its own apps, at its own addresses', function () {
    emptyHub();
    expect(array_keys(FamilyStory::all()))->not->toContain('linkhop');

    config()->set('hop.apps.linkhop', ['enabled' => true, 'url' => 'http://link.localhost']);
    $story = FamilyStory::find('linkhop');
    expect($story['url'])->toBe('http://link.localhost')->and($story['host'])->toBe('link.localhost');
});

test('the home page of a hub without apps leaves out what is about apps', function () {
    $home = fn () => $this->withoutVite()->get('/')->assertOk()->getContent();
    $about = ['data-hx-acct', 'id="apps-list"', '>'.__('See the apps').'<', '>'.__('apps').'<'];
    config()->set('hop-ui.installed', ['biohop']);
    $full = $home();
    foreach ($about as $piece) {
        expect($full)->toContain($piece);
    }
    expect($full)->toContain('href="#biohop"')->not->toContain('href="#linkhop"');

    config()->set('hop-ui.installed', null);
    emptyHub();
    $empty = $home();
    foreach ([...$about, '0 '.__('apps')] as $piece) {
        expect($empty)->not->toContain($piece);
    }
});

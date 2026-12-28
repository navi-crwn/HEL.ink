<?php

use App\Models\Announcement;
use App\Models\User;
use Hop\Ui\Locales;

/* The notices of the account and announcement pages: once, in the person's language, and nothing chosen gets lost. */

function noticeAdmin(): User
{
    return User::factory()->admin()->create();
}

test('editing an announcement without the app field leaves its app alone; an empty one means all apps', function () {
    $a = Announcement::create(['title' => 'LinkHop only', 'body' => 'x', 'level' => 'info', 'app_slug' => 'linkhop']);
    $put = fn (array $more) => $this->actingAs(noticeAdmin())->withSession(['2fa_verified' => true])
        ->put('/admin/announcements/'.$a->id, ['title' => 'LinkHop only', 'body' => 'y', 'level' => 'info'] + $more)->assertSessionHasNoErrors();

    $put([]);
    expect($a->fresh()->app_slug)->toBe('linkhop')->and($a->fresh()->body)->toBe('y');
    $put(['app_slug' => '']);
    expect($a->fresh()->app_slug)->toBeNull();
});

test('a refused announcement shows its message once and keeps every choice', function () {
    $this->withoutVite();
    $this->actingAs(noticeAdmin())->withSession(['2fa_verified' => true])->from('/admin/announcements')->followingRedirects();
    $html = $this->post('/admin/announcements', ['title' => 'Maintenance', 'body' => 'Tonight', 'level' => 'warning', 'app_slug' => 'linkhop',
        'published_at' => '2027-01-02T10:00', 'expires_at' => '2027-01-01T10:00', 'publish_now' => '1'])->assertOk()->getContent();

    expect(Announcement::count())->toBe(0)
        ->and(substr_count($html, 'must be a date after'))->toBe(1)
        ->and($html)->toContain('<option value="linkhop" selected>')->toContain('<option value="warning" selected>')
        ->toContain('value="2027-01-02T10:00"')->toContain('value="2027-01-01T10:00"')->toMatch('/name="publish_now" value="1"\s+checked/');
});

test('the account pages refuse in the language of the page', function () {
    $user = User::factory()->create(['password' => bcrypt('right-password-1')]);
    $this->actingAs($user)->withSession(['2fa_verified' => true])->post('/settings/2fa/enable?lang=id', ['password' => 'wrong'])
        ->assertSessionHasErrors(['password' => 'Kata sandi itu tidak benar.']);

    $admin = noticeAdmin();   // nobody suspends their own account
    $this->actingAs($admin)->withSession(['2fa_verified' => true])->post('/admin/users/'.$admin->id.'/suspend?lang=de')
        ->assertSessionHasErrors(['user' => 'Dieses Konto kann nicht gesperrt werden.']);
});

test('no notice of these pages is written in English only', function () {
    $files = [...glob(app_path('Http/Controllers/*.php')), ...glob(app_path('Http/Controllers/A*/*.php')), ...glob(app_path('Http/Middleware/*.php'))];
    $bare = [];
    foreach ($files as $file) {
        preg_match_all("/(?:with\\('(?:status|success|error)',\\s*|withErrors\\(\\[[^\\]]*=>\\s*)'[A-Z][^']*'/", file_get_contents($file), $m);
        $bare = [...$bare, ...$m[0]];
    }
    expect($bare)->toBe([]);
    foreach (array_diff(Locales::codes(), ['en']) as $code) {
        $data = json_decode(file_get_contents(base_path("lang/{$code}.json")), true);
        foreach (['That password is not correct.', 'This account cannot be suspended.', 'This account cannot be deleted.', 'You were signed out because you were inactive for a while.',
            'Your account could not be deleted. Please contact support.', 'That image has too many pixels. Use a smaller one.'] as $key) {
            expect($data[$key] ?? $key)->not->toBe($key);
        }
    }
});

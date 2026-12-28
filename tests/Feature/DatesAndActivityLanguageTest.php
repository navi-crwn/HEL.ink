<?php

use App\Http\Controllers\ProfileController;
use App\Models\ActivityLog;
use App\Models\LoginHistory;
use App\Models\User;
use App\Support\ActivityText;
use Illuminate\Support\Facades\DB;

/** One activity row at a given UTC time. */
function activityAt(User $user, string $at, string $description): void
{
    DB::table('activity_logs')->insert(['user_id' => $user->id, 'action' => 'updated', 'model' => 'Profile', 'description' => $description, 'created_at' => $at, 'updated_at' => $at]);
}

test('sign-ins and activity are dated and written in the language and the timezone of the reader', function () {
    $user = User::factory()->create(['locale' => 'id', 'timezone' => 'Asia/Jakarta']);
    LoginHistory::create(['user_id' => $user->id, 'logged_in_at' => '2026-12-28 18:30:00', 'ip_address' => '203.0.113.7', 'provider' => 'password']);
    activityAt($user, '2026-12-28 18:31:00', 'Changed password');

    $settings = $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true])->withUnencryptedCookie('hop_lang', 'id')->get('/settings')->assertOk()->getContent();
    expect($settings)->toContain('29 Des 2026 pukul 01.30')->toContain('29 Des 2026 pukul 01.31')->toContain('Mengganti kata sandi')
        ->not->toContain('Dec 28, 2026')->not->toContain('Changed password');
    $launcher = $this->get('/dashboard')->assertOk()->getContent();
    expect($launcher)->toContain('title="29 Des 2026 pukul 01.31"')->toContain('Mengganti kata sandi')->not->toContain('Changed password');
});

test('the date filter of the activity log counts the days of the reader', function () {
    $user = User::factory()->create(['timezone' => 'Asia/Jakarta']);
    activityAt($user, '2026-12-27 16:59:00', 'the 27th in Jakarta');
    activityAt($user, '2026-12-27 17:00:00', 'the 28th in Jakarta');
    activityAt($user, '2026-12-28 17:00:00', 'the 29th in Jakarta');
    $page = fn (array $query) => $this->withoutVite()->actingAs($user)->withSession(['2fa_verified' => true])->get(route('settings', $query))->assertOk()->getContent();

    expect($page(['activity_from' => '2026-12-28', 'activity_to' => '2026-12-28']))->toContain('the 28th in Jakarta')->not->toContain('the 27th in Jakarta')->not->toContain('the 29th in Jakarta')
        ->and($page(['activity_from' => 'yesterday']))->toContain('the 27th in Jakarta');
});

test('every sentence the hub writes into the activity log is known in the reader\'s language', function () {
    $sources = [app_path('Http/Controllers/ProfileController.php'), ...glob(app_path('Http/Controllers/*/*.php'))];
    $written = 0;
    foreach ($sources as $file) {
        foreach (preg_grep('/ActivityLog::log\(/', file($file)) as $line) {
            $written++;
        }
    }
    $examples = ['Changed profile photo', 'Created password', 'Changed password', 'Ended all API keys with the password change: 3', 'Updated profile: name: A → B',
        'Made announcement 4: News', 'Changed announcement 4: News', 'Deleted announcement 4: News', 'Added the app filehop', 'Added the app again: filehop', 'Made a new secret for the app filehop',
        'Switched the app filehop off', 'Suspended by a@example.test', 'Reinstated by a@example.test', 'Gave the role admin to account 7', 'Took the role admin from account 7', 'Deleted account 7'];
    // Two of the calls write two sentences each. A new sentence needs a line here and in ActivityText.
    expect($written)->toBe(count($examples) - 2)->and(class_exists(ProfileController::class))->toBeTrue();
    foreach (['id', 'de', 'es', 'fr', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $locale) {
        app()->setLocale($locale);
        foreach ($examples as $text) {
            expect(ActivityText::of($text))->not->toBe($text)->not->toContain(':count')->not->toContain(':id')->not->toContain(':app');
        }
    }
    app()->setLocale('de');
    expect(ActivityText::of('Updated profile: name: Budi, S.Kom → Budi, email: asked to change a@example.test → b@example.test, not confirmed yet, username: @a → @b'))
        ->toBe('Profil geändert: Name: Budi, S.Kom → Budi, E-Mail: a@example.test → b@example.test, noch nicht bestätigt, Benutzername: @a → @b')
        ->and(ActivityText::of('Created link /l/spring'))->toBe('Created link /l/spring')
        ->and(ActivityText::of(null))->toBe('');
});

test('the log itself keeps the English sentence', function () {
    $user = User::factory()->create(['locale' => 'de']);
    app()->setLocale('de');
    $this->actingAs($user);
    ActivityLog::log('updated', 'Password', $user->id, 'Changed password');
    expect(ActivityLog::value('description'))->toBe('Changed password');
});

<?php

use App\Models\ActivityLog;
use App\Models\Announcement;
use App\Models\HopApp;
use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

/*
 * Every admin action of the hub's own /admin leaves a line in the admin's activity log, like suspending always did.
 */

beforeEach(function () {
    Queue::fake();
    $this->owner = User::factory()->owner()->create();
    $this->actingAs($this->owner)->withSession(['2fa_verified' => true]);
});

function aaLines(): array
{
    return ActivityLog::where('user_id', test()->owner->id)->orderBy('id')->get()->map(fn ($r) => $r->action.' '.$r->model.': '.$r->description)->all();
}

test('deleting an account is logged by number, without its name or address', function () {
    $user = User::factory()->create(['name' => 'Gone Person', 'email' => 'gone@example.com', 'username' => 'goneperson']);
    $this->delete(route('admin.users.destroy', $user))->assertRedirect(route('admin.users.index'));
    expect(aaLines())->toBe(['deleted User: Deleted account '.$user->id])
        ->and((int) ActivityLog::sole()->model_id)->toBe($user->id)
        ->and(json_encode(ActivityLog::all()))->not->toContain('gone@example.com')->not->toContain('Gone Person')->not->toContain('goneperson');
});

test('giving and taking a role is logged once, and not when nothing changed', function () {
    $user = User::factory()->create();
    foreach (['1', '1', '0', '0'] as $grant) {
        $this->post(route('admin.users.role', $user), ['role' => Role::ADMIN, 'grant' => $grant])->assertSessionHasNoErrors();
    }
    expect(aaLines())->toBe(['updated Role: Gave the role admin to account '.$user->id, 'updated Role: Took the role admin from account '.$user->id]);
});

test('a refused action leaves no line', function () {
    $this->delete(route('admin.users.destroy', $this->owner));
    expect(aaLines())->toBe([]);
});

test('announcements are logged', function () {
    $data = ['title' => 'Maintenance', 'body' => 'Tonight.', 'level' => Announcement::LEVELS[0]];
    $this->post(route('admin.announcements.store'), $data)->assertSessionHasNoErrors();
    $a = Announcement::sole();
    $this->put(route('admin.announcements.update', $a), ['title' => 'Later'] + $data)->assertSessionHasNoErrors();
    $this->delete(route('admin.announcements.destroy', $a));
    expect(aaLines())->toBe(["created Announcement: Made announcement {$a->id}: Maintenance", "updated Announcement: Changed announcement {$a->id}: Later", "deleted Announcement: Deleted announcement {$a->id}: Later"]);
});

test('apps are logged, never their secret', function () {
    $dir = sys_get_temp_dir().'/hop-log-'.bin2hex(random_bytes(4));
    mkdir($dir);
    file_put_contents($dir.'/.env', "APP_NAME=HOP\n");
    $this->app->useEnvironmentPath($dir); // the page writes to the hub's .env
    $this->withoutVite();
    $this->post(route('admin.apps.store'), ['slug' => 'payhop', 'url' => 'https://pay.example.test'])->assertOk();
    $this->post(route('admin.apps.rotate', 'payhop'));
    $this->post(route('admin.apps.status', 'payhop'), ['status' => 'off']);
    $this->post(route('admin.apps.status', 'payhop'), ['status' => 'on']);
    expect(aaLines())->toBe(['created App: Added the app payhop', 'updated App: Made a new secret for the app payhop', 'updated App: Switched the app payhop off', 'updated App: Switched the app payhop on'])
        ->and(implode('', aaLines()))->not->toContain(HopApp::where('slug', 'payhop')->sole()->secret);
    array_map('unlink', array_filter([$dir.'/.env', $dir.'/family.list'], 'is_file'));
    @rmdir($dir);
});

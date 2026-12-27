<?php

use App\Models\HopApp;
use App\Models\User;
use App\Support\AppRegistrar;
use Illuminate\Support\Facades\Schema;

/*
 * Adding an app to a hub without tinker: php artisan hop:app-add / hop:app-remove / hop:apps and
 * Admin → Apps. They write the registry row (with the app's own icon, colour and order), its secret, the hub's .env
 * and family.list.
 */

const REG_SHARED = 'shared-secret-that-is-long-enough-1234567890';

beforeEach(function () {
    config()->set('hop.sso_secret', REG_SHARED);
    config()->set('hop.hub_url', 'http://localhost:8000');
    $this->envDir = sys_get_temp_dir().'/hop-reg-'.bin2hex(random_bytes(4));
    mkdir($this->envDir);
    file_put_contents($this->envDir.'/.env', "APP_NAME=HOP\nNOTEHOP_URL=\"\"\nNOTEHOP_ENABLED=false\n#HOP_CONTROL_URL=https://imperium.example.com\n");
    $this->app->useEnvironmentPath($this->envDir);
});

afterEach(function () {
    foreach (glob($this->envDir.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
        if (is_file($f)) {
            unlink($f);
        }
    }
    @rmdir($this->envDir);
});

function regEnv(object $t): string
{
    return (string) file_get_contents($t->envDir.'/.env');
}

test('hop:app-add registers NoteHop with its own secret, switches it on in .env and writes family.list', function () {
    $this->artisan('hop:app-add', ['slug' => 'notehop', '--url' => 'http://localhost:8085/', '--dir' => '/srv/hop/notehop', '--port' => '8085'])
        ->assertSuccessful()
        ->expectsOutputToContain('Added NoteHop');

    $row = HopApp::where('slug', 'notehop')->first();
    expect($row)->not->toBeNull()
        ->and($row->url)->toBe('http://localhost:8085')
        ->and(strlen($row->secret))->toBe(64)
        ->and($row->secret)->not->toBe(REG_SHARED)
        ->and($row->icon)->toBe('note')
        ->and($row->can('events'))->toBeTrue()
        ->and($row->status)->toBe('active');
    expect(regEnv($this))->toContain("NOTEHOP_URL=http://localhost:8085\n")->toContain("NOTEHOP_ENABLED=true\n")
        ->and(substr_count(regEnv($this), 'NOTEHOP_URL='))->toBe(1);
    expect(AppRegistrar::family())->toHaveKey('notehop')
        ->and(AppRegistrar::family()['notehop'])->toBe(['port' => '8085', 'dir' => '/srv/hop/notehop'])
        ->and(AppRegistrar::family())->toHaveKey('hub');
});

test('running it again keeps the secret; --rotate makes a new one and the old one works for an hour', function () {
    $this->artisan('hop:app-add', ['slug' => 'filehop', '--url' => 'http://localhost:8095'])->assertSuccessful();
    $first = HopApp::where('slug', 'filehop')->first()->secret;

    $this->artisan('hop:app-add', ['slug' => 'filehop', '--url' => 'http://127.0.0.1:8095'])->assertSuccessful();
    $row = HopApp::where('slug', 'filehop')->first();
    expect($row->secret)->toBe($first)->and($row->url)->toBe('http://127.0.0.1:8095');

    $this->artisan('hop:app-add', ['slug' => 'filehop', '--rotate' => true])->assertSuccessful();
    $row->refresh();
    expect($row->secret)->not->toBe($first)
        ->and($row->secrets())->toContain($first)
        ->and($row->secret_prev_until->isFuture())->toBeTrue();
});

test('PayHop gets its own icon, colour and order, not FileHop\'s', function () {
    $this->artisan('hop:app-add', ['slug' => 'payhop', '--url' => 'http://localhost:8105'])->assertSuccessful();
    $row = HopApp::where('slug', 'payhop')->first();
    expect($row->icon)->toBe('pay')->and($row->color)->toBe('teal')->and($row->sort_order)->toBe(60);
});

test('LinkHop, BioHop and PixelHop use the shared secret; --print-secret prints only the secret', function () {
    $this->artisan('hop:app-add', ['slug' => 'biohop', '--url' => 'http://localhost:8002', '--print-secret' => true])
        ->expectsOutput(REG_SHARED)
        ->doesntExpectOutputToContain('Added')
        ->assertSuccessful();
    expect(HopApp::where('slug', 'biohop')->first()->secret)->toBe(REG_SHARED)
        ->and(regEnv($this))->toContain("BIOHOP_ENABLED=true\n");

    $this->artisan('hop:app-add', ['slug' => 'pixelhop', '--url' => 'http://localhost:8080', '--rotate' => true])->assertSuccessful();
    expect(HopApp::where('slug', 'pixelhop')->first()->secret)->toBe(REG_SHARED);
});

test('Imperium becomes a hidden admin client and the hub learns its address', function () {
    $this->artisan('hop:app-add', ['slug' => 'imperium', '--url' => 'http://localhost:8090'])->assertSuccessful();
    $row = HopApp::where('slug', 'imperium')->first();
    expect($row->hidden)->toBeTrue()->and($row->can('admin_client'))->toBeTrue()->and(strlen($row->secret))->toBe(64)
        ->and(regEnv($this))->toContain("HOP_CONTROL_URL=http://localhost:8090\n")
        ->and(regEnv($this))->not->toContain('#HOP_CONTROL_URL');
});

test('unknown apps, bad addresses and short secrets are refused and write nothing', function () {
    $this->artisan('hop:app-add', ['slug' => 'bio', '--url' => 'http://localhost:1'])->assertFailed();
    $this->artisan('hop:app-add', ['slug' => 'notehop', '--url' => 'localhost:8085'])->assertFailed();
    $this->artisan('hop:app-add', ['slug' => 'notehop', '--url' => 'http://localhost:8085', '--secret' => 'short'])->assertFailed();
    $this->artisan('hop:app-add', ['slug' => 'notehop'])->assertFailed();
    expect(HopApp::count())->toBe(0)->and(regEnv($this))->toContain("NOTEHOP_ENABLED=false\n");
});

test('hop:app-remove switches the app off, says so in .env and drops it from family.list', function () {
    $this->artisan('hop:app-add', ['slug' => 'notehop', '--url' => 'http://localhost:8085', '--dir' => '/srv/hop/notehop', '--port' => '8085'])->assertSuccessful();
    $this->artisan('hop:app-remove', ['slug' => 'notehop'])->assertSuccessful()->expectsOutputToContain('switched off');

    expect(HopApp::where('slug', 'notehop')->first()->status)->toBe('off')
        ->and(regEnv($this))->toContain("NOTEHOP_ENABLED=false\n")
        ->and(AppRegistrar::family())->not->toHaveKey('notehop');

    $this->artisan('hop:app-remove', ['slug' => 'notehop', '--delete' => true])->assertSuccessful();
    expect(HopApp::where('slug', 'notehop')->exists())->toBeFalse();
});

test('hop:apps lists the registered apps', function () {
    foreach (array_keys(config('hop.apps')) as $slug) {
        config()->set("hop.apps.{$slug}.enabled", false);
    }
    config()->set('hop.control_url', '');
    $this->artisan('hop:apps')->expectsOutputToContain('No apps yet')->assertSuccessful();
    $this->artisan('hop:app-add', ['slug' => 'notehop', '--url' => 'http://localhost:8085'])->assertSuccessful();
    $this->artisan('hop:apps')->expectsOutputToContain('http://localhost:8085')->assertSuccessful();
});

test('the hub creates the moderation tables LinkHop and BioHop share', function () {
    foreach (['ip_bans', 'domain_blacklist', 'abuse_reports', 'abuse_flags'] as $table) {
        expect(Schema::hasTable($table))->toBeTrue("{$table} is missing");
    }
    expect(Schema::hasColumn('abuse_reports', 'source'))->toBeTrue();
});

test('Admin → Apps: the owner adds NoteHop and sees its secret once, with the installer commands', function () {
    $owner = User::factory()->owner()->create();
    $page = $this->withoutVite()->actingAs($owner)->withSession(['2fa_verified' => true]);

    $page->get('/admin/apps')->assertOk()->assertSee(__('admin-apps.add_title'));
    $html = $page->post('/admin/apps', ['slug' => 'notehop', 'url' => 'http://localhost:8085'])->assertOk()->getContent();
    $row = HopApp::where('slug', 'notehop')->first();
    expect($html)->toContain($row->secret)
        ->toContain('--hub-secret')
        ->toContain('--hub-dir');

    // Not on the next page view.
    $page->get('/admin/apps')->assertOk()->assertDontSee($row->secret)->assertSee('http://localhost:8085');

    $old = $row->secret;
    $html = $page->post('/admin/apps/notehop/rotate')->assertOk()->getContent();
    $row->refresh();
    expect($row->secret)->not->toBe($old)->and($html)->toContain($row->secret);

    $page->post('/admin/apps/notehop/status', ['status' => 'off'])->assertRedirect('/admin/apps');
    expect($row->fresh()->status)->toBe('off');
    $page->post('/admin/apps/notehop/status', ['status' => 'on'])->assertRedirect('/admin/apps');
    expect($row->fresh()->status)->toBe('active');
});

test('Admin → Apps: admins can look, only the owner changes anything; members are kept out', function () {
    $admin = User::factory()->admin()->create();
    $this->withoutVite()->actingAs($admin)->withSession(['2fa_verified' => true])->get('/admin/apps')->assertOk()->assertSee(__('admin-apps.owner_only_note'));
    $this->actingAs($admin)->withSession(['2fa_verified' => true])->post('/admin/apps', ['slug' => 'notehop', 'url' => 'http://localhost:8085'])->assertForbidden();
    expect(HopApp::count())->toBe(0);

    $this->actingAs(User::factory()->create())->withSession(['2fa_verified' => true])->get('/admin/apps')->assertForbidden();
});

test('Admin → Apps is translated', function () {
    $owner = User::factory()->owner()->create();
    $this->withoutVite()->actingAs($owner)->withSession(['2fa_verified' => true])->get('/admin/apps?lang=id')->assertOk()->assertSee('Tambah aplikasi');
    foreach (['de', 'es', 'fr', 'id', 'ja', 'pt-BR', 'ru', 'zh-CN'] as $loc) {
        expect(array_keys(require lang_path("{$loc}/admin-apps.php")))->toBe(array_keys(require lang_path('en/admin-apps.php')));
    }
});

test('Admin → Apps: a status other than on or off changes nothing', function () {
    $owner = User::factory()->owner()->create();
    $this->artisan('hop:app-add', ['slug' => 'linkhop', '--url' => 'http://localhost:8001'])->assertSuccessful();
    $before = file_get_contents($this->envDir.'/.env');

    $this->actingAs($owner)->withSession(['2fa_verified' => true])
        ->post('/admin/apps/linkhop/status', ['status' => 'restart'])
        ->assertSessionHasErrors('status');
    $this->actingAs($owner)->withSession(['2fa_verified' => true])
        ->post('/admin/apps/linkhop/status', [])
        ->assertSessionHasErrors('status');

    expect(HopApp::where('slug', 'linkhop')->first()?->status)->toBe('active')
        ->and(file_get_contents($this->envDir.'/.env'))->toBe($before);
});

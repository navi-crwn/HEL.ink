<?php

use App\Models\LoginHistory;
use App\Models\User;
use App\Services\GeoIpService;
use App\Services\LoginRecorder;
use App\Services\ProxyDetectionService;
use App\Support\HubDashboard;
use App\Support\OutsideLookups;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/*
| The IP address of a sign-in goes to an outside service only when the operator switched that service on by name
| (SEND_VISITOR_IP_TO_...). The place comes from a local file; without it the place is unknown and nothing breaks.
*/
const SA_IP = '8.8.4.4';
const SA_SWITCHES = ['freeipapi', 'ipapi', 'ipapico', 'ipinfo', 'abstractapi', 'proxycheck', 'iphub', 'ipqualityscore', 'vpnapi'];

function saSignIn(string $ip = SA_IP, ?User $user = null): LoginHistory
{
    config(['queue.default' => 'sync']);
    $user ??= User::factory()->create();
    app(LoginRecorder::class)->record($user, $ip, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) Firefox/120.0');

    return LoginHistory::where('user_id', $user->id)->latest('id')->first();
}

function saHosts(): array
{
    return collect(Http::recorded())->map(fn ($pair) => parse_url($pair[0]->url(), PHP_URL_HOST))->unique()->values()->all();
}

beforeEach(fn () => config([
    'services.geolite.city_db' => null, 'services.geolite.asn_db' => null,
    'services.ipinfo.api_key' => 'k', 'services.abstractapi.api_key' => 'k', 'services.proxycheck.api_key' => 'k',
    'services.iphub.api_key' => 'k', 'services.ipqualityscore.api_key' => 'k',
]));

test('a sign-in asks no outside service, also when keys are filled in', function () {
    Http::fake();
    $row = saSignIn();

    expect(saHosts())->toBe([])->and($row->country)->toBeNull()->and($row->is_proxy)->toBeFalse();
});

test('each service has its own switch and is asked only when that one is on', function (string $service, string $host) {
    Http::fake(['*' => Http::response(['countryCode' => 'DE', 'status' => 'success', 'success' => true, SA_IP => ['proxy' => 'no']])]);
    config(['services.visitor_lookups.'.$service => true]);
    saSignIn();

    expect(saHosts())->toBe([$host]);
})->with([
    ['freeipapi', 'freeipapi.com'], ['ipapi', 'ip-api.com'], ['ipapico', 'ipapi.co'], ['ipinfo', 'ipinfo.io'],
    ['abstractapi', 'ipgeolocation.abstractapi.com'], ['proxycheck', 'proxycheck.io'], ['iphub', 'v2.api.iphub.info'],
    ['ipqualityscore', 'ipqualityscore.com'], ['vpnapi', 'vpnapi.io'],
]);

test('every switch is off in a fresh install and named in .env.example', function () {
    expect(array_keys(config('services.visitor_lookups')))->toBe(SA_SWITCHES)
        ->and(array_keys(OutsideLookups::NAMES))->toBe(SA_SWITCHES)
        ->and(array_filter(config('services.visitor_lookups')))->toBe([])
        ->and(preg_match_all('/^SEND_VISITOR_IP_TO_\w+=false$/m', file_get_contents(base_path('.env.example'))))->toBe(count(SA_SWITCHES));
});

test('the place comes from the local file, also through a symbolic link', function () {
    Http::fake();
    $dir = storage_path('framework/testing/geo-'.uniqid());
    File::ensureDirectoryExists($dir);
    symlink(base_path('tests/fixtures/city-test.mmdb'), $dir.'/city.mmdb');
    symlink(base_path('tests/fixtures/asn-test.mmdb'), $dir.'/asn.mmdb');
    config(['services.geolite.city_db' => $dir.'/city.mmdb', 'services.geolite.asn_db' => $dir.'/asn.mmdb']);
    $row = saSignIn('203.0.113.7');

    expect($row)->country->toBe('ID')->city->toBe('Jakarta')->provider->toBe('Telkom Indonesia')
        ->and(HubDashboard::place($row))->toBe('Jakarta, Indonesia')->and(saHosts())->toBe([]);
    $this->actingAs($row->user)->get('/settings')->assertOk()->assertSee('Jakarta')->assertSee('https://db-ip.com');
    File::deleteDirectory($dir);
});

test('a missing, dangling or broken file only means that the place is unknown', function (string $kind) {
    Http::fake();
    $dir = storage_path('framework/testing/geo-'.uniqid());
    File::ensureDirectoryExists($dir);
    if ($kind === 'dangling') {
        symlink($dir.'/gone.mmdb', $dir.'/city.mmdb');
    } elseif ($kind === 'broken') {
        file_put_contents($dir.'/city.mmdb', 'not a database');
    }
    config(['services.geolite.city_db' => $dir.'/city.mmdb', 'services.geolite.asn_db' => $dir.'/asn.mmdb']);
    $user = User::factory()->create();
    $user->forceFill(['last_login_country' => 'DE', 'last_login_city' => 'Berlin'])->save();
    $row = saSignIn(SA_IP, $user);

    expect(saHosts())->toBe([])->and($row)->country->toBeNull()->city->toBeNull()->is_proxy->toBeFalse()->ip_address->toBe(SA_IP)
        ->and(HubDashboard::place($row))->toBeNull()
        ->and($user->fresh())->last_login_city->toBeNull()->last_login_country->toBeNull();
    $this->actingAs($user)->get('/settings')->assertOk()->assertSee(SA_IP)->assertDontSee('https://db-ip.com');
    $this->actingAs($user)->get('/dashboard')->assertOk()->assertSee('Unknown location');
    File::deleteDirectory($dir);
})->with(['missing', 'dangling', 'broken']);

test('the default paths and the two .env names', function () {
    $services = fn () => require config_path('services.php');
    expect($services()['geolite'])->toBe(['city_db' => storage_path('app/GeoLite2-City.mmdb'), 'asn_db' => storage_path('app/GeoLite2-ASN.mmdb')]);
    $_SERVER['GEOLITE_CITY_DB'] = '/srv/linkhop/city.mmdb';
    $_SERVER['GEOLITE_ASN_DB'] = '/srv/linkhop/asn.mmdb';
    try {
        expect($services()['geolite'])->toBe(['city_db' => '/srv/linkhop/city.mmdb', 'asn_db' => '/srv/linkhop/asn.mmdb']);
    } finally {
        unset($_SERVER['GEOLITE_CITY_DB'], $_SERVER['GEOLITE_ASN_DB']);
    }
});

test('the address is in no log line and no cache key, with every service on and failing', function () {
    config(['services.visitor_lookups' => array_fill_keys(SA_SWITCHES, true), 'cache.default' => 'database']);
    Http::fake(fn ($request) => throw new RuntimeException('cURL error 28 for '.$request->url()));
    $lines = new ArrayObject;
    Log::listen(fn ($event) => $lines->append($event->message.' '.json_encode($event->context)));
    app(GeoIpService::class)->details(SA_IP);
    app(ProxyDetectionService::class)->detect(SA_IP);

    expect($lines->count())->toBeGreaterThan(0)->and(implode("\n", $lines->getArrayCopy()))->not->toContain(SA_IP)
        ->and(DB::table('cache')->count())->toBeGreaterThan(0)
        ->and(DB::table('cache')->get()->map(fn ($r) => $r->key.' '.$r->value)->implode("\n"))->not->toContain(SA_IP);
});

test('the privacy page says no outside service is asked, and names each one that is switched on', function () {
    $this->get('/privacy')->assertOk()->assertSee('We do not send the IP address of a sign-in to outside lookup services.')->assertDontSee('This hub sends the IP address');
    config(['services.visitor_lookups.ipinfo' => true, 'services.visitor_lookups.vpnapi' => true]);
    $this->get('/privacy')->assertOk()->assertSee('whether it uses a VPN or proxy: ipinfo.io, vpnapi.io.')->assertDontSee('We do not send the IP address of a sign-in');
});

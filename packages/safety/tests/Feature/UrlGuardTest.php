<?php

use Hop\Safety\UrlGuard;

/** A guard whose DNS answers come from a fixed table instead of the network. */
function fakeGuard(array $dns): UrlGuard
{
    return new class($dns) extends UrlGuard
    {
        public int $lookups = 0;

        public function __construct(private array $dns) {}

        protected function resolveHost(string $host): array
        {
            $this->lookups++;

            return filter_var($host, FILTER_VALIDATE_IP) ? [$host] : ($this->dns[$host] ?? []);
        }
    };
}

test('resolve returns the validated target with scheme, host, port and public ips', function () {
    $guard = fakeGuard(['Example.com' => ['93.184.216.34', '2606:2800:220:1::1', '93.184.216.34']]);

    expect($guard->resolve('https://Example.com/path?q=1'))->toBe([
        'scheme' => 'https',
        'host' => 'example.com',
        'port' => 443,
        'ips' => ['93.184.216.34', '2606:2800:220:1::1'],
    ]);
    expect($guard->resolve('http://Example.com:8080/')['port'])->toBe(8080);
    expect($guard->resolve('http://Example.com/')['port'])->toBe(80);
});

test('resolve resolves the host exactly once', function () {
    $guard = fakeGuard(['example.com' => ['93.184.216.34']]);
    $guard->resolve('https://example.com/');
    expect($guard->lookups)->toBe(1);
    $guard->isSafe('https://example.com/');
    expect($guard->lookups)->toBe(2);
});

test('resolve refuses what isSafe refuses', function () {
    $guard = fakeGuard([
        'internal.example' => ['10.0.0.5'],
        'mixed.example' => ['93.184.216.34', '127.0.0.1'],
        'meta.example' => ['169.254.169.254'],
        'v6.example' => ['::1'],
        'public.example' => ['93.184.216.34'],
    ]);

    foreach ([
        null, '', 'not a url', '/relative', 'ftp://public.example/', 'javascript://public.example/',
        'https://internal.example/', 'https://mixed.example/', 'https://meta.example/', 'https://v6.example/',
        'https://unknown.example/', 'http://127.0.0.1/', 'http://[::1]/', 'http://10.1.2.3/', 'http://169.254.169.254/latest/meta-data/',
    ] as $url) {
        expect($guard->resolve($url))->toBeNull((string) $url);
        expect($guard->isSafe($url))->toBeFalse((string) $url);
    }
    expect($guard->isSafe('https://public.example/'))->toBeTrue();
});

test('isSafe keeps its answers for ip literals', function () {
    $guard = new UrlGuard;
    expect($guard->isSafe('http://93.184.216.34/'))->toBeTrue();
    expect($guard->isSafe('http://127.0.0.1/admin'))->toBeFalse();
    expect($guard->isSafe('http://[::1]/'))->toBeFalse();
    expect($guard->resolve('http://93.184.216.34:81/x'))->toBe(['scheme' => 'http', 'host' => '93.184.216.34', 'port' => 81, 'ips' => ['93.184.216.34']]);
    expect($guard->resolve('http://[2606:2800:220:1::1]/')['host'])->toBe('2606:2800:220:1::1');
});

test('curlResolve puts every validated address into one entry, so no address is dropped', function () {
    $guard = fakeGuard(['example.com' => ['93.184.216.34', '2606:2800:220:1::1']]);
    $target = $guard->resolve('https://example.com:8443/x');

    expect($guard->curlResolve($target))->toBe([
        'example.com:8443:93.184.216.34,[2606:2800:220:1::1]',
    ]);
});

test('a host that changes its answer after resolve cannot change the pinned addresses', function () {
    $dns = ['rebind.example' => ['93.184.216.34']];
    $guard = new class($dns) extends UrlGuard
    {
        public function __construct(public array $dns) {}

        protected function resolveHost(string $host): array
        {
            return $this->dns[$host] ?? [];
        }
    };
    $target = $guard->resolve('https://rebind.example/');
    $guard->dns['rebind.example'] = ['127.0.0.1'];

    expect($guard->curlResolve($target))->toBe(['rebind.example:443:93.184.216.34']);
    expect($guard->isSafe('https://rebind.example/'))->toBeFalse();
});

test('resolve refuses carrier-grade NAT and the other ranges that are not global', function (string $ip) {
    expect(fakeGuard(['tailnet.example' => [$ip]])->resolve('https://tailnet.example/'))->toBeNull();
})->with(['100.64.0.1', '100.100.100.100', '198.18.0.1', '192.0.0.8', '0.0.0.0', '240.0.0.1', '255.255.255.255', '224.0.0.1', '239.255.255.250']);

test('an ipv6 address that carries a private ipv4 one is refused', function (string $ip) {
    expect(fakeGuard(['inside.example' => [$ip]])->resolve('https://inside.example/'))->toBeNull();
})->with([
    'mapped' => '::ffff:10.0.0.1',
    'NAT64 to this machine' => '64:ff9b::7f00:1',
    'NAT64 to the metadata address' => '64:ff9b::a9fe:a9fe',
    'local NAT64' => '64:ff9b:1::a00:1',
    '6to4' => '2002:a00:1::1',
    '6to4 to a tailnet' => '2002:6440:1::1',
    'link-local' => 'fe80::1',
    'unique local' => 'fd7a:115c:a1e0::1',
    'unspecified' => '::',
]);

test('an ipv6 address outside the public range is refused', function (string $ip) {
    expect(fakeGuard(['odd.example' => [$ip]])->resolve('https://odd.example/'))->toBeNull();
})->with([
    'multicast' => 'ff02::1',
    'multicast for everybody' => 'ff0e::1',
    'site-local' => 'fec0::1',
    'IPv4 in the old form' => '::7f00:1',
    'documentation' => '3fff::1',
    'not handed out' => '4000::1',
]);

test('public addresses still pass', function (string $ip) {
    expect(fakeGuard(['public.example' => [$ip]])->resolve('https://public.example/'))->not->toBeNull();
})->with(['8.8.8.8', '100.63.255.255', '100.128.0.1', '172.217.0.1', '223.255.255.1', '2606:4700:4700::1111', '3ffe::1', '2a00:1450:4001:80b::200e', 'NAT64 to a public address' => '64:ff9b::808:808']);

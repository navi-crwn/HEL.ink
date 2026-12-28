<?php

use Hop\Safety\ClientAddress;

test('an ipv6 network counts as one visitor and an ipv4 address as another', function (?string $address, string $group) {
    expect(ClientAddress::group($address))->toBe($group);
})->with([
    ['203.0.113.7', '203.0.113.7'],
    ['2001:db8:1:2::5', '2001:db8:1:2::/64'],
    ['2001:db8:1:2:ffff::9', '2001:db8:1:2::/64'],
    ['2001:db8:1:3::5', '2001:db8:1:3::/64'],
    ['2001:db8:1:2::/64', '2001:db8:1:2::/64'],
    ['::ffff:192.0.2.1', '192.0.2.1'],
    ['not an address', 'not an address'],
    [null, ''],
]);

test('same() compares visitors, and nothing equals an empty address', function () {
    expect(ClientAddress::same('2001:db8:1:2::5', '2001:db8:1:2::6'))->toBeTrue()
        ->and(ClientAddress::same('::ffff:192.0.2.1', '192.0.2.1'))->toBeTrue()
        ->and(ClientAddress::same('192.0.2.1', '192.0.2.2'))->toBeFalse()
        ->and(ClientAddress::same('', null))->toBeFalse();
});

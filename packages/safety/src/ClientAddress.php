<?php

namespace Hop\Safety;

/**
 * Who an address counts as, for limits and bans. An IPv6 connection has a whole /64 to itself, so its addresses are one
 * visitor; an IPv4 address is one visitor, also when it is written the IPv6 way (::ffff:192.0.2.1).
 *
 * Use group() for every limiter key and same() to match a ban. Keep the full address where a person reads it.
 */
final class ClientAddress
{
    /** "203.0.113.7", or "2001:db8:1:2::/64". Text that is not an address comes back as it is. Takes its own answers too. */
    public static function group(?string $address): string
    {
        $address = trim((string) $address);
        $ip = str_ends_with($address, '/64') ? substr($address, 0, -3) : $address;
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return $address;
        }
        $packed = (string) inet_pton($ip);
        if (str_starts_with($packed, str_repeat("\0", 10)."\xFF\xFF")) {
            return (string) inet_ntop(substr($packed, 12));
        }

        return inet_ntop(substr($packed, 0, 8).str_repeat("\0", 8)).'/64';
    }

    public static function same(?string $a, ?string $b): bool
    {
        $group = self::group($a);

        return $group !== '' && $group === self::group($b);
    }
}

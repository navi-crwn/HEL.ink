<?php

namespace Hop\Safety;

/**
 * Guards server-side (outbound) HTTP fetches against SSRF.
 *
 * A URL is only considered safe when it uses http/https and every IP its
 * host resolves to is a publicly routable address. This blocks requests to
 * loopback, private, link-local and other reserved ranges — including cloud
 * metadata endpoints such as 169.254.169.254.
 */
class UrlGuard
{
    /**
     * Determine whether the given URL is safe to fetch from the server.
     *
     * This only answers yes or no. A client that resolves the host again when
     * it connects can still be handed a different address (DNS rebinding); to
     * close that gap use resolve() and connect to the addresses it returns.
     */
    public function isSafe(?string $url): bool
    {
        return $this->resolve($url) !== null;
    }

    /**
     * Resolve and validate a URL once, and return the target to connect to.
     *
     * Returns null when the URL is not safe (see isSafe()). Otherwise the
     * array has the scheme, the host (lower case, without IPv6 brackets), the
     * port (the scheme's default when the URL has none) and the public IP
     * addresses the host resolved to. Connect to those addresses, not to the
     * host name again, for example with curlResolve() and CURLOPT_RESOLVE:
     *
     *     $target = $guard->resolve($url);
     *     if ($target === null) { abort(422); }
     *     Http::withOptions(['curl' => [CURLOPT_RESOLVE => $guard->curlResolve($target)]])->get($url);
     *
     * Redirects must be followed manually, calling resolve() for every hop.
     *
     * @return array{scheme: string, host: string, port: int, ips: array<int, string>}|null
     */
    public function resolve(?string $url): ?array
    {
        if (! is_string($url) || $url === '') {
            return null;
        }
        $parts = parse_url($url);
        if ($parts === false || empty($parts['scheme']) || empty($parts['host'])) {
            return null;
        }
        $scheme = strtolower($parts['scheme']);
        if (! in_array($scheme, ['http', 'https'], true)) {
            return null;
        }
        $host = $parts['host'];
        // Strip IPv6 brackets, e.g. [::1]
        $host = trim($host, '[]');
        $ips = array_values(array_unique($this->resolveHost($host)));
        if ($ips === []) {
            return null;
        }
        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                return null;
            }
        }

        return [
            'scheme' => $scheme,
            'host' => strtolower($host),
            'port' => (int) ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)),
            'ips' => $ips,
        ];
    }

    /**
     * The CURLOPT_RESOLVE entries that pin a connection to the addresses
     * resolve() validated: one "host:port:address1,address2" entry. All the
     * addresses go into a single entry because libcurl keeps only the last
     * entry for a host and port, which would drop the other addresses and
     * leave a v4-only machine with an IPv6-only pin.
     *
     * @param  array{host: string, port: int, ips: array<int, string>}  $target
     * @return array<int, string>
     */
    public function curlResolve(array $target): array
    {
        $addresses = array_map(
            fn (string $ip): string => str_contains($ip, ':') ? '['.$ip.']' : $ip,
            $target['ips'],
        );

        return [$target['host'].':'.$target['port'].':'.implode(',', $addresses)];
    }

    /**
     * Resolve a host (or IP literal) to a list of IP addresses.
     *
     * @return array<int, string>
     */
    protected function resolveHost(string $host): array
    {
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            return [$host];
        }
        $ips = [];
        $records = @dns_get_record($host, DNS_A + DNS_AAAA);
        if (is_array($records)) {
            foreach ($records as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }
        if ($ips === []) {
            $resolved = gethostbyname($host);
            if ($resolved !== $host && filter_var($resolved, FILTER_VALIDATE_IP)) {
                $ips[] = $resolved;
            }
        }

        return $ips;
    }

    /**
     * Whether an IP is a publicly routable address (not private, reserved, shared or used for tests).
     *
     * GLOBAL_RANGE also refuses the ranges the two older flags let through, such as 100.64.0.0/10 (carrier-grade NAT,
     * where Tailscale lives) and 198.18.0.0/15. An IPv6 address that carries an IPv4 one is judged by both.
     */
    protected function isPublicIp(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE | FILTER_FLAG_GLOBAL_RANGE)) {
            return false;
        }
        $inside = self::embeddedIpv4($ip);
        if ($inside !== null) {
            return $this->isPublicIp($inside);
        }
        // What PHP's flags leave open: multicast (224.0.0.0/4, ff00::/8), the old site-local and IPv4-compatible forms
        // (fec0::/10, ::a.b.c.d) and ranges nobody has handed out. Public IPv6 is 2000::/3 without the examples in 3fff::/20.
        $bytes = (string) inet_pton($ip);
        $first = ord($bytes[0]);
        if (strlen($bytes) === 4) {
            return $first >> 4 !== 14;
        }

        return $first >> 5 === 1 && ! (str_starts_with($bytes, "\x3F\xFF") && ord($bytes[2]) >> 4 === 0);
    }

    /**
     * The IPv4 address inside an IPv6 one that a NAT64 gateway (64:ff9b::/96, 64:ff9b:1::/48) or a 6to4 relay (2002::/16)
     * would forward to, or that is only written the IPv6 way (::ffff:10.0.0.1). Null for every other address.
     */
    private static function embeddedIpv4(string $ip): ?string
    {
        $bytes = (string) inet_pton($ip);
        if (strlen($bytes) !== 16) {
            return null;
        }
        $offset = match (true) {
            str_starts_with($bytes, str_repeat("\0", 10)."\xFF\xFF"),
            str_starts_with($bytes, "\x00\x64\xFF\x9B".str_repeat("\0", 8)),
            str_starts_with($bytes, "\x00\x64\xFF\x9B\x00\x01") => 12,
            str_starts_with($bytes, "\x20\x02") => 2,
            default => null,
        };

        return $offset === null ? null : (string) inet_ntop(substr($bytes, $offset, 4));
    }
}

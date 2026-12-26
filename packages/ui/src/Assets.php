<?php

namespace Hop\Ui;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Vite;

/**
 * The HOP family asset manifest (https://hel.ink/hop-assets/apps.json): fonts,
 * floating tiles and every app's marks, each with an SRI hash. Read from the hub so
 * a new asset version reaches every app without a release; cached for five minutes.
 * When the hub cannot be reached, the copy bundled with this package is used, so a
 * page never breaks because hel.ink is slow.
 *
 * A self-hosted hub serves the same files under its own /hop-assets/. With
 * `hop-ui.assets.local_base` set (for example "/hop-assets/"), every URL under
 * https://hel.ink/hop-assets/ points there instead; the integrity hashes stay the
 * same because the files are the same. Unset: the URLs are left as they are.
 */
final class Assets
{
    public const URL = 'https://hel.ink/hop-assets/apps.json';

    /** Where the published files live; local_base replaces this prefix. */
    public const PUBLIC_BASE = 'https://hel.ink/hop-assets/';

    /** @return array{version: string, base: string, assets: array<string, array{url: string, integrity: string}>, apps: list<array<string, mixed>>} */
    public static function manifest(): array
    {
        if (! (bool) config('hop-ui.assets.remote', ! app()->runningUnitTests())) {
            return self::localize(self::bundled());
        }

        try {
            return self::localize(self::remote());
        } catch (\Throwable) {
            // The cache store itself is down (a database cache during an outage): the error page still draws.
            return self::localize(self::bundled());
        }
    }

    /**
     * The manifest with its hel.ink URLs moved to `hop-ui.assets.local_base`, when that is set.
     *
     * @param  array<string, mixed>  $manifest
     * @return array<string, mixed>
     */
    public static function localize(array $manifest): array
    {
        $base = config('hop-ui.assets.local_base');
        if (! is_string($base) || trim($base) === '') {
            return $manifest;
        }
        $base = rtrim(trim($base), '/').'/';
        array_walk_recursive($manifest, function (mixed &$value) use ($base) {
            if (is_string($value) && str_starts_with($value, self::PUBLIC_BASE)) {
                $value = $base.substr($value, strlen(self::PUBLIC_BASE));
            }
        });

        return $manifest;
    }

    /** scheme://host[:port] of an absolute asset URL, for a preconnect hint; null for a same-host path. */
    public static function origin(string $url): ?string
    {
        $p = parse_url($url);
        if (! isset($p['scheme'], $p['host'])) {
            return null;
        }

        return $p['scheme'].'://'.$p['host'].(isset($p['port']) ? ':'.$p['port'] : '');
    }

    /** @return array<string, mixed> */
    private static function remote(): array
    {
        return Cache::remember('hop-ui:assets', 300, function () {
            try {
                $res = Http::timeout(2)->connectTimeout(1)->acceptJson()->get((string) config('hop-ui.assets.url', self::URL));
                $data = $res->ok() ? $res->json() : null;
                if (is_array($data) && isset($data['assets'], $data['apps'])) {
                    return $data;
                }
            } catch (\Throwable $e) {
                Log::warning('hop-ui: asset manifest unavailable, using the bundled copy', ['error' => $e->getMessage()]);
            }

            return self::bundled();
        });
    }

    /** @return array<string, mixed> */
    public static function bundled(): array
    {
        static $copy = null;

        return $copy ??= json_decode((string) file_get_contents(__DIR__.'/../resources/hop-assets/apps.json'), true, flags: JSON_THROW_ON_ERROR);
    }

    /** @return array{url: string, integrity: string}|null */
    public static function asset(string $key): ?array
    {
        return self::manifest()['assets'][$key] ?? null;
    }

    /** Public apps in family order, the current one marked. @return list<array<string, mixed>> */
    public static function family(?string $current = null): array
    {
        $current ??= (string) config('hop.current', '');
        $out = [];
        foreach (self::manifest()['apps'] as $app) {
            if (empty($app['public'])) {
                continue;
            }
            $app['current'] = $app['slug'] === $current;
            $out[] = $app;
        }

        return $out;
    }

    /** The CSP nonce Vite uses, when the app sets one. */
    public static function nonce(): ?string
    {
        return class_exists(Vite::class) ? Vite::cspNonce() : null;
    }
}

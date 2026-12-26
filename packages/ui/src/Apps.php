<?php

namespace Hop\Ui;

/**
 * The apps in config/hop.php as plain arrays for the navigation, plus the
 * hub itself. Works the same in the hub and in the consumer apps.
 *
 * @phpstan-type App array{slug: string, name: string, url: string, icon: string, color: string, current: bool, open: string}
 */
final class Apps
{
    /** @return list<array<string, mixed>> */
    public static function all(): array
    {
        $current = (string) config('hop.current', '');
        $hub = self::hubUrl();
        $out = [[
            'slug' => 'hub', 'name' => 'HOP ID', 'url' => $hub, 'open' => $hub.'/dashboard',
            'icon' => 'hop', 'color' => 'slate', 'current' => $current === 'hub',
        ]];
        foreach ((array) config('hop.apps', []) as $slug => $c) {
            if (! is_array($c) || (isset($c['enabled']) && ! $c['enabled']) || empty($c['url']) || ! self::installed((string) $slug)) {
                continue;
            }
            $url = rtrim((string) $c['url'], '/');
            $out[] = [
                'slug' => (string) $slug,
                'name' => (string) ($c['name'] ?? ucfirst((string) $slug)),
                'url' => $url,
                // Opening from the hub goes through SSO; from an app, straight to the app's SSO start.
                'open' => $current === 'hub' ? $hub.'/apps/'.$slug : $url.($c['start'] ?? '/auth/sso'),
                'icon' => (string) ($c['icon'] ?? 'globe'),
                'color' => (string) ($c['color'] ?? 'indigo'),
                'current' => $current === (string) $slug,
            ];
        }

        return $out;
    }

    /**
     * Is this install the public hel.ink family? True when the hub lives on hel.ink or one of its
     * subdomains. Anywhere else (a self-hosted hub, a laptop, a test) it is false, and no link may lead
     * to a production *.hel.ink address: those apps are someone else's.
     */
    public static function isProduction(): bool
    {
        return self::isHelinkUrl(self::hubUrl());
    }

    /** True for https://hel.ink and every https://<name>.hel.ink address. */
    public static function isHelinkUrl(?string $url): bool
    {
        $host = strtolower((string) parse_url((string) $url, PHP_URL_HOST));

        return $host === 'hel.ink' || str_ends_with($host, '.hel.ink');
    }

    /** The hub (HOP ID) address this install uses. */
    public static function hubUrl(): string
    {
        return rtrim((string) config('hop.hub_url', config('hop-auth.hub_url', 'https://hub.hel.ink')), '/');
    }

    /**
     * Where "HEL.ink" (the family's site) leads: hel.ink on the public family, this install's own hub otherwise.
     */
    public static function siteUrl(): string
    {
        return self::isProduction() ? 'https://hel.ink' : self::hubUrl();
    }

    /**
     * Is this app installed here, so a menu may link to it? Decided in this order:
     *  1. the host's own list (`hop-ui.installed`, a list of slugs the hub or the app sets from its registry);
     *  2. the app's entry in config/hop.php: enabled, with an address, and on a self-hosted install not a
     *     production *.hel.ink address (the default that ships in config/hop.php when the .env has none);
     *  3. no entry: only on the public hel.ink family, where every app of the manifest is live.
     * The hub (HOP ID) is always installed.
     */
    public static function installed(string $slug): bool
    {
        if ($slug === 'hub') {
            return true;
        }
        $list = config('hop-ui.installed');
        if (is_array($list)) {
            return in_array($slug, array_map('strval', $list), true);
        }
        $c = config('hop.apps.'.$slug);
        if (is_array($c)) {
            if ((isset($c['enabled']) && ! $c['enabled']) || empty($c['url'])) {
                return false;
            }

            return self::isProduction() || ! self::isHelinkUrl((string) $c['url']);
        }

        return self::isProduction();
    }

    /**
     * The family as the menus show it: the apps of the hub's manifest (marks, taglines, order) that are
     * installed here, each with this install's own address (`url`) and the address that signs the person
     * in (`open`), the current app marked. Never an app that is not installed, never a production link
     * on a self-hosted install. Assets::family() stays the whole public family, for product pages.
     *
     * @return list<array<string, mixed>>
     */
    public static function family(?string $current = null): array
    {
        $current ??= (string) config('hop.current', '');
        $hub = self::hubUrl();
        $configured = [];
        foreach (self::all() as $a) {
            $configured[$a['slug']] = $a;
        }
        $out = [];
        foreach (Assets::family($current) as $app) {
            $slug = (string) $app['slug'];
            if (! self::installed($slug)) {
                continue;
            }
            if ($slug === 'hub') {
                $app['url'] = self::siteUrl();
                $app['open'] = $hub.'/dashboard';
            } elseif (isset($configured[$slug])) {
                $app['url'] = $configured[$slug]['url'];
                $app['open'] = $configured[$slug]['open'];
            } else {
                // Installed (host list or the public family) but not in this app's config: the hub's launcher
                // opens it and signs the person in there; the manifest address is only right on hel.ink.
                if (! self::isProduction() && self::isHelinkUrl((string) ($app['url'] ?? ''))) {
                    $app['url'] = $hub.'/apps/'.$slug;
                }
                $app['open'] = $hub.'/apps/'.$slug;
            }
            $out[] = $app;
        }

        return $out;
    }

    public static function icon(string $name): string
    {
        return self::ICONS[$name] ?? self::ICONS['globe'];
    }

    public const ICONS = [
        'hop' => 'M4 20V9l8-6 8 6v11h-5v-6H9v6H4Z',
        'link' => 'M10 14a4 4 0 0 0 5.66 0l3-3a4 4 0 0 0-5.66-5.66l-1 1M14 10a4 4 0 0 0-5.66 0l-3 3a4 4 0 0 0 5.66 5.66l1-1',
        'bio' => 'M8 3h8a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2H8a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2Zm1 4h6M9 11h6m-6 4h3',
        'image' => 'M4 5h16a1 1 0 0 1 1 1v12a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V6a1 1 0 0 1 1-1Zm4.5 6a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3ZM21 15l-5-5-9 9',
        'note' => 'M6 3h9l4 4v14H6V3Zm8 0v5h5M9 12h6m-6 4h4',
        'pay' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm-2.5-12.5h3.25a2.25 2.25 0 0 1 0 4.5H9.5m0-4.5v8',
        'file' => 'M6 3h9l4 4v14H6V3Zm8 0v5h5M9 15l3 3 3-3m-3 3v-7',
        'globe' => 'M12 21a9 9 0 1 0 0-18 9 9 0 0 0 0 18Zm0 0c2.5-2.5 3.5-5.5 3.5-9S14.5 5.5 12 3m0 18c-2.5-2.5-3.5-5.5-3.5-9S9.5 5.5 12 3M3.5 9h17m-17 6h17',
    ];
}

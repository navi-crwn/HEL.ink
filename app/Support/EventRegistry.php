<?php

namespace App\Support;

use App\Jobs\PurgeAppAccount;
use App\Jobs\SendHopEvent;
use App\Models\HopApp as HopAppRow;
use App\Models\UndeliveredEvent;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * The apps that must be able to receive the hub's account events (config `hop.event_apps`).
 * An event goes only to a row of `apps` that has the `events` capability, so an app that is
 * set up in config but has no such row silently keeps its sessions after a suspend, a delete
 * or a sign-out at the hub.
 */
final class EventRegistry
{
    /**
     * The same checks as warnings(), as data for a banner in plain words: which app, what is wrong, and for
     * missed events how many, the last kind of change and when. `detail` is the technical line from warnings().
     *
     * @return list<array{slug: string, app: string, problem: string, count: int, waiting?: int, type: string|null, at: Carbon|null, detail: string}>
     */
    public static function problems(): array
    {
        $out = [];
        $name = fn (string $slug) => HopApps::find($slug)?->name ?? (string) (config("hop.apps.{$slug}.name") ?: ucfirst($slug));
        $details = self::warnings();
        $detail = function (string $slug) use ($details): string {
            foreach ($details as $line) {
                if (str_starts_with($line, $slug.':')) {
                    return $line;
                }
            }

            return '';
        };
        foreach (self::expected() as $slug) {
            try {
                $row = HopAppRow::registered()->where('slug', $slug)->first();
            } catch (\Throwable) {
                return [['slug' => '', 'app' => '', 'problem' => 'unreadable', 'count' => 0, 'type' => null, 'at' => null, 'detail' => $details[0] ?? '']];
            }
            $problem = ! $row ? 'not_registered' : (! $row->can('events') ? 'no_events' : (! $row->isConfigured() ? 'not_configured' : null));
            if ($problem) {
                $out[] = ['slug' => $slug, 'app' => $name($slug), 'problem' => $problem, 'count' => 0, 'type' => null, 'at' => null, 'detail' => $detail($slug)];
            }
        }
        try {
            $slugs = HopAppRow::registered()->pluck('slug')->map(fn ($s) => (string) $s)->all();
        } catch (\Throwable) {
            $slugs = [];
        }
        foreach (array_values(array_unique(array_merge(self::expected(), $slugs, UndeliveredEvent::slugs()))) as $slug) {
            ['count' => $count, 'last' => $last, 'waiting' => $waiting] = self::missed($slug);
            if ($count > 0) {
                try {
                    $at = isset($last['at']) ? Carbon::parse($last['at']) : null;
                } catch (\Throwable) {
                    $at = null;
                }
                $out[] = ['slug' => $slug, 'app' => $name($slug), 'problem' => self::unreachable($slug) ? 'waiting' : 'missed', 'count' => $count, 'waiting' => $waiting, 'type' => $last['type'] ?? null, 'at' => $at, 'detail' => $detail($slug)];
            }
        }

        return $out;
    }

    /**
     * What an app has missed: events that failed since its last good delivery (SendHopEvent's counter) and the ones that
     * are kept until it accepts them, whatever else arrives in the meantime.
     *
     * @return array{count: int, waiting: int, last: array{at?: string, type?: string}}
     */
    private static function missed(string $slug): array
    {
        $waiting = UndeliveredEvent::waiting($slug);
        $last = (array) Cache::get(SendHopEvent::failureKey($slug).':last', []);
        if ($waiting > 0) {
            $row = UndeliveredEvent::outstanding()->where('app_slug', $slug)->latest('id')->first();
            $last = ['at' => $row?->created_at?->toIso8601String(), 'type' => $row?->type];
        }

        return ['count' => (int) Cache::get(SendHopEvent::failureKey($slug), 0) + $waiting, 'waiting' => $waiting, 'last' => $last];
    }

    /** Something waits for this app, but as it stands nothing can be sent to it. */
    private static function unreachable(string $slug): bool
    {
        if (in_array($slug, PurgeAppAccount::APPS, true) && HopApps::find($slug)?->isConfigured()) {
            return false;
        }
        $row = HopAppRow::registered()->where('slug', $slug)->first();

        return ! $row || ! $row->isConfigured() || ! $row->can('events');
    }

    /**
     * One line per event app that cannot receive events right now. Empty when all is well.
     *
     * @return list<string>
     */
    public static function warnings(): array
    {
        $out = [];
        foreach (self::expected() as $slug) {
            try {
                $row = HopAppRow::registered()->where('slug', $slug)->first();
            } catch (\Throwable) {
                return ['The apps table cannot be read, so it is unknown which apps receive account events.'];
            }
            if (! $row) {
                $out[] = "{$slug}: no row in the apps table, so it gets no account events (suspend, delete, sign-out). Add it with: php artisan hop:app-add {$slug} --url <its address> (or run the HopAppsSeeder).";
            } elseif (! $row->can('events')) {
                $out[] = "{$slug}: its apps row has no \"events\" capability, so it gets no account events. Add it to the row's capabilities.";
            } elseif (! $row->isConfigured()) {
                $out[] = "{$slug}: its apps row has no usable URL or secret (32+ characters), so account events cannot be sent.";
            }
        }
        // Every app with a failure on record, whether or not config/hop.php lists it as an event app.
        try {
            $slugs = HopAppRow::registered()->pluck('slug')->map(fn ($s) => (string) $s)->all();
        } catch (\Throwable) {
            $slugs = [];
        }
        foreach (array_values(array_unique(array_merge(self::expected(), $slugs, UndeliveredEvent::slugs()))) as $slug) {
            ['count' => $count, 'last' => $last, 'waiting' => $waiting] = self::missed($slug);
            if ($count > 0 && self::unreachable($slug)) {
                $out[] = "{$slug}: {$count} account event(s) wait (last: ".($last['type'] ?? 'unknown').', '.($last['at'] ?? 'unknown')."). The app is switched off, has no usable URL or secret, or has no \"events\" capability. They are sent by the daily retry once that is solved. If you removed its data by hand: php artisan hop:events-retry --forget={$slug}";
            } elseif ($count > 0) {
                $out[] = "{$slug}: {$count} account event(s) could not be delivered after every retry (last: ".($last['type'] ?? 'unknown').', '.($last['at'] ?? 'unknown')."). Check the app's secret and that it is up; until then a sign-out, suspend or delete may not have reached it, and its sessions end at the next silent re-check."
                    .($waiting > 0 ? " {$waiting} of them (deletions, suspensions, revoked keys) are sent again every day until it accepts them." : '');
            }
        }

        return $out;
    }

    /**
     * Adds the rows that are missing, never touches one that exists (its secret, URL and
     * capabilities stay as the owner set them, a switched-off row stays switched off).
     *
     * @return array<string, string> slug => created | exists | skipped: <why>
     */
    public static function ensure(): array
    {
        $result = [];
        foreach (self::expected() as $slug) {
            if (HopAppRow::query()->where('slug', $slug)->exists()) {
                $result[$slug] = 'exists';

                continue;
            }
            $app = (array) config("hop.apps.{$slug}", []);
            $spec = (array) config("hop.event_apps.{$slug}", []);
            $registry = ! empty($app['registry']);
            // As the hub itself resolves it: the app's own secret, then (config apps only) the shared one.
            $secret = (string) ($spec['secret'] ?? $app['secret'] ?? ($registry ? '' : config('hop.sso_secret')));
            $url = rtrim((string) ($app['url'] ?? ''), '/');
            if (strlen($secret) < 32) {
                $result[$slug] = 'skipped: no secret of 32+ characters in the environment';

                continue;
            }
            if (preg_match('#^https?://#', $url) !== 1) {
                $result[$slug] = 'skipped: no app URL configured';

                continue;
            }
            HopAppRow::create([
                'slug' => $slug,
                'name' => (string) ($app['name'] ?? ucfirst($slug)),
                'url' => $url,
                'callback_path' => (string) ($spec['callback_path'] ?? $app['callback'] ?? '/auth/sso/callback'),
                'start_path' => (string) ($spec['start_path'] ?? $app['start'] ?? '/auth/sso'),
                'pages' => $spec['pages'] ?? ['default' => '/'],
                'continue_page' => (string) ($spec['continue_page'] ?? 'default'),
                'menu_label' => $spec['menu_label'] ?? null,
                'icon' => $app['icon'] ?? null,
                'color' => $app['color'] ?? null,
                'status' => HopAppRow::STATUS_ACTIVE,
                'secret' => $secret,
                'capabilities' => self::capabilitiesFor($slug),
                'sort_order' => (int) ($spec['sort_order'] ?? 100),
            ]);
            $result[$slug] = 'created';
        }

        return $result;
    }

    /**
     * The capabilities a new row of this app starts with: `events`, plus what config/hop.php lists
     * for it (FileHop: admin_api, so Imperium polls its /hop/health). Only for a row that does not
     * exist yet; an existing row's capabilities are the owner's and are never rewritten from here.
     *
     * @return list<string>
     */
    public static function capabilitiesFor(string $slug): array
    {
        return array_values(array_unique(array_merge(['events'], (array) config("hop.event_apps.{$slug}.capabilities", []))));
    }

    /** @return list<string> slugs of the event apps that are enabled in config/hop.php */
    private static function expected(): array
    {
        return array_values(array_filter(
            array_keys((array) config('hop.event_apps', [])),
            fn (string $slug) => ! empty(config("hop.apps.{$slug}.enabled")) && ! empty(config("hop.apps.{$slug}.url")),
        ));
    }
}

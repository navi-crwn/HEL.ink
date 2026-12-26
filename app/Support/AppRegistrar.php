<?php

namespace App\Support;

use App\Models\HopApp as HopAppRow;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

/**
 * Adds an app of the HOP family to this hub, takes it away again, and gives it a new secret. One place for what the
 * installers used to do with tinker one-liners and the seeder: the `apps` row (with the icon, colour, order and
 * capabilities from config/hop.php), the per-app secret, the `<APP>_URL` / `<APP>_ENABLED` keys of the hub's .env, and
 * the family list (family.list next to .env) that start-all.sh, update and uninstall read.
 *
 * Used by `php artisan hop:app-add`, `hop:app-remove`, `hop:apps` and the Admin → Apps page.
 */
final class AppRegistrar
{
    /** How long the old secret still works after a new one is made, so the app keeps running while it is updated. */
    public const ROTATE_GRACE_MINUTES = 60;

    /**
     * Every app this hub can register: the family apps of config/hop.php, plus Imperium (the admin panel).
     *
     * @return array<string, string> slug => name
     */
    public static function known(): array
    {
        $out = [];
        foreach ((array) config('hop.apps', []) as $slug => $c) {
            $out[(string) $slug] = (string) ($c['name'] ?? ucfirst((string) $slug));
        }
        $out[ControlRegistry::SLUG] = 'Imperium';

        return $out;
    }

    public static function isKnown(string $slug): bool
    {
        return array_key_exists($slug, self::known());
    }

    /**
     * LinkHop, BioHop and PixelHop sign tickets with the hub's shared HOP_SSO_SECRET (or their own HOP_SSO_SECRET_<APP>);
     * NoteHop, FileHop, PayHop and Imperium have a secret of their own, kept only in their `apps` row.
     */
    public static function usesSharedSecret(string $slug): bool
    {
        $c = config("hop.apps.{$slug}");

        return is_array($c) && empty($c['registry']);
    }

    /** The secret the hub already uses for a shared-secret app, as SSO resolves it. */
    public static function sharedSecret(string $slug): string
    {
        return (string) (config("hop.apps.{$slug}.secret") ?: config('hop.sso_secret'));
    }

    public static function validUrl(string $url): bool
    {
        return preg_match('~^https?://[^\s/?#]+(:\d+)?(/[^\s]*)?$~', $url) === 1;
    }

    /**
     * Adds the app, or updates the one that is there (address, switched on again). The secret of an existing row is
     * kept unless a new one is given or `$rotate` asks for one. The .env keys are written when `$writeEnv` is true and
     * the file can be written; `env` in the result says what happened.
     *
     * @return array{row: HopAppRow, secret: string, created: bool, rotated: bool, env: string}
     */
    public static function add(string $slug, string $url, ?string $secret = null, bool $rotate = false, bool $writeEnv = true): array
    {
        $slug = strtolower(trim($slug));
        $url = rtrim(trim($url), '/');
        if (! self::isKnown($slug)) {
            throw new \InvalidArgumentException("Unknown app \"{$slug}\". Choose one of: ".implode(', ', array_keys(self::known())).'.');
        }
        if (! self::validUrl($url)) {
            throw new \InvalidArgumentException('The address must start with http:// or https://, for example https://'.$slug.'.example.com.');
        }
        if ($secret !== null && $secret !== '' && strlen($secret) < 32) {
            throw new \InvalidArgumentException('The secret must be at least 32 characters.');
        }
        $shared = self::usesSharedSecret($slug);
        if ($shared && ($secret === null || $secret === '')) {
            $secret = self::sharedSecret($slug);
            if (strlen($secret) < 32) {
                throw new \InvalidArgumentException('The hub has no HOP_SSO_SECRET of 32+ characters in its .env, which '.self::known()[$slug].' signs in with.');
            }
            $rotate = false; // the shared secret is changed in .env, for every app at once, never from here
        }

        $row = HopAppRow::query()->where('slug', $slug)->first();
        $created = $row === null;
        $rotated = false;
        if ($created) {
            $secret = $secret ?: (string) (config("hop.event_apps.{$slug}.secret") ?: self::newSecret());
            $row = new HopAppRow(self::defaults($slug) + ['slug' => $slug]);
            $row->secret = $secret;
        } else {
            $old = (string) $row->secret;
            $next = $secret ?: ($rotate ? self::newSecret() : $old);
            if ($next !== $old) {
                $row->secret_prev = $old;
                $row->secret_prev_until = now()->addMinutes(self::ROTATE_GRACE_MINUTES);
                $row->secret = $next;
                $rotated = true;
            }
            $secret = $next;
        }
        $row->url = $url;
        $row->status = HopAppRow::STATUS_ACTIVE;
        $row->save();

        $env = $writeEnv ? self::applyEnv(self::envPairs($slug, $url, true)) : 'skipped';

        return ['row' => $row, 'secret' => (string) $secret, 'created' => $created, 'rotated' => $rotated, 'env' => $env];
    }

    /**
     * A new secret for an app with a secret of its own. The old one keeps working for ROTATE_GRACE_MINUTES.
     */
    public static function rotate(string $slug): string
    {
        if (self::usesSharedSecret($slug)) {
            throw new \InvalidArgumentException(self::known()[$slug].' signs in with the hub\'s shared secret (HOP_SSO_SECRET in .env). Change it there and in every app that uses it.');
        }
        $row = HopAppRow::query()->where('slug', $slug)->first();
        if (! $row) {
            throw new \InvalidArgumentException("{$slug} is not registered at this hub.");
        }
        $row->secret_prev = (string) $row->secret;
        $row->secret_prev_until = now()->addMinutes(self::ROTATE_GRACE_MINUTES);
        $row->secret = $secret = self::newSecret();
        $row->save();

        return $secret;
    }

    /**
     * Switches the app off at this hub: its row is kept (status "off", so a later add keeps its history), it leaves the
     * launcher and the account events, `<APP>_ENABLED` becomes false and it is taken out of the family list.
     * With `$delete` the row is deleted instead.
     *
     * @return array{found: bool, env: string, family: bool}
     */
    public static function remove(string $slug, bool $delete = false, bool $writeEnv = true): array
    {
        $slug = strtolower(trim($slug));
        if (! self::isKnown($slug)) {
            throw new \InvalidArgumentException("Unknown app \"{$slug}\". Choose one of: ".implode(', ', array_keys(self::known())).'.');
        }
        $row = HopAppRow::query()->where('slug', $slug)->first();
        if ($row && $delete) {
            $row->delete();
        } elseif ($row) {
            $row->status = HopAppRow::STATUS_OFF;
            $row->save();
        }
        $env = $writeEnv ? self::applyEnv(self::envPairs($slug, '', false)) : 'skipped';
        $family = self::familyDrop($slug);

        return ['found' => $row !== null, 'env' => $env, 'family' => $family];
    }

    /**
     * The .env keys that switch an app on or off at the hub.
     *
     * @return array<string, string>
     */
    public static function envPairs(string $slug, string $url, bool $on): array
    {
        if ($slug === ControlRegistry::SLUG) {
            return ['HOP_CONTROL_URL' => $on ? $url : ''];
        }
        $key = strtoupper($slug);

        return $on ? [$key.'_URL' => $url, $key.'_ENABLED' => 'true'] : [$key.'_ENABLED' => 'false'];
    }

    /** The command that adds the app at this hub, for people to copy. */
    public static function addCommand(string $slug, string $url): string
    {
        return 'cd '.escapeshellarg(base_path()).' && php artisan hop:app-add '.$slug.' --url '.escapeshellarg($url);
    }

    /**
     * What to run in the app's own folder to connect it to this hub. On the hub's computer the folder is enough
     * (the installer then registers itself); from another computer the address and the secret are needed.
     *
     * @return array{here: string, elsewhere: ?string}
     */
    public static function joinCommands(string $slug, ?string $secret): array
    {
        $here = './install.sh --hub existing --hub-dir '.escapeshellarg(base_path());
        if (in_array($slug, ['linkhop', 'biohop'], true)) {
            // They share the hub's database, so they need the hub's folder (or the same MySQL database).
            return ['here' => $here, 'elsewhere' => null];
        }
        $elsewhere = './install.sh --hub existing --hub-url '.escapeshellarg(rtrim((string) config('hop.hub_url'), '/'))
            .' --hub-secret '.($secret !== null && $secret !== '' ? escapeshellarg($secret) : '"$HOP_SSO_SECRET"');

        return ['here' => $here, 'elsewhere' => $elsewhere];
    }

    // ---------------------------------------------------------------- .env

    public static function envFile(): string
    {
        return app()->environmentFilePath();
    }

    /**
     * Writes the keys into the hub's .env (atomically: a temporary file renamed over it, same mode) and refreshes a
     * cached configuration. Returns "written", "unchanged", or "not writable: <file>".
     *
     * @param  array<string, string>  $pairs
     */
    public static function applyEnv(array $pairs): string
    {
        $file = self::envFile();
        $before = is_file($file) ? (string) file_get_contents($file) : '';
        $after = self::setEnvKeys($before, $pairs);
        if ($after === $before) {
            return 'unchanged';
        }
        if (! self::atomicWrite($file, $after)) {
            return 'not writable: '.$file;
        }
        if (app()->configurationIsCached()) {
            // In a fresh process: this one already holds the old values in its environment, which would win.
            (new Process([PHP_BINARY, base_path('artisan'), 'config:cache'], base_path()))->run();
        }

        return 'written';
    }

    /**
     * Replaces `KEY=` or `#KEY=` (the first one) or appends the key, for each pair.
     *
     * @param  array<string, string>  $pairs
     */
    public static function setEnvKeys(string $content, array $pairs): string
    {
        foreach ($pairs as $key => $value) {
            $line = $key.'='.self::envValue((string) $value);
            $pattern = '/^#?[ \t]*'.preg_quote($key, '/').'=.*$/m';
            if (preg_match($pattern, $content) === 1) {
                $content = (string) preg_replace_callback($pattern, fn () => $line, $content, 1);
            } else {
                $content = ($content === '' || str_ends_with($content, "\n") ? $content : $content."\n").$line."\n";
            }
        }

        return $content;
    }

    private static function envValue(string $v): string
    {
        if ($v === '') {
            return '""';
        }
        if (preg_match('/[\s#"\'$\\\\]/', $v) === 1) {
            return '"'.addcslashes($v, '"\\$').'"';
        }

        return $v;
    }

    private static function atomicWrite(string $file, string $content): bool
    {
        $dir = dirname($file);
        if (! is_dir($dir) || ! is_writable($dir) || (is_file($file) && ! is_writable($file))) {
            return false;
        }
        $tmp = @tempnam($dir, '.env.tmp');
        if ($tmp === false) {
            return false;
        }
        if (@file_put_contents($tmp, $content) !== strlen($content)) {
            @unlink($tmp);

            return false;
        }
        @chmod($tmp, is_file($file) ? (fileperms($file) & 0777) : 0600);

        return @rename($tmp, $file) || (@unlink($tmp) && false);
    }

    // ---------------------------------------------------------------- family.list

    /** family.list sits next to the hub's .env: one line per installed piece, "slug port folder". */
    public static function familyFile(): string
    {
        return dirname(self::envFile()).DIRECTORY_SEPARATOR.'family.list';
    }

    /** @return array<string, array{port: string, dir: string}> */
    public static function family(): array
    {
        $out = [];
        $file = self::familyFile();
        if (! is_file($file)) {
            return $out;
        }
        foreach ((array) file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim((string) $line);
            if ($line === '' || str_starts_with($line, '#')) {
                continue;
            }
            $parts = preg_split('/\s+/', $line, 3) ?: [];
            if (count($parts) === 3) {
                $out[$parts[0]] = ['port' => $parts[1], 'dir' => $parts[2]];
            }
        }

        return $out;
    }

    /** Adds or replaces the line of one app. */
    public static function familyPut(string $slug, string $port, string $dir): bool
    {
        if (preg_match('/^[a-z0-9-]{1,32}$/', $slug) !== 1 || preg_match('/^\d{1,5}$/', $port) !== 1 || $dir === '' || preg_match('/[\r\n]/', $dir) === 1) {
            throw new \InvalidArgumentException('A family entry needs an app name, a port number and a folder.');
        }
        $all = self::family();
        if (! isset($all['hub'])) {
            $all = ['hub' => ['port' => (string) (parse_url((string) config('hop.hub_url'), PHP_URL_PORT) ?: 8000), 'dir' => base_path()]] + $all;
        }
        $all[$slug] = ['port' => $port, 'dir' => rtrim($dir, '/')];

        return self::familyWrite($all);
    }

    public static function familyDrop(string $slug): bool
    {
        $all = self::family();
        if (! isset($all[$slug])) {
            return false;
        }
        unset($all[$slug]);

        return self::familyWrite($all);
    }

    /** @param  array<string, array{port: string, dir: string}>  $all */
    private static function familyWrite(array $all): bool
    {
        $body = "# HOP family on this computer: app port folder. Written by the installers and php artisan hop:app-add;\n"
            ."# read by start-all.sh, install-family.sh --update and the apps' uninstall.sh.\n";
        foreach ($all as $slug => $e) {
            $body .= $slug.' '.$e['port'].' '.$e['dir']."\n";
        }

        return self::atomicWrite(self::familyFile(), $body);
    }

    // ---------------------------------------------------------------- rows

    private static function newSecret(): string
    {
        return bin2hex(random_bytes(32));
    }

    /** The columns of a new row, from config/hop.php (as HopAppsSeeder does) or, for Imperium, as ControlRegistry does. */
    private static function defaults(string $slug): array
    {
        if ($slug === ControlRegistry::SLUG) {
            return [
                'name' => 'Imperium', 'callback_path' => '/auth/sso/callback', 'start_path' => '/auth/sso',
                'pages' => ['default' => '/'], 'continue_page' => 'default', 'menu_label' => null,
                'capabilities' => ['admin_client'], 'sort_order' => 1, 'hidden' => true,
            ];
        }
        $app = (array) config("hop.apps.{$slug}", []);
        $spec = (array) config("hop.event_apps.{$slug}", []);

        return [
            'name' => (string) ($app['name'] ?? Str::ucfirst($slug)),
            'callback_path' => (string) ($spec['callback_path'] ?? $app['callback'] ?? '/auth/sso/callback'),
            'start_path' => (string) ($spec['start_path'] ?? $app['start'] ?? '/auth/sso'),
            'pages' => $spec['pages'] ?? ['default' => '/'],
            'continue_page' => (string) ($spec['continue_page'] ?? 'default'),
            'menu_label' => $spec['menu_label'] ?? null,
            'icon' => $app['icon'] ?? null,
            'color' => $app['color'] ?? null,
            'capabilities' => EventRegistry::capabilitiesFor($slug),
            'sort_order' => (int) ($spec['sort_order'] ?? 100),
            'hidden' => false,
        ];
    }
}

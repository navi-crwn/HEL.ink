<?php

namespace Hop\Auth;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Ends every way an account can still be signed in at this app: the session
 * rows or files that name the account, and the remember cookie (the "remember"
 * sign-in of hop/auth lasts the guard's cookie lifetime, 400 days by default, and
 * brings the person straight back in once the session is gone unless its token changes).
 *
 * Sessions can be found in the `database` and `file` drivers. Other drivers
 * (redis, memcached, cookie, …) hold no index by account, so `complete` is false
 * for them: the remember token is still rotated, and the session lapses at its lifetime.
 *
 * Two kinds of session stay. The hub's own: an app that shares its database with the hub finds them in the same table,
 * and the hub ends those itself, all but the window in which somebody just changed the password. The hub marks them
 * with OWNER_KEY. And a session the hub vouched for after the event was sent: events are repeated for hours, and a late
 * one is not about somebody who has signed in again since.
 */
final class SessionRevoker
{
    /** The session key in which the hub writes HUB, so an app on the same sessions table leaves the row alone. */
    public const OWNER_KEY = 'hop_session_of';

    public const HUB = 'hub';

    /**
     * @param  int|null  $before  when the hub sent the event (a Unix time by its clock); null ends the newer ones too
     * @return array{sessions: int, remember_rotated: bool, driver: string, complete: bool}
     */
    public static function revoke(int $userId, ?int $before = null): array
    {
        $driver = (string) config('session.driver');
        [$deleted, $kept, $complete] = match ($driver) {
            'database' => [...self::deleteDatabaseSessions($userId, $before), true],
            'file' => [...self::deleteFileSessions($userId, $before), true],
            default => [0, 0, false],
        };
        // A session that stays was started, or left alone, by a hub that has already given the account a new token.
        $rotated = $kept === 0 && self::rotateRememberToken($userId);
        if (! $complete) {
            Log::warning('hop-auth: sessions of an account cannot be listed with this session driver; only the remember token was rotated', ['driver' => $driver, 'user' => $userId]);
        }

        return ['sessions' => $deleted, 'remember_rotated' => $rotated, 'driver' => $driver, 'complete' => $complete];
    }

    private static function rotateRememberToken(int $userId): bool
    {
        $model = (string) config('hop-auth.user_model', 'App\\Models\\User');
        if (! class_exists($model)) {
            return false;
        }

        // Straight on the table: no model events, no new updated_at for a security reset.
        return $model::query()->whereKey($userId)->toBase()->update(['remember_token' => Str::random(60)]) > 0;
    }

    /** @return array{0: int, 1: int} deleted, kept */
    private static function deleteDatabaseSessions(int $userId, ?int $before): array
    {
        $table = fn () => DB::connection(config('session.connection'))->table((string) config('session.table', 'sessions'))->where('user_id', $userId);
        $keep = [];
        foreach ($table()->get(['id', 'payload']) as $row) {
            if (self::stays(self::read((string) base64_decode((string) $row->payload)), $before)) {
                $keep[] = $row->id;
            }
        }

        return [$table()->whereNotIn('id', $keep)->delete(), count($keep)];
    }

    /** @return array{0: int, 1: int} deleted, kept */
    private static function deleteFileSessions(int $userId, ?int $before): array
    {
        $dir = (string) config('session.files');
        $deleted = $kept = 0;
        foreach (is_dir($dir) ? (glob(rtrim($dir, '/').'/*') ?: []) : [] as $file) {
            $data = is_file($file) ? self::read((string) @file_get_contents($file)) : [];
            if (! self::belongsTo($data, $userId)) {
                continue;
            }
            if (self::stays($data, $before)) {
                $kept++;
            } elseif (@unlink($file)) {
                $deleted++;
            }
        }

        return [$deleted, $kept];
    }

    /** What a session holds; empty when it cannot be read (another key, another format). */
    private static function read(string $raw): array
    {
        if ($raw === '') {
            return [];
        }
        try {
            if (config('session.encrypt')) {
                $raw = app('encrypter')->decrypt($raw, false);
            }
            $data = config('session.serialization') === 'json' ? json_decode($raw, true) : @unserialize($raw, ['allowed_classes' => false]);
        } catch (\Throwable) {
            return [];
        }

        return is_array($data) ? $data : [];
    }

    /** The session store keeps who signed in under a `login_<guard>_<hash>` key. */
    private static function belongsTo(array $data, int $userId): bool
    {
        foreach ($data as $key => $value) {
            if (is_string($key) && str_starts_with($key, 'login_') && (is_int($value) || is_string($value)) && (string) $value === (string) $userId) {
                return true;
            }
        }

        return false;
    }

    /** A session that says nothing about itself ends: when in doubt, sign out. */
    private static function stays(array $data, ?int $before): bool
    {
        if (($data[self::OWNER_KEY] ?? null) === self::HUB) {
            return true;
        }
        $profile = $data['hop_profile'] ?? null;
        $vouched = is_array($profile) ? ($profile['iat'] ?? null) : null;

        return $before !== null && is_numeric($vouched) && (int) $vouched > $before;
    }
}

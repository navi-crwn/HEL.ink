<?php

namespace App\Support;

use App\Models\User;
use App\Models\UsernameHistory;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * One rule for usernames across every HOP app: 3 to 30 characters, lowercase
 * ASCII letters, digits, dots, dashes and underscores, starting with a letter
 * or digit, no ".." and no trailing dot. Reserved names and names released
 * less than `hop.username_hold_days` ago by someone else are refused.
 */
class Username
{
    public const PATTERN = '/^[a-z0-9][a-z0-9._-]{2,29}$/';

    /** Lowercases and strips a leading "@". */
    public static function normalize(?string $raw): string
    {
        return strtolower(ltrim(trim((string) $raw), '@'));
    }

    /** How often a person may change their own username. */
    public const CHANGES = 3;

    public const CHANGE_DAYS = 30;

    /** How many changes this person has left. Every change counts, also back to a name they had before. */
    public static function changesLeft(User $user): int
    {
        return max(0, self::CHANGES - self::recentChanges($user)->count());
    }

    /** When the next change is possible; null while there is one left. */
    public static function nextChange(User $user): ?CarbonInterface
    {
        // The oldest of the last CHANGES has to leave the window.
        $blocking = self::recentChanges($user)->latest('released_at')->skip(self::CHANGES - 1)->first();

        return $blocking?->released_at->addDays(self::CHANGE_DAYS);
    }

    /** The answer to somebody who has no change left; null when they have. */
    public static function tooManyChanges(User $user): ?string
    {
        $next = self::nextChange($user);

        return $next === null ? null : __('You changed your username :count times in the last :days days. You can change it again on :date.',
            ['count' => self::CHANGES, 'days' => self::CHANGE_DAYS, 'date' => LocalDate::day($next)]);
    }

    private static function recentChanges(User $user): Builder
    {
        return UsernameHistory::query()->where('user_id', $user->id)->where('released_at', '>', now()->subDays(self::CHANGE_DAYS));
    }

    /** Why `name` can't be used by `for` (null = the name is fine). */
    public static function problem(string $name, ?User $for = null): ?string
    {
        if (preg_match(self::PATTERN, $name) !== 1) {
            return __('Use 3 to 30 characters: lowercase letters, numbers, dots, dashes or underscores, starting with a letter or number.');
        }
        if (str_contains($name, '..') || str_ends_with($name, '.')) {
            return __('Two dots in a row, or a dot at the end, are not possible.');
        }
        if (self::isReserved($name)) {
            return __('That username is reserved.');
        }
        $taken = User::query()->where('username', $name)->when($for, fn ($q) => $q->whereKeyNot($for->id))->exists();
        if ($taken) {
            return __('That username is taken.');
        }
        if (self::isHeld($name, $for)) {
            return __('That username was used recently and is not available yet.');
        }

        return null;
    }

    public static function isReserved(string $name): bool
    {
        if (in_array($name, config('hop.reserved_usernames', []), true)) {
            return true;
        }
        foreach (config('hop.reserved_username_prefixes', []) as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /** Released by someone else within the hold window. */
    public static function isHeld(string $name, ?User $for = null): bool
    {
        $since = now()->subDays((int) config('hop.username_hold_days', 90));

        return UsernameHistory::query()
            ->where('username', $name)
            ->where('released_at', '>=', $since)
            ->where('held', true)
            ->when($for, fn ($q) => $q->where(fn ($q) => $q->whereNull('user_id')->orWhere('user_id', '!=', $for->id)))
            ->exists();
    }

    /**
     * A free username made from a display name or email: "Rani Putri" ->
     * "rani.putri", then "rani.putri2"… or a random tail when all else fails.
     */
    public static function suggest(string $nameOrEmail, ?User $for = null): string
    {
        $base = Str::contains($nameOrEmail, '@') ? Str::before($nameOrEmail, '@') : $nameOrEmail;
        $base = strtolower(Str::ascii($base));
        $base = preg_replace('/[^a-z0-9._-]+/', '.', $base) ?? '';
        $base = trim(preg_replace('/\.{2,}/', '.', $base) ?? '', '._-');
        $base = substr($base, 0, 24);
        if (strlen($base) < 3 || preg_match('/^[a-z0-9]/', $base) !== 1) {
            $base = 'user';
        }
        $candidates = [$base];
        for ($i = 2; $i <= 9; $i++) {
            $candidates[] = $base.$i;
        }
        foreach ($candidates as $c) {
            if (self::problem($c, $for) === null) {
                return $c;
            }
        }
        do {
            $c = substr($base, 0, 20).'-'.strtolower(Str::random(5));
        } while (self::problem($c, $for) !== null);

        return $c;
    }
}

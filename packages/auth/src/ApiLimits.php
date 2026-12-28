<?php

namespace Hop\Auth;

use Hop\Auth\Models\ApiToken;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;

/**
 * How many API requests an account may make in this app. The allowance belongs
 * to the account, so all its keys draw from one bucket and an extra key gives
 * no extra room. Keys an app made for itself (`service`) have a bucket of their
 * own. Each app counts in its own cache under its own slug.
 *
 * A request over the limit is refused before anything is counted, so waiting
 * out the window that is full is always enough.
 */
final class ApiLimits
{
    /** `api_tokens.rate_limit` as every key was made with it before the limits moved to the account: no limit of its own. */
    public const NO_OWN_LIMIT = 100;

    /** Seconds after which a lock left behind by a process that died is free again, and seconds to wait for one. */
    private const LOCK_SECONDS = 5;

    private const LOCK_WAIT = 3;

    private const DEFAULTS = [
        'max_keys' => 10,
        'new_keys_per_hour' => 10,
        'per_minute' => 60,
        'per_hour' => 600,
        'writes_per_minute' => 30,
        'writes_per_hour' => 300,
        'refused_per_minute' => 30,
    ];

    /** A number from `hop-auth.api`; anything missing or not above zero gets the default. */
    public static function get(string $name): int
    {
        $value = (int) config('hop-auth.api.'.$name, 0);

        return $value > 0 ? $value : self::DEFAULTS[$name];
    }

    /** @return array{per_minute: int, per_hour: int, writes_per_minute: int, writes_per_hour: int} the limits of one account in one app */
    public static function account(): array
    {
        return [
            'per_minute' => self::get('per_minute'),
            'per_hour' => self::get('per_hour'),
            'writes_per_minute' => self::get('writes_per_minute'),
            'writes_per_hour' => self::get('writes_per_hour'),
        ];
    }

    /** The extra hourly cap of one key, or null when it has none. */
    public static function ownLimit(ApiToken $token): ?int
    {
        $limit = (int) $token->rate_limit;

        return $limit > 0 && $limit !== self::NO_OWN_LIMIT ? $limit : null;
    }

    /** Counts one request, or refuses it (`allowed` false) without counting it. */
    public static function take(ApiToken $token, bool $write): ApiUsage
    {
        return self::count(self::bucket($token), self::windows($token, $write));
    }

    /** Counts one request without a valid key from an address; `allowed` is false once it sent too many. */
    public static function takeRefused(string $ip): ApiUsage
    {
        $bucket = self::app().':refused:'.$ip;

        return self::count($bucket, [
            ['key' => $bucket, 'limit' => self::get('refused_per_minute'), 'seconds' => 60, 'name' => 'requests per minute'],
        ]);
    }

    /** Where the account stands, without counting anything. */
    public static function peek(ApiToken $token, bool $write): ApiUsage
    {
        $windows = self::windows($token, $write);
        foreach ($windows as $i => $window) {
            $windows[$i]['used'] = (int) RateLimiter::attempts($window['key']);
        }

        return self::tightest($windows);
    }

    /**
     * Checks every window and counts the request in all of them, one request of a bucket at a time. Without the lock,
     * parallel requests overrun the limit: they all see room, and the `file` cache store loses increments (it reads,
     * adds and writes in separate steps).
     *
     * @param  list<array{key: string, limit: int, seconds: int, name: string}>  $windows
     */
    private static function count(string $bucket, array $windows): ApiUsage
    {
        // A bucket that is full already needs no lock, so a client that keeps sending does not queue up here.
        if ($full = array_filter($windows, fn (array $w) => self::isFull($w))) {
            return self::longestWait($full);
        }
        $lock = self::lock($bucket);
        try {
            if ($full = array_filter($windows, fn (array $w) => RateLimiter::tooManyAttempts($w['key'], $w['limit']))) {
                return self::longestWait($full);
            }
            foreach ($windows as $i => $window) {
                $windows[$i]['used'] = RateLimiter::hit($window['key'], $window['seconds']);
            }
        } finally {
            $lock?->release();
        }
        // Only possible when the lock was not to be had.
        $full = array_filter($windows, fn (array $w) => $w['used'] > $w['limit']);

        return $full === [] ? self::tightest($windows) : self::longestWait($full);
    }

    /** Reads only: RateLimiter::tooManyAttempts() also clears a window that is over, which is safe under the lock alone. */
    private static function isFull(array $window): bool
    {
        return RateLimiter::attempts($window['key']) >= $window['limit'] && RateLimiter::availableIn($window['key']) > 0;
    }

    /** The bucket's lock in the rate limiter's cache store; null when it cannot be had, and then the request is counted without it. */
    private static function lock(string $bucket): ?Lock
    {
        try {
            $lock = Cache::store(config('cache.limiter'))->lock($bucket.':lock', self::LOCK_SECONDS);
            $lock->betweenBlockedAttemptsSleepFor(20)->block(self::LOCK_WAIT);

            return $lock;
        } catch (LockTimeoutException) {
            return null;
        } catch (\Throwable $e) {
            report($e);

            return null;
        }
    }

    private static function app(): string
    {
        return 'hop:api:'.config('hop.current', config('hop-auth.app'));
    }

    /** The allowance a key draws from: its account's, or the one of the app that made it for that account. */
    private static function bucket(ApiToken $token): string
    {
        return self::app().':'.$token->user_id.($token->serviceName() === null ? '' : ':'.$token->serviceName());
    }

    /** @return list<array{key: string, limit: int, seconds: int, name: string}> */
    private static function windows(ApiToken $token, bool $write): array
    {
        $account = self::bucket($token);
        $limits = self::account();
        $windows = [
            ['key' => $account.':minute', 'limit' => $limits['per_minute'], 'seconds' => 60, 'name' => 'requests per minute'],
            ['key' => $account.':hour', 'limit' => $limits['per_hour'], 'seconds' => 3600, 'name' => 'requests per hour'],
        ];
        if ($write) {
            $windows[] = ['key' => $account.':writes:minute', 'limit' => $limits['writes_per_minute'], 'seconds' => 60, 'name' => 'writes per minute'];
            $windows[] = ['key' => $account.':writes:hour', 'limit' => $limits['writes_per_hour'], 'seconds' => 3600, 'name' => 'writes per hour'];
        }
        if (($own = self::ownLimit($token)) !== null) {
            $windows[] = ['key' => self::app().':key:'.$token->id.':hour', 'limit' => $own, 'seconds' => 3600, 'name' => 'requests per hour for this key'];
        }

        return $windows;
    }

    /** The window with the least left; of two equal ones the longer. */
    private static function tightest(array $windows): ApiUsage
    {
        usort($windows, fn (array $a, array $b) => [$a['limit'] - $a['used'], -$a['seconds']] <=> [$b['limit'] - $b['used'], -$b['seconds']]);
        $window = $windows[0];

        return new ApiUsage(true, $window['limit'], max(0, $window['limit'] - $window['used']), max(0, RateLimiter::availableIn($window['key'])), $window['name']);
    }

    /** Of the windows that are full, the one that opens last: before that a retry is refused again. */
    private static function longestWait(array $full): ApiUsage
    {
        $wait = -1;
        foreach ($full as $window) {
            $seconds = max(1, RateLimiter::availableIn($window['key']));
            if ($seconds > $wait) {
                [$wait, $last] = [$seconds, $window];
            }
        }

        return new ApiUsage(false, $last['limit'], 0, $wait, $last['name']);
    }
}

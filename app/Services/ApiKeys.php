<?php

namespace App\Services;

use App\Jobs\SendHopEvent;
use App\Models\ApiToken;
use App\Models\User;
use App\Support\HopApp;
use Hop\Auth\ApiLimits;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * API keys (hlk_…): the one place that makes and ends them. An app with its own database (PixelHop) remembers for a
 * minute that a key works, so whoever deletes a key also tells the apps: `api_tokens.revoked` with the hashes, or with
 * an empty list when every key of the account is gone.
 */
final class ApiKeys
{
    /**
     * @param  list<string>  $scopes
     * @param  ?int  $days  null: the key does not expire
     * @return array{model: ApiToken, plain_token: string}
     *
     * @throws ApiKeyRefused
     */
    public static function create(User $user, string $name, array $scopes, ?int $days = null): array
    {
        return DB::transaction(function () use ($user, $name, $scopes, $days) {
            // One at a time per account, or two forms sent together both see room for one more.
            User::whereKey($user->id)->lockForUpdate()->first();
            $max = ApiLimits::get('max_keys');
            if (self::active($user) >= $max) {
                throw new ApiKeyRefused(__('An account can have :max API keys. Revoke keys you no longer use until you have fewer than that, then make a new one.', ['max' => $max]));
            }
            $perHour = ApiLimits::get('new_keys_per_hour');
            $counter = 'api-keys-made:'.$user->id;
            if (RateLimiter::tooManyAttempts($counter, $perHour)) {
                $wait = max(1, RateLimiter::availableIn($counter));
                throw new ApiKeyRefused(__('You can make :count API keys an hour. Try again in :minutes minutes.', ['count' => $perHour, 'minutes' => (int) ceil($wait / 60)]), $wait);
            }
            $made = ApiToken::generate($user->id, $name, expiresAt: $days === null ? null : now()->addDays($days), scopes: $scopes);
            RateLimiter::hit($counter, 3600);

            return $made;
        });
    }

    /** How many keys count towards the most this account may have. */
    public static function active(User $user): int
    {
        return ApiToken::activeKeys($user->id)->count();
    }

    public static function revoke(ApiToken $key): void
    {
        $key->delete();
        self::announce($key->user_id, [$key->token]);
    }

    /** Deletes every key of the account and tells the apps (outside a larger transaction). Returns how many there were. */
    public static function revokeAll(User $user): int
    {
        $deleted = $user->apiTokens()->delete();
        self::announceAll($user->id, $deleted);

        return $deleted;
    }

    /** For a caller that deleted the keys in its own transaction: call it after the commit, with how many there were. */
    public static function announceAll(int $userId, int $deleted): void
    {
        if ($deleted > 0) {
            self::announce($userId, []);
        }
    }

    /** @param  list<string>  $hashes  empty: every key of the account */
    private static function announce(int $userId, array $hashes): void
    {
        try {
            SendHopEvent::broadcast('api_tokens.revoked', ['sub' => (string) $userId, 'hop_id' => (string) $userId, 'token_hashes' => $hashes]);
        } catch (\Throwable $e) {
            report($e); // a queue that cannot take the job never undoes the revoke
        }
    }

    /**
     * What a key may do, in words, per app: "Everything in LinkHop", "LinkHop: Create short links".
     *
     * @param  iterable<HopApp>  $apps  the apps that accept hub keys
     * @return list<string>
     */
    public static function describe(ApiToken $key, iterable $apps): array
    {
        $scopes = $key->scopes ?? [];
        $out = $done = [];
        foreach ($apps as $app) {
            $prefix = (string) config("hop.api_docs.{$app->slug}.scopes");
            $all = in_array($prefix.':*', $scopes, true)
                || (! in_array($prefix, ApiToken::EXPLICIT, true) && ($scopes === [] || in_array('*', $scopes, true)));
            $own = array_values(array_filter($scopes, fn ($scope) => Str::before((string) $scope, ':') === $prefix));
            $done = array_merge($done, $own);
            if ($all) {
                $out[] = __('Everything in :app', ['app' => $app->name]);
            } elseif ($own !== []) {
                $out[] = $app->name.': '.implode(', ', array_map(fn ($scope) => isset(ApiToken::SCOPES[$scope]) ? __(ApiToken::SCOPES[$scope]) : $scope, $own));
            }
        }
        // Scopes of an app that is not here (or has no API) are still on the key: show them as they are.
        foreach (array_diff($scopes, $done, ['*']) as $scope) {
            $out[] = isset(ApiToken::SCOPES[$scope]) ? __(ApiToken::SCOPES[$scope]) : (string) $scope;
        }

        return $out;
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ApiToken;
use App\Models\HopApp;
use Hop\Auth\ApiLimits;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * POST /api/hop/tokens/introspect: an app with its own database (PixelHop) asks whether an API key works there, whose
 * it is and what it may do. The app sends the SHA-256 of the key, never the key; neither side logs it. The answer names
 * only the scopes of the app that asks.
 */
class HopTokenController extends Controller
{
    private const PER_MINUTE = 600;

    public function introspect(Request $request): JsonResponse
    {
        /** @var HopApp $app */
        $app = $request->attributes->get('hop_app');
        // Counted here, after the signature check: `throttle` would run before it, and the apps share one server address.
        $counter = 'hop-introspect:'.$app->slug;
        if (RateLimiter::tooManyAttempts($counter, self::PER_MINUTE)) {
            $wait = max(1, RateLimiter::availableIn($counter));

            return $this->answer(['ok' => false, 'error' => 'rate_limited', 'retry_after' => $wait], 429)->header('Retry-After', (string) $wait);
        }
        RateLimiter::hit($counter, 60);

        $hash = $request->json('token_hash');
        if (! is_string($hash) || preg_match('/^[0-9a-f]{64}$/D', $hash) !== 1) {
            return $this->answer(['ok' => false, 'error' => 'bad_request', 'message' => 'token_hash must be the SHA-256 of the key in lowercase hex.'], 422);
        }
        $key = ApiToken::with('user')->where('token', $hash)->first();
        $prefix = (string) config("hop.api_docs.{$app->slug}.scopes");
        $scopes = $prefix === '' ? [] : array_values(array_filter($key->scopes ?? [], fn ($scope) => Str::before((string) $scope, ':') === $prefix));
        $reason = match (true) {
            ! $key || ! $key->user => 'unknown',
            ! $key->isValid() => 'expired',
            $key->user->isSuspended() => 'suspended',
            $scopes === [] => 'scope',
            default => null,
        };
        if ($reason !== null) {
            return $this->answer(['active' => false, 'reason' => $reason]);
        }
        $key->markAsUsed();

        return $this->answer([
            'active' => true,
            'token' => [
                'id' => (string) $key->id,
                'name' => $key->name,
                'scopes' => $scopes,
                'expires_at' => $key->expires_at?->toIso8601String(),
                'service' => $key->serviceName(),
            ],
            // `mfa` is false: a key says nothing about a second factor.
            'account' => ['mfa' => false] + $key->user->hopProfile(false) + ['admin' => $key->user->isAdminOf($app->slug)],
            'limits' => ApiLimits::account() + ['key_per_hour' => ApiLimits::ownLimit($key)],
        ]);
    }

    private function answer(array $data, int $status = 200): JsonResponse
    {
        return response()->json($data, $status)->header('Cache-Control', 'no-store');
    }
}

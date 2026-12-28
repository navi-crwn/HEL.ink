<?php

namespace App\Http\Controllers;

use App\Models\ApiToken;
use App\Services\ApiKeyRefused;
use App\Services\ApiKeys;
use App\Support\HopApp;
use App\Support\HopApps;
use Hop\Auth\ApiLimits;
use Hop\Ui\Format;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * API keys (hlk_…) are made, listed and revoked here for every app with an API (config `hop.api_docs`), limited to the
 * scopes chosen here. LinkHop checks them in the shared `api_tokens` table through hop/auth; PixelHop asks the hub
 * (HopTokenController). Settings and the API page read their facts from here, so they cannot contradict each other.
 */
class ApiTokenController extends Controller
{
    /** Days a new key may last; "never" is the other choice. */
    public const EXPIRY_DAYS = [30, 90, 365];

    /**
     * The apps whose API accepts hub keys.
     *
     * @param  iterable<HopApp>  $apps
     * @return list<HopApp>
     */
    public static function hubTokenApps(iterable $apps): array
    {
        $out = [];
        foreach ($apps as $app) {
            if (config('hop.api_docs.'.$app->slug)) {
                $out[] = $app;
            }
        }

        return $out;
    }

    /**
     * The apps that made keys of their own before they accepted hub keys. Those keys keep working and are managed there.
     *
     * @param  iterable<HopApp>  $apps
     * @return list<HopApp>
     */
    public static function ownKeyApps(iterable $apps): array
    {
        $out = [];
        foreach ($apps as $app) {
            if (config('hop.api_docs.'.$app->slug.'.own_keys')) {
                $out[] = $app;
            }
        }

        return $out;
    }

    /**
     * The scopes a person can pick: those of apps that have an API. A scope whose app
     * (config `hop.api_docs.<slug>.scopes`, the prefix before ":") has none is not offered.
     *
     * @param  list<string>  $appSlugs  apps whose API accepts hub keys
     * @return array<string, string> scope => what it allows
     */
    public static function availableScopes(array $appSlugs): array
    {
        $prefixes = [];
        foreach ($appSlugs as $slug) {
            if ($prefix = config("hop.api_docs.{$slug}.scopes")) {
                $prefixes[] = (string) $prefix;
            }
        }

        return array_filter(ApiToken::SCOPES, fn ($what, $scope) => in_array(Str::before($scope, ':'), $prefixes, true), ARRAY_FILTER_USE_BOTH);
    }

    public function store(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'scopes' => 'required|array',
            'scopes.*' => ['string', Rule::in(array_keys(ApiToken::SCOPES))],
            // Absent on a Settings page that was open before the choice existed: such a key does not expire, as it said then.
            'expires_in' => ['nullable', Rule::in(['never', ...array_map('strval', self::EXPIRY_DAYS)])],
        ], ['scopes.required' => __('Choose at least one thing the key may do.')]);
        $days = (int) $request->input('expires_in');
        $user = $request->user();
        try {
            $result = ApiKeys::create($user, $request->input('name'), array_values(array_unique($request->input('scopes'))), $days > 0 ? $days : null);
        } catch (ApiKeyRefused $refused) {
            if (! $request->wantsJson()) {
                return back()->withInput()->withErrors(['limit' => $refused->getMessage()]);
            }
            $response = response()->json(['success' => false, 'message' => $refused->getMessage(), 'retry_after' => $refused->retryAfter] + $this->count($user), $refused->retryAfter === null ? 422 : 429);

            return $refused->retryAfter === null ? $response : $response->header('Retry-After', (string) $refused->retryAfter);
        }
        $key = $result['model'];
        if ($request->wantsJson()) {
            // A Settings page opened before the list updated itself reloads after ten seconds: show the key once more
            // there, or it is gone before it was copied. The page of today says `in_page` and keeps it on screen.
            if (! $request->boolean('in_page')) {
                $request->session()->flash('api_token', $result['plain_token']);
            }

            return response()->json([
                'success' => true,
                'token' => $result['plain_token'],
                'name' => $key->name,
                'scopes' => $key->scopes,
                'message' => __('Key created. Copy it now: it is shown only this once.'),
                'id' => $key->id,
                'expires_at' => $key->expires_at?->toIso8601String(),
                'row' => view('settings.api-key', ['key' => $key, 'apps' => self::hubTokenApps(HopApps::all())])->render(),
            ] + $this->count($user));
        }

        return back()->with('status', __('Key created.'))->with('api_token', $result['plain_token']);
    }

    public function destroy(Request $request, ApiToken $apiToken)
    {
        if ($apiToken->user_id !== $request->user()->id) {
            abort(403, 'Unauthorized');
        }
        ApiKeys::revoke($apiToken);
        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'message' => __('Key revoked.')] + $this->count($request->user()));
        }

        return back()->with('status', __('Key revoked.'));
    }

    public function docs()
    {
        return view('api-docs');
    }

    /** @return array{minute: string, hour: string, wminute: string, whour: string} the limits as the placeholders of the texts that state them */
    public static function limitWords(): array
    {
        $limits = ApiLimits::account();

        return array_map(Format::number(...), [
            'minute' => $limits['per_minute'], 'hour' => $limits['per_hour'],
            'wminute' => $limits['writes_per_minute'], 'whour' => $limits['writes_per_hour'],
        ]);
    }

    /** @return array{active: int, max: int} for "3 of 10 keys" */
    private function count($user): array
    {
        return ['active' => ApiKeys::active($user), 'max' => ApiLimits::get('max_keys')];
    }
}

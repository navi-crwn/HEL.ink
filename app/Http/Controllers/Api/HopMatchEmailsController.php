<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;

/**
 * POST /api/apps/{app}/match-emails: before an app that ran on its own joins this hub, its installer
 * sends the e-mail addresses of its local accounts and learns which of them already have a verified
 * HOP ID, so it can show who will be linked. Signed by that app with its own registry secret.
 *
 * The answer only sorts the addresses the app sent into "matched" and "missing". It says nothing else
 * about an account: an unverified HOP ID counts as missing, like no account at all.
 */
class HopMatchEmailsController extends Controller
{
    public const MAX_EMAILS = 500;

    public const PER_MINUTE = 10;

    public function __invoke(Request $request, string $app): JsonResponse
    {
        $hopApp = $request->attributes->get('hop_app');
        if (! $hopApp || $hopApp->slug !== $app) {
            return response()->json(['ok' => false, 'error' => 'not_configured'], 404);
        }
        $key = 'hop-match-emails:'.$app;
        if (RateLimiter::tooManyAttempts($key, self::PER_MINUTE)) {
            return response()->json(['ok' => false, 'error' => 'too_many_requests', 'retry_after' => RateLimiter::availableIn($key)], 429);
        }
        RateLimiter::hit($key, 60);

        $given = $request->json('emails');
        if (! is_array($given) || $given === [] || count($given) > self::MAX_EMAILS) {
            return response()->json(['ok' => false, 'error' => 'bad_params',
                'message' => 'emails must be a list of 1 to '.self::MAX_EMAILS.' addresses.'], 422);
        }
        $emails = [];
        foreach ($given as $email) {
            $email = is_string($email) ? mb_strtolower(trim($email)) : '';
            if ($email !== '' && strlen($email) <= 254 && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $emails[$email] = true;
            }
        }
        $emails = array_keys($emails);

        $found = [];
        foreach (array_chunk($emails, 200) as $chunk) {
            $rows = User::query()->whereNotNull('email_verified_at')
                ->whereIn(DB::raw('LOWER(email)'), $chunk)->pluck('email');
            foreach ($rows as $row) {
                $found[mb_strtolower((string) $row)] = true;
            }
        }
        $matched = array_values(array_filter($emails, fn ($e) => isset($found[$e])));
        $missing = array_values(array_filter($emails, fn ($e) => ! isset($found[$e])));

        return response()->json(['ok' => true, 'data' => [
            'matched' => $matched,
            'missing' => $missing,
            'count' => ['sent' => count($emails), 'matched' => count($matched), 'missing' => count($missing)],
        ]]);
    }
}

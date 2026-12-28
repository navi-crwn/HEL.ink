<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\ApiToken;
use App\Models\User;
use App\Rules\AccountPassword;
use App\Services\AccountSessions;
use App\Services\ApiKeys;
use App\Services\EmailChanges;
use App\Support\Input;
use App\Support\Wait;
use Hop\Safety\ClientAddress;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class NewPasswordController extends Controller
{
    public function create(Request $request): View
    {
        if ($request->user()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        return view('auth.reset-password', ['request' => $request, 'apiKeys' => $this->apiKeys($request)]);
    }

    /** How many working API keys the account has, for the box that ends them. Only the link from the mail gets to know; anybody else sees 0. */
    private function apiKeys(Request $request): int
    {
        $user = User::where('email', Input::text($request->query('email')))->first();
        if (! $user || ! Password::tokenExists($user, Input::text($request->route('token')))) {
            return 0;
        }

        return ApiToken::working($user->id);
    }

    public function store(Request $request): RedirectResponse
    {
        // 5 wrong tries an hour per e-mail and visitor. Not per e-mail alone: then anybody could stop the owner from using
        // the real link by sending five wrong ones. The token itself (64 random characters) is what cannot be guessed.
        $key = 'password-reset:'.strtolower(Input::text($request->email)).'|'.ClientAddress::group($request->ip());
        if (RateLimiter::tooManyAttempts($key, 5)) {
            $seconds = RateLimiter::availableIn($key);
            throw ValidationException::withMessages([
                'email' => __('Too many tries. Try again in :time.', ['time' => Wait::words($seconds)]),
            ]);
        }
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);
        $status = Password::reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user) use ($request, $key) {
                abort_if($user->isSuperAdmin(), 403, 'Superadmin accounts are permanent and read-only.');
                // Only now, with a valid token, is the new password compared with the old one: before, the answer would
                // tell anyone whether a guess at the current password was right.
                if (Hash::check($request->password, $user->password)) {
                    RateLimiter::hit($key, 3600);
                    throw ValidationException::withMessages([
                        'password' => __('Choose a password that is different from your current one.'),
                    ]);
                }
                // Reading the reset mail proves the address. If the sign-up had never been verified, whoever made it
                // may have set up more than a password: that goes too, so the reader of the mail is alone in the account.
                $wasUnverified = ! $user->hasVerifiedEmail();
                $endKeys = $wasUnverified || $request->boolean('end_api_keys');
                $keys = DB::transaction(function () use ($user, $request, $wasUnverified, $endKeys) {
                    $user->forceFill([
                        'password' => Hash::make($request->password),
                        'remember_token' => Str::random(60),
                    ]);
                    if ($wasUnverified) {
                        // Google never proved this address either, so a Google link on an unverified account goes too.
                        // Two-factor stays on an account that had a confirmed address before: it is the owner's.
                        $user->forceFill(['google_id' => null, 'email_verified_at' => now()]
                            + ($user->provedAnAddress() ? [] : ['two_factor_secret' => null, 'two_factor_recovery_codes' => null, 'two_factor_confirmed_at' => null]));
                    }
                    $user->save();
                    EmailChanges::drop($user); // a change somebody else asked for does not outlive the old password
                    AccountSessions::revoke($user);

                    return $endKeys ? $user->apiTokens()->delete() : 0;
                });
                AccountSessions::announce($user);
                ApiKeys::announceAll($user->id, $keys);
                RateLimiter::clear(AccountPassword::key($user));
                // The person is not signed in here, so the row is written directly (ActivityLog::log needs a session).
                ActivityLog::create([
                    'user_id' => $user->id,
                    'action' => 'updated',
                    'model' => 'Password',
                    'model_id' => $user->id,
                    'description' => 'Reset password by email'.($keys ? ', API keys ended: '.$keys : ''),
                    'ip_address' => $request->ip(),
                    'user_agent' => $request->userAgent(),
                ]);
                event(new PasswordReset($user));
                // Clear rate limiter on successful reset
                RateLimiter::clear($key);
            }
        );
        // Hit rate limiter on failure
        if ($status !== Password::PASSWORD_RESET) {
            RateLimiter::hit($key, 3600);
        }

        return $status == Password::PASSWORD_RESET
                    ? redirect()->route('login')->with('status', __($status))
                    : back()->withInput($request->only('email'))
                        ->withErrors(['email' => __($status)]);
    }
}

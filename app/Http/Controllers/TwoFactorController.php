<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Rules\AccountPassword;
use App\Services\AccountSessions;
use App\Support\AfterLogin;
use App\Support\AuthTime;
use App\Support\Input;
use App\Support\Wait;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

class TwoFactorController extends Controller
{
    public function enable(Request $request)
    {
        $request->validate([
            'password' => ['bail', 'required', 'string', new AccountPassword($request->user())],
        ]);
        // A confirmed setup is never overwritten: that would move 2FA to another authenticator without the old code.
        // An unconfirmed one may be started again. Turning it off (disable) or, for the owner, hop:reset-2fa comes first.
        if ($request->user()->two_factor_confirmed_at) {
            return back()->withErrors(['password' => __('Two-factor is already on for this account.')])->with('active_tab', '2fa');
        }
        $google2fa = new Google2FA;
        $secret = $google2fa->generateSecretKey();
        $recoveryCodes = [];
        for ($i = 0; $i < 8; $i++) {
            $recoveryCodes[] = strtoupper(substr(md5(random_bytes(16)), 0, 10));
        }
        $request->user()->update([
            'two_factor_secret' => encrypt($secret),
            'two_factor_recovery_codes' => encrypt(json_encode($recoveryCodes)),
        ]);

        return back()->with('success', __('Scan the QR code with your authenticator app, then enter the code it shows.'))->with('active_tab', '2fa');
    }

    public function confirm(Request $request)
    {
        // Authenticator apps show "123 456", and phone keyboards like to add a space.
        $request->merge(['code' => preg_replace('/\s+/u', '', Input::text($request->input('code')))]);
        $request->validate([
            'code' => 'required|string|size:6',
        ]);
        $user = $request->user();
        // A second tab can still show the code box after the setup was cancelled or finished in the first one.
        if ($user->two_factor_confirmed_at) {
            return back()->withErrors(['code' => __('Two-factor is already on for this account.')])->with('active_tab', '2fa');
        }
        if (! $user->two_factor_secret) {
            return back()->withErrors(['code' => __('There is no setup waiting for a code. Turn on two-factor to start again.')])->with('active_tab', '2fa');
        }
        $key = 'two-factor-confirm:'.$user->id;
        if (RateLimiter::hit($key, 15 * 60) > 10) {
            return back()->withErrors(['code' => __('Too many wrong codes. Try again in :time.', ['time' => Wait::words(RateLimiter::availableIn($key))])])->with('active_tab', '2fa');
        }
        $google2fa = new Google2FA;
        $secret = decrypt($user->two_factor_secret);
        $valid = $google2fa->verifyKey($secret, $request->code);
        if ($valid) {
            RateLimiter::clear($key);
            $user->update([
                'two_factor_confirmed_at' => now(),
            ]);
            // This session just gave a right code: without the mark the next page asks for another one, and the message
            // and the recovery codes on the settings page are never seen (a new sign-up or a Google sign-in has no mark).
            $request->session()->put('2fa_verified', true);

            return back()->with('success', __('Two-factor is on'))->with('active_tab', '2fa');
        }

        return back()->withErrors(['code' => __('That code did not work. Check the time on your phone and enter the newest code.')])->with('active_tab', '2fa');
    }

    /**
     * DELETE /settings/2fa/pending: drop a setup that was started but never confirmed, so the QR code and the
     * key stop showing. A confirmed setup is left alone: turning that off is disable(), with the password.
     */
    public function cancel(Request $request)
    {
        $user = $request->user();
        if (! $user->two_factor_confirmed_at && $user->two_factor_secret) {
            $user->update(['two_factor_secret' => null, 'two_factor_recovery_codes' => null]);

            return back()->with('success', __('Two-factor setup cancelled. Nothing was changed.'))->with('active_tab', '2fa');
        }

        return back()->with('active_tab', '2fa');
    }

    public function disable(Request $request)
    {
        $request->validate([
            'password' => ['bail', 'required', 'string', new AccountPassword($request->user())],
        ]);
        $request->user()->update([
            'two_factor_secret' => null,
            'two_factor_recovery_codes' => null,
            'two_factor_confirmed_at' => null,
        ]);
        AccountSessions::end($request->user(), $request->session()->getId());

        return back()->with('success', __('Two-factor is off'))->with('active_tab', '2fa');
    }

    public function regenerateRecoveryCodes(Request $request)
    {
        $request->validate([
            'password' => ['bail', 'required', 'string', new AccountPassword($request->user())],
        ]);
        $recoveryCodes = [];
        for ($i = 0; $i < 8; $i++) {
            $recoveryCodes[] = strtoupper(substr(md5(random_bytes(16)), 0, 10));
        }
        $request->user()->update([
            'two_factor_recovery_codes' => encrypt(json_encode($recoveryCodes)),
        ]);

        return back()->with('success', __('New recovery codes are ready. The old ones no longer work.'))->with('active_tab', '2fa');
    }

    public function show(Request $request)
    {
        // Two-factor can be off by now: turned off on another device, or reset with hop:reset-2fa.
        if (! $request->user()->hasTwoFactor()) {
            return redirect()->intended(AfterLogin::home($request->user()));
        }

        return view('auth.two-factor-challenge');
    }

    public function verify(Request $request)
    {
        $request->validate([
            'code' => 'required|string',
        ]);
        $user = $request->user();
        if (! $user->hasTwoFactor()) {
            return redirect()->intended(AfterLogin::home($user));
        }
        // Authenticator apps show "123 456", and phone keyboards like to add a space.
        $code = strtoupper((string) preg_replace('/\s+/u', '', $request->code));
        $google2fa = new Google2FA;
        $secret = decrypt($user->two_factor_secret);
        $valid = $google2fa->verifyKey($secret, $code);
        // A TOTP code is good for 3 time steps (90 s with the default window): remember it so it cannot open a second session.
        if ($valid && ! Cache::add("2fa-used:{$user->id}:{$code}", true, 120)) {
            return back()->withErrors(['code' => __('That code did not work. Check the time on your phone and enter the newest code.')]);
        }
        if (! $valid) {
            // Under a lock, on the row as it is now: one code sent twice at the same moment opens one session.
            $valid = DB::transaction(function () use ($user, $code) {
                $fresh = User::query()->lockForUpdate()->findOrFail($user->getKey());
                $recoveryCodes = $fresh->recoveryCodes();
                if (! in_array($code, $recoveryCodes, true)) {
                    return false;
                }
                $fresh->update(['two_factor_recovery_codes' => encrypt(json_encode(array_values(array_diff($recoveryCodes, [$code]))))]);

                return true;
            });
        }
        if ($valid) {
            $request->session()->put('2fa_verified', true);
            AuthTime::stampAfterSecondFactor();

            return redirect()->intended(AfterLogin::home($request->user()));
        }

        return back()->withErrors(['code' => __('That code did not work. Check the time on your phone and enter the newest code.')]);
    }
}

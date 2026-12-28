<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\MailAllowance;
use App\Services\TurnstileService;
use App\Support\Input;
use App\Support\Wait;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request, TurnstileService $turnstile): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email'],
        ]);
        if (! $turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()->withErrors(['turnstile' => __('The security check failed. Please try again.')])->onlyInput('email');
        }
        $email = Input::text($request->input('email'));
        if (($wait = MailAllowance::resetAsked($email, $request->ip())) !== null) {
            return back()->withErrors(['email' => __('You asked for :count links today. Try again in :time.', ['count' => MailAllowance::ADDRESS_PER_DAY, 'time' => Wait::words($wait)])])->onlyInput('email');
        }
        $user = User::where('email', $email)->first();
        if ($user && MailAllowance::resetTo($user, $request->ip()) !== null) {
            Log::warning('Reset link not sent: too many for this address today', ['user_id' => $user->id]);
        } else {
            Password::sendResetLink(['email' => $email]);
        }

        // Same answer whether or not the account exists (no email enumeration).
        return back()->with('status', __(Password::RESET_LINK_SENT));
    }
}

<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Services\MailAllowance;
use App\Support\Wait;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }
        $user = $request->user();
        if (($wait = MailAllowance::toAddress($user, $user->email)) !== null) {
            return back()->withErrors(['email' => __('We cannot send more emails for this address right now. Try again in :time.', ['time' => Wait::words($wait)])]);
        }
        $user->notify(new VerifyEmail); // not sendEmailVerificationNotification: that one would count it again

        return back()->with('status', 'verification-link-sent');
    }
}

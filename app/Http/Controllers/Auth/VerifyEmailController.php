<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SsoController;
use App\Mail\WelcomeEmail;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

use function Illuminate\Support\defer;

class VerifyEmailController extends Controller
{
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false).'?verified=1');
        }
        if ($request->user()->markEmailAsVerified()) {
            event(new Verified($request->user()));
            $user = $request->user();
            // The welcome mail of a sign-up. An account that had a confirmed address before was welcomed then.
            if ($user->email_proven_at === null) {
                defer(function () use ($user) {
                    try {
                        Mail::to($user->email)->send(new WelcomeEmail($user, false));
                    } catch (\Throwable $e) {
                        Log::error('Failed to send welcome email', ['error' => $e->getMessage(), 'user_id' => $user->id]);
                    }
                });
            }
        }
        if ($app = SsoController::cameFrom($request)) {
            return SsoController::continueTo($request, $app);
        }

        return redirect()->route('onboarding')->with('status', 'verified');
    }
}

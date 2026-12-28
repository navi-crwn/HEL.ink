<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Controllers\SsoController;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\LoginRecorder;
use App\Services\TurnstileService;
use App\Support\AfterLogin;
use App\Support\AuthTime;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function __construct(
        private readonly TurnstileService $turnstile,
        private readonly LoginRecorder $recorder,
    ) {}

    public function create(): View
    {
        return view('auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        if (! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()
                ->withErrors(['turnstile' => __('The security check failed. Please try again.')])
                ->onlyInput('email');
        }
        // Only the right password learns that the account is suspended; everybody else gets the usual "wrong" answer.
        if ($request->authenticate() === User::STATUS_SUSPENDED) {
            \Log::warning('Login attempt by suspended user', ['email' => $request->email, 'ip' => $request->ip()]);

            return redirect()->route('suspended');
        }
        $request->session()->regenerate();
        $user = $request->user();
        if ($user) {
            $this->recorder->record($user, $request->ip(), $request->userAgent(), 'password');
            if (! $user->two_factor_secret || ! $user->two_factor_confirmed_at) {
                $request->session()->put('2fa_verified', true);
                AuthTime::stamp();
            } else {
                AuthTime::awaitSecondFactor();
            }
        }

        return redirect()->intended(AfterLogin::home($request->user()));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->forget('2fa_verified');

        return redirect()->to(SsoController::logoutChain(SsoController::returnTarget($request)));
    }
}

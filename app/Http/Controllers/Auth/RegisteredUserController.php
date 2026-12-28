<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\AddressNotKept;
use App\Rules\AllowedEmailDomain;
use App\Services\TurnstileService;
use App\Support\AuthTime;
use App\Support\Legal;
use App\Support\Username;
use App\Support\Wait;
use Hop\Safety\ClientAddress;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rules;
use Illuminate\View\View;

use function Illuminate\Support\defer;

class RegisteredUserController extends Controller
{
    public function __construct(private readonly TurnstileService $turnstile) {}

    public function create(): View
    {
        $requiredVersion = Legal::requiredVersion();
        Legal::assertUsable($requiredVersion);

        return view('auth.register', [
            'termsVersion' => $requiredVersion,
            'termsArtifact' => $requiredVersion === null ? null : Legal::artifact($requiredVersion),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $requiredVersion = Legal::requiredVersion();
        Legal::assertUsable($requiredVersion);
        $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['bail', 'required', 'string', 'lowercase', 'email', 'max:255', new AllowedEmailDomain, 'unique:'.User::class, new AddressNotKept],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'tos_accepted' => ['required', 'accepted'],
            // While the gate is inactive no version is asked for; when active,
            // only the exact published version required right now is valid —
            // the client cannot name an arbitrary version.
            'terms_version' => $requiredVersion === null ? ['prohibited'] : ['required', 'in:'.$requiredVersion],
        ], [
            'terms_version.required' => __('Please accept the current terms.'),
            'terms_version.in' => __('Please accept the current terms.'),
        ]);
        if (! $this->turnstile->verify($request->input('cf-turnstile-response'), $request->ip())) {
            return back()
                ->withErrors(['turnstile' => __('The security check failed. Please try again.')])
                ->withInput($request->only('name', 'email'));
        }
        $made = 'accounts-made:'.ClientAddress::group($request->ip());
        if (RateLimiter::hit($made, 3600) > (int) config('abuse.register_per_ip_per_hour', 3)) {
            return back()
                ->withErrors(['email' => __('Several accounts were just made from your connection. Try again in :time.', ['time' => Wait::words(RateLimiter::availableIn($made))])])
                ->withInput($request->only('name', 'email'));
        }
        $user = DB::transaction(function () use ($request, $requiredVersion): User {
            $user = User::create([
                'name' => $request->name,
                'email' => $request->email,
                'password' => Hash::make($request->password),
                'role' => User::ROLE_USER,
            ]);
            $user->forceFill(['username' => Username::suggest($user->name, $user)])->saveQuietly();
            if ($requiredVersion !== null) {
                Legal::record($user, Legal::SOURCE_WEB, $requiredVersion);
            }

            return $user;
        });
        Auth::login($user);
        AuthTime::stamp();
        // SMTP can take seconds: send the "confirm your email" message after the response. The welcome mail waits until
        // the address is confirmed (VerifyEmailController), so a stranger's address gets one mail at most from a sign-up.
        defer(fn () => event(new Registered($user)));

        return redirect()->route('verification.notice');
    }
}

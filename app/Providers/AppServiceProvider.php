<?php

namespace App\Providers;

use App\Http\Controllers\BrandAssetController;
use App\Models\User;
use App\Support\HopApps;
use App\Support\Wait;
use Hop\Auth\SessionRevoker;
use Hop\Safety\ClientAddress;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Http\Request;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void {}

    public function boot(): void
    {
        URL::defaults(['v' => BrandAssetController::version()]); // brand image URLs change with the images
        // A hub on a plain http address (at home, by name or IP) has no https to send people to.
        if (config('app.env') === 'production' && ! str_starts_with((string) config('app.url'), 'http://')) {
            URL::forceScheme('https');
        }
        // The framework's @csrf adds autocomplete="off" to the hidden input, which is not valid HTML.
        Blade::directive('csrf', fn () => '<?php echo \'<input type="hidden" name="_token" value="\'.csrf_token().\'">\'; ?>');
        // LinkHop and BioHop keep their sessions in the same table and delete an account's rows on session.revoked. The hub
        // ends its own rows itself (AccountSessions, UserDeletion), so they carry a mark that keeps the apps away from them:
        // without it the window that changed the password was signed out, and a late event ended a newer sign-in. Every way
        // in ends here: password, sign-up, Google and the "remember me" cookie.
        Event::listen(function (Login $event) {
            if ($event->guard === 'web' && session()->isStarted()) {
                session()->put(SessionRevoker::OWNER_KEY, SessionRevoker::HUB);
            }
        });
        // Both mails follow the language of the account, or of the page that asked for them (User::preferredLocale).
        // An address nobody confirmed may be a stranger's: it gets no text the account holder typed, so no name.
        ResetPassword::toMailUsing(function (User $user, string $token) {
            $email = $user->getEmailForPasswordReset();
            $apps = collect(HopApps::all())->pluck('name')->implode(', ');

            return (new MailMessage)
                ->subject(__('Reset your HOP ID password'))
                ->greeting($user->hasVerifiedEmail() ? __('Hello :name,', ['name' => $user->name]) : '')
                ->line($apps !== ''
                    ? __('Someone asked to reset the password of your HOP ID (:email). It is the one account for :apps.', ['email' => $email, 'apps' => $apps])
                    : __('Someone asked to reset the password of your HOP ID (:email).', ['email' => $email]))
                ->action(__('Choose a new password'), hub_url(route('password.reset', ['token' => $token, 'email' => $email], false)))
                ->line(__('The link works for :time and only for this address.', ['time' => Wait::words(60 * (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'))]))
                ->line(__('If you did not ask for this, you can ignore this email: your password stays as it is.'));
        });
        VerifyEmail::toMailUsing(fn (User $user, string $url) => (new MailMessage)
            ->subject(__('Confirm this address for your :app account', ['app' => config('app.name')]))
            ->line(__('Somebody asked to use this address for a :app account. If that was you, confirm it with this link:', ['app' => config('app.name')]))
            ->action(__('Confirm this address'), $url)
            ->line(__('The link works for :time.', ['time' => Wait::words(60 * (int) config('auth.verification.expire', 60))]))
            ->line(__('If it was not you, ignore this email. This address is then not used.')));
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at(match ($proxies) {
                '*' => '*',
                'cloudflare' => [...config('app.cloudflare_ips'), '127.0.0.1', '::1'],
                default => array_map('trim', explode(',', $proxies)),
            });
        }
        // Defined here (not in routes/web.php) so they exist when routes are cached.
        // This one counts every press on the sign-up form, mistakes too; how many accounts one address may make is much
        // lower and counted in RegisteredUserController.
        RateLimiter::for('register', function (Request $request) {
            return Limit::perHour((int) config('abuse.register_attempts_per_ip_per_hour', 30))->by(ClientAddress::group($request->ip()));
        });
    }
}

<?php

use App\Http\Controllers\Admin\AdminAnnouncementController;
use App\Http\Controllers\Admin\AdminAppController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\ApiTokenController;
use App\Http\Controllers\BrandAssetController;
use App\Http\Controllers\ChangelogController;
use App\Http\Controllers\EmailChangeController;
use App\Http\Controllers\FeedbackController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\LauncherController;
use App\Http\Controllers\LegalArtifactController;
use App\Http\Controllers\MarketingPageController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ReminderController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\SitemapController;
use App\Http\Controllers\SsoController;
use App\Http\Controllers\StatsController;
use App\Http\Controllers\StatusController;
use App\Http\Controllers\TimeZoneController;
use App\Http\Controllers\TwoFactorController;
use App\Http\Middleware\AutoLogout;
use App\Http\Middleware\CheckSuspended;
use App\Http\Middleware\NoIndex;
use App\Http\Middleware\NoStoreWhenSignedIn;
use App\Http\Middleware\ProtectPermanentSuperadmin;
use App\Http\Middleware\SetLocale;
use App\Support\FamilyStory;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Http\Request;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\Support\Facades\Route;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/*
|--------------------------------------------------------------------------
| Two hosts, one app
|--------------------------------------------------------------------------
| hel.ink (hop.public_host): the HOP home page, marketing pages, status.
|   No /l/*, /b/* or /api/* here: nginx sends those to LinkHop and BioHop
|   (deploy/nginx/hel.ink.conf). /login and /register bounce to the hub.
| hub.hel.ink (hop.hub_host): accounts (HOP ID), launcher, SSO, settings, admin.
|
| In dev and tests both hosts are "localhost", so every route answers on one
| host; the public-host group is registered last and only adds what the hub
| host does not have.
*/

// Files and numbers that are the same for everybody start no session and set no cookie. Most of them say "public" in
// Cache-Control, so a cache on the way may keep the answer, and a session cookie in it would go to the next visitor as well.
$noSession = [
    EncryptCookies::class, AddQueuedCookiesToResponse::class, StartSession::class, ShareErrorsFromSession::class, ValidateCsrfToken::class,
    SetLocale::class, AutoLogout::class, CheckSuspended::class, NoStoreWhenSignedIn::class, ProtectPermanentSuperadmin::class,
];

$brandFile = '[a-z0-9-]+\.(png|svg|ico)';
$brand = function () use ($brandFile) {
    Route::get('/brand/{v}/logo.png', [BrandAssetController::class, 'show'])->defaults('file', 'logo.png')->where('v', '[a-f0-9]{8}')->name('brand.logo');
    Route::get('/brand/{v}/logo-dark.png', [BrandAssetController::class, 'show'])->defaults('file', 'logo-dark.png')->where('v', '[a-f0-9]{8}')->name('brand.logo.dark');
    Route::get('/brand/{v}/favicon.png', [BrandAssetController::class, 'show'])->defaults('file', 'favicon.png')->where('v', '[a-f0-9]{8}')->name('brand.favicon');
    Route::get('/brand/{v}/{file}', [BrandAssetController::class, 'show'])->where(['v' => '[a-f0-9]{8}', 'file' => $brandFile])->name('brand.asset');
    Route::get('/brand/{file}', [BrandAssetController::class, 'legacy'])->where('file', $brandFile);
};
$plainFiles = function () {
    Route::get('/sitemap.xml', SitemapController::class)->name('sitemap');
    Route::get('/robots.txt', [SitemapController::class, 'robots'])->name('robots');
    Route::get('/status.json', [StatusController::class, 'json'])->name('status.json');
    Route::get('/stats/github.json', [StatsController::class, 'github'])->name('stats.github');
    Route::get('/stats/uptime.json', [StatsController::class, 'uptime'])->name('stats.uptime');
    // Exact local bytes for a registered version; there is no remote URL fetch.
    Route::get('/legal/terms/{version}', [LegalArtifactController::class, 'show'])
        ->where('version', '[A-Za-z0-9][A-Za-z0-9._-]{0,63}')->name('legal.terms.artifact');
};
$marketing = function () {
    Route::get('/changelog', ChangelogController::class)->name('changelog');
    Route::get('/about', [MarketingPageController::class, 'about'])->name('about');
    Route::get('/contact', [MarketingPageController::class, 'contact'])->name('contact');
    Route::get('/privacy', [MarketingPageController::class, 'privacy'])->name('privacy');
    Route::get('/terms', [MarketingPageController::class, 'terms'])->name('terms');
    Route::get('/tos', fn () => redirect()->route('terms', [], 301));
    Route::get('/plans', [MarketingPageController::class, 'plans'])->name('plans');
    Route::get('/help', [MarketingPageController::class, 'help'])->name('help');
    Route::get('/faq', [MarketingPageController::class, 'faq'])->name('faq');
    Route::get('/products', [MarketingPageController::class, 'products'])->name('products');
    // HOP pages (U-07) and one product page per app.
    Route::get('/how-it-works', [MarketingPageController::class, 'howItWorks'])->name('how-it-works');
    Route::get('/security', [MarketingPageController::class, 'security'])->name('security');
    Route::get('/open-source', [MarketingPageController::class, 'openSource'])->name('open-source');
    Route::get('/signup', [MarketingPageController::class, 'signup'])->name('signup');
    Route::get('/status', StatusController::class)->name('status');
    // The read-only feed for the apps: no session, no cookie (outside the web group), the same answer for everybody.
    Route::get('/announcements.json', [AnnouncementController::class, 'feed'])->withoutMiddleware('web')->name('announcements.feed');
    Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
    Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
};

// ---------------------------------------------------------------- hub.hel.ink
// Brand assets and marketing pages answer on both hosts under one route name each,
// so they are registered once, without a domain (route:cache refuses duplicate names).
Route::withoutMiddleware($noSession)->group(function () use ($brand, $plainFiles) {
    $brand();
    $plainFiles();
});
$marketing();

Route::domain(config('hop.hub_host'))->group(function () use ($marketing) {
    Route::get('/', fn () => auth()->check() ? redirect()->route('dashboard') : redirect()->route('login'))->name('hub.home');
    // Shown after an account is deleted (the browser is signed out by then). Someone still signed in
    // has an account, so the page would be wrong for them: they go to their launcher.
    Route::get('/goodbye', fn () => auth()->check() ? redirect()->route('dashboard') : view('goodbye'))->name('goodbye');
    // Onboarding needs a signed-in user: the page reads the account and the POSTs change it.
    Route::middleware(['auth', '2fa'])->group(function () {
        Route::get('/onboarding', fn () => view('auth.onboarding'))->name('onboarding');
        Route::post('/onboarding/skip', fn () => redirect()->route('dashboard'))->name('onboarding.skip');
    });
    // The ticket step decides for itself about guests and `prompt=none` (SsoController::ticket).
    Route::get('/sso/{app}', [SsoController::class, 'ticket'])->where('app', '[a-z0-9-]{1,32}')->middleware('throttle:30,1,sso')->name('sso.ticket');
    // "Continue with Google" in the apps: works for guests too (see SsoController::viaGoogle).
    Route::get('/sso/{app}/google', [SsoController::class, 'viaGoogle'])->where('app', '[a-z0-9-]{1,32}')->middleware('throttle:30,1,sso-google')->name('sso.google');
    // The Feedback form of the whole family: open to guests and members, out of search results. It answers here (the hub
    // host) because the sign-in session lives here; the public host sends visitors on (below).
    Route::middleware(NoIndex::class)->group(function () {
        Route::get('/feedback', [FeedbackController::class, 'create'])->name('feedback.create');
        Route::post('/feedback', [FeedbackController::class, 'store'])->middleware('throttle:60,1,feedback')->name('feedback.store');
        Route::get('/feedback/sent', [FeedbackController::class, 'sent'])->name('feedback.sent');
    });
    // The link in the mail to the old address: no sign-in, a page with one button (mail filters open links by themselves).
    Route::middleware(NoIndex::class)->group(function () {
        Route::get('/email-change/{change}/undo', [EmailChangeController::class, 'showUndo'])->whereNumber('change')->middleware('throttle:20,1,email-undo')->name('email-change.undo');
        Route::post('/email-change/{change}/undo', [EmailChangeController::class, 'undo'])->whereNumber('change')->middleware('throttle:10,1,email-undo-do')->name('email-change.undo.do');
    });
    Route::get('/csrf-token', fn () => response()->json(['token' => csrf_token()])->header('Cache-Control', 'no-store, private'))
        ->middleware('throttle:30,1,csrf-token')->name('csrf.token');

    Route::middleware(['auth'])->group(function () {
        Route::get('/two-factor-challenge', [TwoFactorController::class, 'show'])->name('two-factor.show');
        Route::post('/two-factor-challenge', [TwoFactorController::class, 'verify'])
            // 5 a minute, and at most 15 an hour per account: the per-minute limit alone resets forever.
            ->middleware(['throttle:5,1,two-factor', 'throttle:15,60,two-factor-hour'])->name('two-factor.verify');
    });
    Route::middleware(['auth', '2fa'])->group(function () {
        Route::get('/apps/{app}', [SsoController::class, 'open'])->where('app', '[a-z0-9-]{1,32}')->name('apps.open');
        Route::get('/dashboard', LauncherController::class)->name('dashboard');
        Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
        Route::patch('/profile', [ProfileController::class, 'update'])->middleware('throttle:6,1,profile-write')->name('profile.update');
        // A new address waits for the link we mail there (see EmailChanges); this link works only signed in to the account.
        Route::get('/email-change/{change}/confirm', [EmailChangeController::class, 'confirm'])->whereNumber('change')->middleware('throttle:10,1,email-change')->name('email-change.confirm');
        Route::post('/email-change/resend', [EmailChangeController::class, 'resend'])->middleware('throttle:6,1,email-change-resend')->name('email-change.resend');
        Route::delete('/email-change', [EmailChangeController::class, 'drop'])->name('email-change.drop');
        Route::get('/profile/username-check', [ProfileController::class, 'usernameCheck'])->middleware('throttle:60,1,username-check')->name('profile.username-check');
        Route::post('/profile/avatar', [ProfileController::class, 'storeAvatar'])->middleware('throttle:20,1,avatar')->name('profile.avatar');
        Route::delete('/profile/avatar', [ProfileController::class, 'destroyAvatar'])->name('profile.avatar.destroy');
        Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
        Route::get('/settings', [SettingsController::class, 'index'])->name('settings');
        Route::put('/settings/timezone', [TimeZoneController::class, 'update'])->middleware('throttle:30,1,timezone')->name('settings.timezone');
        Route::post('/settings/export-account', [SettingsController::class, 'exportAccount'])->middleware('throttle:5,1,export-account')->name('settings.export.account');
        Route::post('/settings/2fa/enable', [TwoFactorController::class, 'enable'])->middleware('settings.tab:2fa')->name('settings.2fa.enable');
        Route::post('/settings/2fa/confirm', [TwoFactorController::class, 'confirm'])->middleware('settings.tab:2fa')->name('settings.2fa.confirm');
        Route::delete('/settings/2fa/disable', [TwoFactorController::class, 'disable'])->middleware('settings.tab:2fa')->name('settings.2fa.disable');
        Route::delete('/settings/2fa/pending', [TwoFactorController::class, 'cancel'])->middleware('settings.tab:2fa')->name('settings.2fa.cancel');
        Route::post('/settings/2fa/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])->middleware('settings.tab:2fa')->name('settings.2fa.recovery-codes');
        Route::post('/api-tokens', [ApiTokenController::class, 'store'])->middleware(['verified', 'settings.tab:api'])->name('api-tokens.store');
        Route::delete('/api-tokens/{apiToken}', [ApiTokenController::class, 'destroy'])->middleware('settings.tab:api')->name('api-tokens.destroy');
        Route::get('/api-docs', [ApiTokenController::class, 'docs'])->name('api-docs');
        // The "Hide" button of a reminder card on the dashboard (data-hop-remind): away for seven days.
        Route::post('/reminders/dismiss', [ReminderController::class, 'dismiss'])->middleware('throttle:30,1,reminders')->name('reminders.dismiss');
    });
    Route::middleware(['auth', '2fa', 'verified', 'admin'])->prefix('admin')->name('admin.')->group(function () {
        Route::get('/', fn () => redirect()->route('admin.users.index'))->name('home');
        Route::get('/users', [AdminUserController::class, 'index'])->name('users.index');
        Route::get('/users/{user}', [AdminUserController::class, 'show'])->name('users.show');
        Route::post('/users/{user}/suspend', [AdminUserController::class, 'suspend'])->name('users.suspend');
        Route::post('/users/{user}/activate', [AdminUserController::class, 'activate'])->name('users.activate');
        Route::post('/users/{user}/role', [AdminUserController::class, 'role'])->name('users.role');
        Route::delete('/users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');
        Route::get('/announcements', [AdminAnnouncementController::class, 'index'])->name('announcements.index');
        Route::post('/announcements', [AdminAnnouncementController::class, 'store'])->name('announcements.store');
        Route::put('/announcements/{announcement}', [AdminAnnouncementController::class, 'update'])->name('announcements.update');
        Route::delete('/announcements/{announcement}', [AdminAnnouncementController::class, 'destroy'])->name('announcements.destroy');
        // Admin → Apps: the registry of this hub (list, add with the installer command, switch off, new secret).
        Route::get('/apps', [AdminAppController::class, 'index'])->name('apps');
        Route::post('/apps', [AdminAppController::class, 'store'])->middleware('throttle:20,1,admin-apps')->name('apps.store');
        Route::post('/apps/{slug}/rotate', [AdminAppController::class, 'rotate'])->where('slug', '[a-z]{1,32}')->middleware('throttle:20,1,admin-apps')->name('apps.rotate');
        Route::post('/apps/{slug}/status', [AdminAppController::class, 'status'])->where('slug', '[a-z]{1,32}')->middleware('throttle:20,1,admin-apps')->name('apps.status');
    });
    require __DIR__.'/auth.php';
});

// ---------------------------------------------------------------- hel.ink
Route::domain(config('hop.public_host'))->group(function () {
    Route::get('/', HomeController::class)->name('home');
    if (config('hop.public_host') !== config('hop.hub_host')) {
        // One product page per app (U-07), on the public host only: on the hub host
        // /apps/{app} opens the app through SSO (apps.open, the launcher). On a single-host
        // install the pages are skipped and links fall back to the home page tabs (app_page_url).
        Route::get('/apps', fn () => redirect()->to(route('home').'#apps', 301));
        Route::get('/apps/{app}', [MarketingPageController::class, 'app'])->whereIn('app', FamilyStory::APPS)->name('apps.show');
        // Accounts live on the hub host.
        Route::get('/login', fn () => redirect()->to(hub_url('login')));
        // Before the split, apps (Imperium, NoteHop, …) started sign-in at hel.ink/sso/{app}; it is the hub's now.
        Route::get('/sso/{path}', fn (Request $request, string $path) => redirect()->away(
            hub_url('sso/'.$path).($request->getQueryString() ? '?'.$request->getQueryString() : '')
        ))->where('path', '[a-z0-9-]{1,32}(/google)?');
        Route::get('/register', fn () => redirect()->to(hub_url('register')));
        // Same for the Feedback form: a member is only known on the hub host.
        Route::middleware(NoIndex::class)->group(function () {
            Route::get('/feedback', [FeedbackController::class, 'toHub']);
            Route::get('/feedback/sent', [FeedbackController::class, 'toHub']);
        });
        Route::get('/dashboard', fn () => redirect()->to(hub_url('dashboard')));
    }
});

// Unmatched URLs go through the web middleware group too, so the 404 page knows the visitor's language (SetLocale).
Route::fallback(fn () => abort(404));

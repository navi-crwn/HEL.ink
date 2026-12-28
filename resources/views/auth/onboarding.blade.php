{{-- The first page after the verification link: a short HOP ID welcome, not the old LinkHop tour.
     Three steps: what the account is, the apps it opens, how to keep it safe. The owner gets the hub's own next steps. --}}
@php
    $user = auth()->user();
    $apps = \App\Support\HopApps::all();
    $owner = $user->isSuperAdmin();
    $ssoApp = \App\Http\Controllers\SsoController::cameFrom(request());
    $marks = collect(\Hop\Ui\Assets::family())->keyBy('slug');
@endphp
<x-guest-layout :title="__('Welcome to your HOP ID').' · HOP'">
    <section class="mx-auto max-w-2xl px-1 py-2" data-onboarding>
        <div class="text-center">
            <h1 class="page-title">{{ __('Welcome to your HOP ID') }}</h1>
            <p class="mt-1 text-sm text-muted">{{ $owner ? __('You own this hub. Three things make it ready for people.') : __('One account for every HEL.ink app on this hub.') }}</p>
        </div>
        @if (session('success'))
            <p class="mt-5 rounded-xl border border-emerald-500/30 bg-emerald-500/10 px-4 py-3 text-sm text-ink" role="status">{{ session('success') }}</p>
        @endif
        <ol class="mt-6 grid gap-3">
            <li class="glass-inset flex items-start gap-3 rounded-2xl p-4">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-indigo-500/15 text-sm font-semibold text-indigo-600 dark:text-indigo-300" aria-hidden="true">1</span>
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-ink">{{ __('Your account') }}</h2>
                    <p class="mt-0.5 text-sm text-muted">{{ __('Your name, photo and password live here, in one place. Change them any time in Settings.') }}</p>
                </div>
            </li>
            <li class="glass-inset flex items-start gap-3 rounded-2xl p-4">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-indigo-500/15 text-sm font-semibold text-indigo-600 dark:text-indigo-300" aria-hidden="true">2</span>
                <div class="min-w-0">
                    @if ($owner)
                        <h2 class="text-sm font-semibold text-ink">{{ __('Choose the apps') }}</h2>
                        <p class="mt-0.5 text-sm text-muted">{{ __('Pick the apps this hub offers and connect them. Admin → Apps shows how.') }}</p>
                    @else
                        <h2 class="text-sm font-semibold text-ink">{{ __('Your apps') }}</h2>
                        @if ($apps !== [])
                            <p class="mt-0.5 text-sm text-muted">{{ __('Open any of them from your launcher. You are signed in everywhere at once.') }}</p>
                            <ul class="mt-2 flex flex-wrap gap-2">
                                @foreach ($apps as $app)
                                    <li class="inline-flex items-center gap-1.5 rounded-full border border-slate-500/20 px-2.5 py-1 text-xs text-ink">
                                        @if ($mark = $marks[$app->slug]['icons']['mark']['url'] ?? null)<img src="{{ $mark }}" alt="" width="16" height="16" class="h-4 w-4">@endif
                                        {{ $app->name }}
                                    </li>
                                @endforeach
                            </ul>
                        @else
                            <p class="mt-0.5 text-sm text-muted">{{ __('This hub has no apps yet. They show up in your launcher as soon as the owner adds them.') }}</p>
                        @endif
                    @endif
                </div>
            </li>
            <li class="glass-inset flex items-start gap-3 rounded-2xl p-4">
                <span class="grid h-7 w-7 shrink-0 place-items-center rounded-full bg-indigo-500/15 text-sm font-semibold text-indigo-600 dark:text-indigo-300" aria-hidden="true">3</span>
                <div class="min-w-0">
                    <h2 class="text-sm font-semibold text-ink">{{ __('Keep it safe') }}</h2>
                    @if ($user->hasTwoFactor())
                        <p class="mt-0.5 text-sm text-muted">{{ __('Two-factor is on. Each sign-in asks for a code from your phone.') }}</p>
                    @else
                        <p class="mt-0.5 text-sm text-muted">{{ __('Turn on two-factor: each sign-in then also asks for a code from your phone.') }}</p>
                        <a href="{{ route('settings') }}#2fa" class="btn-link btn-sm -ml-1.5 mt-1">{{ __('Turn on two-factor') }}</a>
                    @endif
                </div>
            </li>
        </ol>
        <div class="mt-6 flex flex-col items-center justify-center gap-2 sm:flex-row">
            @if ($ssoApp)
                <a href="{{ \App\Http\Controllers\SsoController::continueUrl($ssoApp) }}" class="btn-primary w-full sm:w-auto">{{ __('Continue to :app', ['app' => $ssoApp->name]) }}</a>
                <a href="{{ route('dashboard') }}" class="btn-outline w-full sm:w-auto">{{ __('Open my launcher') }}</a>
            @else
                <a href="{{ route('dashboard') }}" class="btn-primary w-full sm:w-auto">{{ __('Open my launcher') }}</a>
            @endif
        </div>
    </section>
</x-guest-layout>

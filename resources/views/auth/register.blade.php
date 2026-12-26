<x-guest-layout>
    <div class="mb-6">
        @php $ssoApp = \App\Http\Controllers\SsoController::cameFrom(request()); @endphp
        <h1 class="page-title">{{ __('Create your HOP ID') }}</h1>
        <p class="mt-1 text-sm text-muted">{{ __('One free account for :apps and every HOP app. Verify your email to get started.', ['apps' => config('app.name').($ssoApp ? ', '.$ssoApp->name : '')]) }}</p>
    </div>
    @if(session('error'))
        <div class="mb-6 rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-800 dark:bg-red-900/20">
            <div class="flex items-start gap-3">
                <svg class="h-5 w-5 text-red-600 dark:text-red-400 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <div class="flex-1">
                    <p class="text-sm font-semibold text-red-900 dark:text-red-100">{{ session('error') }}</p>
                    @if(Str::contains(session('error'), 'exists') || Str::contains(session('error'), 'login'))
                        <a href="{{ route('login') }}" class="btn-danger btn-sm mt-2">
                            <svg class="h-4 w-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 16l-4-4m0 0l4-4m-4 4h14m-5 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h7a3 3 0 013 3v1"/>
                            </svg>
                            {{ __('Log in instead') }}
                        </a>
                    @endif
                </div>
            </div>
        </div>
    @endif
    @php
        $turnstileKey = config('services.turnstile.site_key');
    @endphp
    {{-- The tick survives a failed submit (old input), and the button stays usable: pressing it without the tick says why (HUB2-06). --}}
    <div x-data="{ tosAccepted: @js((bool) old('tos_accepted')), showTosError: false }">
        {{-- "Continue with Google" only when Google sign-in is set up (HUB2-05). --}}
        @if (\App\Http\Controllers\Auth\GoogleAuthController::configured())
        <div class="mb-6">
            <a href="{{ $termsVersion ? route('auth.google.consent') : route('auth.google', ['from_register' => 1]) }}"
               @click.prevent="if (!tosAccepted) { showTosError = true; $refs.tos.focus(); } else { window.location.href = $el.href; }"
               class="btn-outline btn-lg btn-block">
                <svg class="h-5 w-5" viewBox="0 0 24 24" xmlns="http://www.w3.org/2000/svg">
                    <path d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" fill="#4285F4"/>
                    <path d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" fill="#34A853"/>
                    <path d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" fill="#FBBC05"/>
                    <path d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" fill="#EA4335"/>
                </svg>
                <span>{{ __('Continue with Google') }}</span>
            </a>
            <div class="relative my-6">
                <div class="absolute inset-0 flex items-center">
                    <div class="w-full border-t border-gray-300 dark:border-gray-600"></div>
                </div>
                <div class="relative flex justify-center text-sm">
                    <span class="bg-white dark:bg-gray-900 px-4 text-gray-500 dark:text-gray-400">{{ __('Or register with email') }}</span>
                </div>
            </div>
        </div>
        @endif
        <form method="POST" action="{{ route('register') }}"
              x-on:submit.capture="if (!tosAccepted) { $event.preventDefault(); $event.stopImmediatePropagation(); showTosError = true; $refs.tos.focus(); }"
              @if($turnstileKey)
              x-data="turnstileForm(@js($turnstileKey))"
              x-on:submit="handleSubmit($event)"
              @endif>
        @csrf
        @if($termsVersion)
            <input type="hidden" name="terms_version" value="{{ $termsVersion }}">
        @endif
        <div>
            <x-input-label for="name" :value="__('Name')" />
            <x-text-input id="name" class="input-lg" type="text" name="name" :value="old('name')" required autofocus autocomplete="name" />
            <x-input-error :messages="$errors->get('name')" class="mt-2" />
        </div>
        <div class="mt-4">
            <x-input-label for="email" :value="__('Email')" />
            <x-text-input id="email" class="input-lg" type="email" name="email" :value="old('email')" required autocomplete="username" />
            <x-input-error :messages="$errors->get('email')" class="mt-2" />
        </div>
        <div class="mt-4" x-data="{ showPassword: false }">
            <x-input-label for="password" :value="__('Password')" />
            <div class="relative">
                <x-text-input id="password" class="input-lg pr-20"
                                type="password"
                                x-bind:type="showPassword ? 'text' : 'password'"
                                name="password"
                                required autocomplete="new-password" />
                <button
                    type="button"
                    @click="showPassword = !showPassword"
                    class="absolute inset-y-0 right-0 flex items-center px-3 text-xs font-medium text-muted hover:text-ink"
                    tabindex="-1"
                >
                    <span x-show="!showPassword">{{ __('Show') }}</span>
                    <span x-show="showPassword" x-cloak>{{ __('Hide') }}</span>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password')" class="mt-2" />
        </div>
        <div class="mt-4" x-data="{ showConfirm: false }">
            <x-input-label for="password_confirmation" :value="__('Confirm Password')" />
            <div class="relative">
                <x-text-input id="password_confirmation" class="input-lg pr-20"
                                type="password"
                                x-bind:type="showConfirm ? 'text' : 'password'"
                                name="password_confirmation" required autocomplete="new-password" />
                <button
                    type="button"
                    @click="showConfirm = !showConfirm"
                    class="absolute inset-y-0 right-0 flex items-center px-3 text-xs font-medium text-muted hover:text-ink"
                    tabindex="-1"
                >
                    <span x-show="!showConfirm">{{ __('Show') }}</span>
                    <span x-show="showConfirm" x-cloak>{{ __('Hide') }}</span>
                </button>
            </div>
            <x-input-error :messages="$errors->get('password_confirmation')" class="mt-2" />
        </div>
        <input type="hidden" name="tos_accepted" x-bind:value="tosAccepted ? '1' : '0'">
        <div class="mt-4">
            {{-- The Terms link sits outside the label, so it opens the terms in a new tab and never ticks the box. --}}
            <div class="flex items-start gap-3">
                <input
                    id="tos_accepted"
                    type="checkbox"
                    x-ref="tos"
                    x-model="tosAccepted"
                    @change="showTosError = false"
                    @checked(old('tos_accepted'))
                    class="mt-1 rounded-sm border-gray-300 dark:border-gray-700 text-blue-600 focus:ring-blue-500 dark:focus:ring-blue-600 dark:bg-gray-800 cursor-pointer"
                    aria-describedby="tos-error"
                >
                <p class="text-sm text-gray-600 dark:text-gray-400">
                    <label for="tos_accepted" class="cursor-pointer">{{ __('I agree to the Terms of Service.') }}</label>
                    <a href="{{ $termsArtifact ? $termsArtifact['url'] : route('terms') }}" target="_blank" rel="noopener" class="font-medium text-blue-600 hover:underline dark:text-blue-400" data-terms-link>{{ $termsArtifact ? __('Read the terms (version :version)', ['version' => $termsVersion]) : __('Read the terms') }}<span class="sr-only"> ({{ __('opens in a new tab') }})</span></a>
                </p>
            </div>
            <x-input-error :messages="$errors->get('tos_accepted')" class="mt-2" />
            <p id="tos-error" x-show="showTosError" x-cloak class="mt-2 text-sm text-red-600 dark:text-red-400" role="alert">
                {{ __('Tick the box to agree to the Terms of Service, then press the button again.') }}
            </p>
        </div>
        <x-turnstile class="mt-5" size="flexible" />
        <button
            type="submit"
            class="btn btn-lg btn-block btn-primary mt-5"
            x-bind:class="tosAccepted ? '' : 'opacity-70'"
        >
            @if ($turnstileKey)
                <span x-show="!waiting">{{ __('Create HOP ID') }}</span><span x-cloak x-show="waiting">{{ __('Verifying…') }}</span>
            @else
                {{ __('Create HOP ID') }}
            @endif
        </button>
        <p class="mt-5 text-center text-sm text-muted">{{ __('Already have a HOP ID?') }} <a class="font-semibold text-ink hover:underline" href="{{ route('login') }}">{{ __('Sign in') }}</a></p>
    </form>
    </div>
</x-guest-layout>

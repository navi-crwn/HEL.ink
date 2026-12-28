{{-- Cloudflare Turnstile for a form whose x-data includes turnstileForm(siteKey). Without a widget (no keys, or switched off)
     only the messages are left: a refusal is never silent.
     size: normal (300x65), flexible (full width, min 300) or compact. --}}
@props(['size' => 'normal'])
@if (\App\Services\TurnstileService::missing())
    <p {{ $attributes->merge(['class' => 'help-error']) }} role="alert">{{ \App\Services\TurnstileService::message() }}</p>
@elseif (\App\Services\TurnstileService::siteKey())
    @once
        <script nonce="{{ Vite::cspNonce() }}" id="turnstile-script" src="https://challenges.cloudflare.com/turnstile/v0/api.js?render=explicit" async defer></script>
    @endonce
    <div {{ $attributes }}>
        <div x-ref="captcha" data-size="{{ $size }}"></div>
        <p x-cloak x-show="status === 'error'" class="help-error" role="alert">
            {{ __('The security check could not load.') }}
            <button type="button" class="btn-link btn-sm" @click="retry()">{{ __('Try again') }}</button>
        </p>
        <x-input-error :messages="$errors->get('turnstile')" class="mt-2" role="alert" />
        <input type="hidden" name="cf-turnstile-response" :value="token">
    </div>
@else
    <x-input-error :messages="$errors->get('turnstile')" {{ $attributes }} role="alert" />
@endif

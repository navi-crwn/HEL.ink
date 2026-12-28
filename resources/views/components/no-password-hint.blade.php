{{-- Beside a password field: a Google sign-up has no password to type there until one is set. --}}
@if (auth()->user() && ! auth()->user()->hasOwnPassword())
    <p {{ $attributes->merge(['class' => 'text-xs text-muted']) }} data-no-password>{{ __('Signed up with Google? You have no password yet. On the sign-in page, choose "Forgot your password" to set one.') }}</p>
@endif

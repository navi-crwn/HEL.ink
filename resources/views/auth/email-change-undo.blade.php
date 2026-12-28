<x-guest-layout>
    @php
        $title = match ($state) {
            'ask' => __('Keep your old email address?'),
            'done' => __('Your account is back on this address'),
            'taken' => __('This address is on another account'),
            default => __('This link no longer works'),
        };
    @endphp
    <x-slot:title>{{ $title }} · HOP ID</x-slot:title>
    <h1 class="page-title">{{ $title }}</h1>
    <div class="mt-2 space-y-3 text-sm text-muted">
        @if ($state === 'ask')
            <p>{{ $changed ? __('Your HOP ID was moved away from :email.', ['email' => $email]) : __('Somebody who knows your password asked to move your HOP ID away from :email.', ['email' => $email]) }}</p>
            <p>{{ __('This keeps :email on the account, signs everybody out and sends you a link to choose a new password.', ['email' => $email]) }}</p>
            <form method="POST" action="{{ request()->fullUrl() }}">
                @csrf
                <x-primary-button class="btn-lg btn-block mt-3">{{ __('Keep my old address') }}</x-primary-button>
            </form>
            <p>{{ __('If you made the change yourself, close this page.') }}</p>
        @elseif ($state === 'done')
            <p>{{ __('Everybody is signed out. We sent a link to :email: use it to choose a new password, because the old one is known to somebody else.', ['email' => $email]) }}</p>
        @elseif ($state === 'taken')
            <p>{!! __('Write to :email from this address and we will help you.', ['email' => '<a href="mailto:'.e(config('mail.addresses.support', 'support@hel.ink')).'" class="font-medium underline">'.e(config('mail.addresses.support', 'support@hel.ink')).'</a>']) !!}</p>
        @else
            <p>{{ __('The change was already stopped, or it is too long ago. If you cannot get into your account, ask for a new password.') }}</p>
        @endif
    </div>
    @if ($state !== 'ask')
        <div class="mt-6 flex flex-wrap items-center gap-3">
            <a href="{{ route('password.request') }}" class="btn-outline">{{ __('Forgot your password?') }}</a>
            <a href="{{ route('login') }}" class="btn-ghost">{{ __('Back to sign in') }}</a>
        </div>
    @endif
</x-guest-layout>

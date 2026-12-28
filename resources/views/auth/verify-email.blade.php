<x-guest-layout :title="__('Verify your email address').' · HOP'">
    <div class="text-center mb-6">
        <div class="inline-flex items-center justify-center w-16 h-16 rounded-full bg-blue-100 dark:bg-blue-900/30 mb-4">
            <svg class="w-8 h-8 text-blue-600 dark:text-blue-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/>
            </svg>
        </div>
        <h1 class="text-2xl font-bold text-gray-900 dark:text-white">{{ __('Verify your email address') }}</h1>
    </div>
    <div class="mb-6 text-sm text-gray-600 dark:text-gray-400 space-y-2">
        <p>{{ __('Thanks for signing up! Before getting started, please verify your email address by clicking on the link we just sent to:') }}</p>
        <p class="font-semibold text-gray-900 dark:text-white">{{ auth()->user()->email }}</p>
        <p>{{ __("If you didn't receive the email, we will gladly send you another.") }}</p>
    </div>
    @if (session('status') == 'verification-link-sent')
        <div class="mb-4 rounded-lg bg-green-50 dark:bg-green-900/20 border border-green-200 dark:border-green-800 p-4" role="status">
            <div class="flex items-center gap-2">
                <svg class="w-5 h-5 text-green-700 dark:text-green-400" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
                <p class="font-medium text-sm text-green-800 dark:text-green-200">
                    {{ __('A new verification link has been sent to your email address.') }}
                </p>
            </div>
        </div>
    @endif
    @error('email')
        <div class="mb-4 rounded-lg border border-red-200 bg-red-50 p-4 text-sm text-red-800 dark:border-red-900/30 dark:bg-red-900/20 dark:text-red-200" role="alert">{{ $message }}</div>
    @else
        @if (\App\Services\MailAllowance::addressIsFull(auth()->user()->email))
            <p class="mb-4 text-sm text-gray-600 dark:text-gray-400" role="status">{{ __('This address has had all the emails we send it in a day. If the link has not arrived, look in the spam folder and ask for a new one tomorrow.') }}</p>
        @endif
    @enderror
    <div class="mt-6 flex flex-col sm:flex-row items-center justify-between gap-4">
        <form method="POST" action="{{ route('verification.send') }}" class="w-full sm:w-auto">
            @csrf
            <button type="submit" class="btn-primary w-full sm:w-auto">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                {{ __('Resend verification email') }}
            </button>
        </form>
        <form method="POST" action="{{ route('logout') }}" class="w-full sm:w-auto">
            @csrf
            <button type="submit" class="btn-link w-full sm:w-auto">
                {{ __('Sign out') }}
            </button>
        </form>
    </div>
    <div class="mt-6 text-xs text-center text-gray-600 dark:text-gray-400">
        <p>{!! __('Check your inbox and spam folder for the verification email from :sender.', ['sender' => '<strong>'.e(config('mail.from.address')).'</strong>']) !!}</p>
    </div>
</x-guest-layout>

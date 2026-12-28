<x-guest-layout>
    <x-slot:title>{{ __('Account suspended') }} · HOP ID</x-slot:title>
    <div class="mb-6 text-center">
        <div class="mx-auto mb-4 flex h-16 w-16 items-center justify-center rounded-full bg-red-100 dark:bg-red-900/20">
            <svg class="h-8 w-8 text-red-700 dark:text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z" />
            </svg>
        </div>
        <h1 class="text-2xl font-bold text-slate-900 dark:text-white">{{ __('Account suspended') }}</h1>
        <p class="mt-2 text-sm text-slate-600 dark:text-slate-400">
            {{ __('Your HOP ID is suspended, so you cannot sign in to HEL.ink or any HOP app right now.') }}
        </p>
    </div>
    @php($supportEmail = (string) config('mail.addresses.support', 'support@hel.ink'))
    <div class="rounded-xl border border-blue-200 bg-blue-50 p-4 text-sm text-blue-800 dark:border-blue-900/30 dark:bg-blue-900/20 dark:text-blue-200">
        {!! __('If you think this is a mistake, write to :email from the address of your account. We will look at it and reply.', [
            'email' => '<a href="mailto:'.e($supportEmail).'" class="font-medium underline hover:no-underline">'.e($supportEmail).'</a>',
        ]) !!}
    </div>
    <div class="mt-6 text-center">
        <a href="{{ route('login') }}" class="text-sm text-slate-600 hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">
            ← {{ __('Back to sign in') }}
        </a>
    </div>
</x-guest-layout>

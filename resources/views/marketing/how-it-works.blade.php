<x-marketing-layout :title="__('How it works').' · HOP'" :description="__('How HOP works: one account at the hub, one sign-in for every app, one sign-out, and what each app can and cannot see about you.')" :themed="true">
    <section class="mx-auto max-w-3xl px-4 py-10 sm:px-6">
        <h1 class="text-3xl font-bold text-slate-900 sm:text-4xl dark:text-white">{{ __('How it works') }}</h1>
        <div class="mt-6 space-y-4 text-slate-700 dark:text-white/80">
            <p>{{ __('HOP is a family of separate apps that feel like one: one account, one sign-in, one sign-out.') }}</p>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('One account: HOP ID') }}</h2>
            <p>{!! hop_own_hosts(__('Your account lives at the hub, <strong>hub.hel.ink</strong>: email and password or Google, two-factor codes, your profile, API keys, your data download and account deletion. The apps keep no passwords.')) !!}</p>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('Signing in to an app') }}</h2>
            <ol class="list-decimal space-y-1 ps-5">
                <li>{{ __('You press Sign in on an app, for example LinkHop.') }}</li>
                <li>{{ __('The app sends you to the hub. If you are already signed in there, you do not type anything.') }}</li>
                <li>{!! __('The hub sends you back with a <strong>ticket</strong>: signed with that app\'s secret, valid for two minutes, usable once, and only for that app.') !!}</li>
                <li>{{ __('The app checks the ticket and starts its own session.') }}</li>
            </ol>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('Signing out everywhere') }}</h2>
            <p>{{ __('When you sign out, the hub tells every app to end your session there too. You land on the home page.') }}</p>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('Apps talking to each other') }}</h2>
            <p>{{ __('When one app asks another for something (for example, BioHop asking LinkHop for a short link, or the hub telling every app that you deleted your account), the request is signed with a shared secret, carries a timestamp and a one-time nonce, and is refused if it is old or replayed.') }}</p>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('NoteHop is different on purpose') }}</h2>
            <p>{!! __('An encrypted NoteHop note is locked in your browser before it is saved. The key is in the part of the link after <code>#</code>, which browsers never send to a server. HOP ID only decides who can manage a note, never who can read it. A basic note is readable instead, and its link can be a name you choose.') !!}</p>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('FileHop converts in your browser') }}</h2>
            <p>{{ __('FileHop converts images, PDFs, tables, text and archives inside your browser tab. A conversion uploads nothing. A file leaves your device only when you send it yourself, to another device or to PixelHop. Otherwise the server only hands out the app and, if you sign in, keeps your session.') }}</p>
            <h2 class="pt-4 text-xl font-semibold text-slate-900 dark:text-white">{{ __('PayHop makes codes in your browser') }}</h2>
            <p>{{ __('PayHop makes payment QR codes and splits bills inside your browser tab. What you type is not sent to the server; the server only hands out the app and, if you sign in, keeps your session and what you choose to save.') }}</p>
            <p>{!! __('More: <a class="underline" href=":security">:sec</a> · <a class="underline" href=":signup">:sign</a>', ['security' => route('security'), 'sec' => __('Security'), 'signup' => route('signup'), 'sign' => __('How to sign up')]) !!}</p>
        </div>
    </section>
</x-marketing-layout>

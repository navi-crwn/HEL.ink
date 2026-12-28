@php
    $card = 'rounded-3xl border border-slate-200/80 bg-white/70 p-6 dark:border-white/10 dark:bg-white/3';
    $muted = 'text-slate-600 dark:text-white/70';
@endphp
<x-marketing-layout :title="__('Master Privacy Policy') . ' · HOP'" :description="__('The HOP privacy policy: what data the apps keep, how long they keep it, who can see it, and how to download or delete it all.')" :themed="true">
    <section class="mx-auto max-w-4xl px-4 py-14 sm:px-6 space-y-8 text-slate-700 dark:text-white/80 text-sm leading-relaxed">
        <div class="space-y-3">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50/80 px-3 py-1 text-xs font-semibold text-indigo-700 dark:border-indigo-500/20 dark:bg-indigo-500/10 dark:text-indigo-300">
                {{ __('Privacy & Data Protection') }}
            </span>
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-white">{{ __('HOP Master Privacy Policy') }}</h1>
            <p class="text-base {{ $muted }}">
                {{ __('We believe privacy is a fundamental human right. HOP services are designed from the ground up to minimize data collection, prevent surveillance, and never monetize user information.') }}
            </p>
        </div>

        {{-- Core Privacy Commitments --}}
        <div class="{{ $card }} border-emerald-300/60 bg-emerald-50/30 dark:border-emerald-500/20 dark:bg-emerald-950/20">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __('Our Privacy Commitments') }}</h2>
            <ul class="mt-3 grid gap-2 sm:grid-cols-2 text-xs text-slate-700 dark:text-slate-300">
                <li>&check; {{ __('HOP uses no advertising networks and no tracking cookies of its own.') }}</li>
                <li>&check; {{ __('HOP does not sell your data, does not use data brokers, and does not share your personal data with advertisers. The one exception is a tracking pixel that a bio page owner chooses to add (see BioHop below).') }}</li>
                <li>&check; {{ __('Automatic cryptographic hashing of IP addresses in analytics.') }}</li>
                <li>&check; {{ __('Automatic data purging on strict 30-day and 90-day retention schedules.') }}</li>
                <li>&check; {{ __('HOP checks for malware, phishing and illegal material, for safety only: destination links in LinkHop, uploaded files in PixelHop, and content that someone reports, such as bio pages and basic notes. Confirmed harmful or illegal content is blocked. Encrypted notes cannot be inspected, because the server cannot read them.') }}</li>
            </ul>
        </div>

        {{-- Section 1: Account Data (HOP ID) --}}
        <div class="space-y-4">
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('1. Account & Authentication Data') }}</h2>
            <div class="{{ $card }} space-y-3">
                <p class="text-xs leading-relaxed {{ $muted }}">
                    {{ __('When you create a HOP ID at hub.hel.ink, we store your email address, username, and a slow hash of your password, never the password itself. If you sign in via Google OAuth, we receive and verify your email address and profile identity from Google.') }}
                </p>
                <p class="text-xs leading-relaxed {{ $muted }}">
                    {{ __('When you change your email address, we keep the old one for 7 days, so you can take the account back if somebody else made the change. A username you leave, or that belonged to a deleted account, stays unavailable to other people for 90 days. For a deleted account we store the name and the date, not whose it was.') }}
                </p>
                <p class="text-xs leading-relaxed {{ $muted }}">
                    {{ __('We also store your time zone, so the hub can show your sign-ins and activity in your local time. Your browser tells us the zone, and you can change it in Settings.') }}
                </p>
                <p class="text-xs leading-relaxed {{ $muted }}">
                    {{ __('For your account security, we maintain a rolling log of your last 5 sign-ins (timestamp, IP address, device type, and approximate country/city) so you can audit access and detect unauthorized logins. This sign-in history is automatically purged after 90 days.') }}
                </p>
                {{-- The services an operator switched on by name in .env (config/services.php): the page says so by itself. --}}
                @php($asked = array_keys(array_filter((array) config('services.visitor_lookups'))))
                <p class="text-xs leading-relaxed {{ $muted }}">
                    @if ($asked === [])
                        {{ __('The place and the network of a sign-in come from a file on this hub\'s own server. We do not send the IP address of a sign-in to outside lookup services. When the file has no answer, the place stays unknown. Whether a sign-in looks like a VPN or proxy is judged by the name of its network, so some are missed.') }}
                    @else
                        {{ __('This hub sends the IP address of a sign-in, and nothing else about you, to these lookup services, to find the place or to see whether it uses a VPN or proxy: :services.', ['services' => implode(', ', array_map(fn ($service) => \App\Support\OutsideLookups::NAMES[$service] ?? $service, $asked))]) }}
                    @endif
                </p>
            </div>
        </div>

        {{-- Section 2: Application Data Collection --}}
        <div class="space-y-4">
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('2. Application-Specific Data Handling') }}</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                {{-- LinkHop --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">LinkHop</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('We store short-link slugs, destination URLs, and optional link protection passwords. Click analytics record the time, country and city, network provider, device and browser type, and the referring site. We keep a keyed hash of each visitor\'s IP address, never the address itself. The hash changes every day at 00:00 UTC, so a visitor cannot be followed from one day to the next. The country comes from Cloudflare, the city and the network from a file on our own server. Link creators never see visitor IP addresses.') }}
                    </p>
                </div>

                {{-- BioHop --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">BioHop</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('We store bio page layout blocks, links, text, and user-uploaded media (avatars, banners). A bio page owner can add a tracking pixel (Google Analytics, Meta or TikTok). The page owner chooses to add it and is responsible for it; HOP only provides the platform. The pixel loads only after the visitor agrees. When it loads, the visitor\'s browser sends data to that service under its own privacy policy. HOP does not receive or process that data.') }}
                    </p>
                </div>

                {{-- PixelHop --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">PixelHop</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('PixelHop stores the files you upload. When you upload them, photos (JPEG, PNG and WebP) and videos lose their embedded metadata, including GPS location, camera make, model and serial number, and device details. GIFs are stored as you uploaded them. PDFs are compressed, but their document properties are kept, so remove personal details from a PDF before you upload it.') }}
                    </p>
                </div>

                {{-- NoteHop --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">NoteHop</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('Encrypted notes (the default) and their attachments are encrypted in your browser with AES-GCM before anything is sent over the network. The server only receives ciphertext; the key stays in the URL fragment (#k=...) and is never sent to the server. A basic note is not encrypted this way: the server can read it. An encrypted note can be read only by people who have the full link, including the part after #. Share the link only with the people you want to read it.') }}
                    </p>
                </div>

                {{-- FileHop --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">FileHop</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('FileHop converts files inside your browser tab. A conversion sends neither the file nor its name or result to the server. Two things send a file, and only when you press them. Save to PixelHop passes that one result through the FileHop server to your PixelHop library, and FileHop does not keep it. Send to another device moves a file straight between the two devices; the server only sees the code, the connection details and the two IP addresses while they connect. If you sign in with HOP ID, FileHop keeps your HOP ID number, name and email and a session cookie; signing out, or being signed out by the hub, deletes the session.') }}
                    </p>
                </div>

                {{-- PayHop --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">PayHop</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('PayHop builds payment QR codes inside your browser tab. The names, account numbers and amounts you type are not sent to the server. If you sign in with HOP ID, PayHop keeps your HOP ID number, name and email and a session cookie. PayHop stores a payment method or a bill only if you choose to save it: each saved method is encrypted and kept only after you agree to that method, is never written to logs and never shown in the admin panel, and you can delete one method or everything at any time. History keeps your 200 most recent bills.') }}
                    </p>
                </div>

                {{-- Feedback --}}
                <div class="{{ $card }}">
                    <h3 class="font-bold text-slate-900 dark:text-white">{{ __('Feedback') }}</h3>
                    <p class="mt-2 text-xs leading-relaxed {{ $muted }}">
                        {{ __('When you send feedback we keep what you wrote, the kind of report, the app and screen it came from, the app version, your browser and screen size, your language, your IP address, your HOP ID username if you were signed in, and the screenshot if you added one. A screenshot is saved again as a new image, so details hidden in the file, such as the location of a photo, are removed. Only the people who run HOP can read reports, and the form is a single page at hub.hel.ink: the other HOP apps receive nothing from it.') }}
                    </p>
                </div>
            </div>
        </div>

        {{-- Section 3: Data Retention & Purging --}}
        <div class="space-y-4">
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('3. Data Retention Schedules') }}</h2>
            <div class="{{ $card }} space-y-2 text-xs text-slate-600 dark:text-slate-400">
                <p>&bull; <strong>{{ __('Click logs (LinkHop & BioHop):') }}</strong> {{ __('Detailed click logs are permanently purged after 30 days.') }}</p>
                <p>&bull; <strong>{{ __('Authentication & Activity logs:') }}</strong> {{ __('Sign-in history and account activity records are deleted after 90 days.') }}</p>
                <p>&bull; <strong>{{ __('Abuse reports:') }}</strong> {{ __('IP addresses attached to abuse reports are purged after 30 days; closed report records after 180 days.') }}</p>
                <p>&bull; <strong>{{ __('Feedback:') }}</strong> {{ __('The IP address on a feedback report is deleted after 30 days; a finished report after 180 days; any other report after 12 months.') }}</p>
                <p>&bull; <strong>{{ __('FileHop:') }}</strong> {{ __('FileHop stores no files. A FileHop session is deleted when you sign out or when the hub signs you out.') }}</p>
                <p>&bull; <strong>{{ __('PayHop:') }}</strong> {{ __('Nothing is stored unless you save it. A saved payment method stays until you delete it, history keeps the 200 most recent bills, and a PayHop session is deleted when you sign out or when the hub signs you out.') }}</p>
                <p>&bull; <strong>{{ __('Names of deleted links and bio pages:') }}</strong> {{ __('When you delete or rename a short link or a bio page, its old name is held for you for 90 days, so nobody else can take it over. For that we keep the name, the date and your account number. If you delete your account, only the names and the date stay for those 90 days, not whose they were.') }}</p>
                <p>&bull; <strong>{{ __('Expired & Ephemeral Notes:') }}</strong> {{ __('A note with a time limit is deleted within minutes after the time is up. A note with a limit on openings is deleted at once after the last one, its attachments within about ten minutes.') }}</p>
            </div>
        </div>

        {{-- Section 4: Your Rights --}}
        <div class="space-y-4">
            <h2 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('4. Your Rights: Export & Deletion') }}</h2>
            <div class="{{ $card }} space-y-3 text-xs leading-relaxed {{ $muted }}">
                <p>
                    {{ __('In your HOP ID Settings under "Export data" you can download your account records as JSON. The same page links to the exports of LinkHop, BioHop, PixelHop and NoteHop. Encrypted notes are in the NoteHop export only when your vault is unlocked. PayHop has no export yet, so copy your saved payment methods and bills yourself before you delete your account. FileHop stores no files.') }}
                </p>
                <p>
                    {{ __('You may delete your account at any time. Deleting it removes your profile, credentials, short links, bio pages, uploaded media and notes from every HOP service. The names of your links and bio pages stay closed to everybody for 90 days (see section 3). If an app cannot be reached at that moment, the hub sends the deletion again every day until the app accepts it.') }}
                </p>
                <p>
                    {{ __('Backup copies are not edited, so deleted data stays in them until the copy itself is deleted. Daily copies on our own server are deleted after 14 to 23 days. Some weekly, monthly and yearly copies of the shared database are kept longer, up to about two and a half years. Copies stored in another place are thinned out in the same way and deleted after about a year. Copies made before an update have no fixed end date yet.') }}
                </p>
            </div>
        </div>

        {{-- Contact --}}
        <div class="border-t border-slate-200/80 pt-6 dark:border-white/10 space-y-2">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __('5. Privacy Inquiries') }}</h2>
            <p class="text-xs {{ $muted }}">
                {{ __('For privacy questions, data requests, or compliance inquiries:') }}
            </p>
            <div class="flex flex-wrap items-center gap-4 text-xs font-mono">
                <!--email_off-->
                <a href="mailto:privacy@hel.ink" class="text-indigo-600 underline underline-offset-2 hover:text-indigo-700 dark:text-indigo-400">privacy@hel.ink</a>
                <a href="mailto:support@hel.ink" class="text-indigo-600 underline underline-offset-2 hover:text-indigo-700 dark:text-indigo-400">support@hel.ink</a>
                <!--/email_off-->
                <a href="https://github.com/navi-crwn/HEL.ink/issues" target="_blank" rel="noopener noreferrer" class="font-sans text-slate-600 underline hover:text-slate-900 dark:text-slate-400 dark:hover:text-white">{{ __('GitHub Issues') }} &rarr;</a>
            </div>
        </div>
    </section>
</x-marketing-layout>

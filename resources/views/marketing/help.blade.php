@php
    $card = 'rounded-3xl border border-slate-200/80 bg-white/70 p-6 dark:border-white/10 dark:bg-white/3';
    $muted = 'text-slate-600 dark:text-white/70';
    // Where people sign in: hub.hel.ink on hel.ink, this hub's own host when self-hosted.
    $hubHost = preg_replace('#^https?://#', '', rtrim(hub_url(), '/'));
@endphp
<x-marketing-layout :title="__('Help Center') . ' · HOP'" :description="__('Practical guides for HOP ID and every HOP app: registering, two-factor codes, opening apps, shortening links, and backing up or deleting your data.')" :themed="true">
    <section class="mx-auto max-w-4xl px-4 py-14 sm:px-6 space-y-12">
        <div class="space-y-3">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50/80 px-3 py-1 text-xs font-semibold text-indigo-700 dark:border-indigo-500/20 dark:bg-indigo-500/10 dark:text-indigo-300">
                {{ __('Guides & Documentation') }}
            </span>
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-white">{{ __('HOP Help Center') }}</h1>
            <p class="text-lg {{ $muted }}">
                {{ __('Practical guides and instructions for using HOP ID and every application in the HOP family.') }}
            </p>
            @include('partials.feedback-link')
        </div>

        {{-- Guide 1: Getting Started with HOP ID --}}
        <div class="{{ $card }} space-y-4">
            <div class="flex items-center gap-3">
                <span class="flex h-10 w-10 items-center justify-center rounded-2xl bg-indigo-600 text-white font-bold text-sm shadow-md">ID</span>
                <div>
                    <h2 class="text-lg font-bold text-slate-900 dark:text-white">{{ __('Getting Started: Your HOP ID') }}</h2>
                    <p class="text-xs text-indigo-600 dark:text-indigo-400 font-mono">{{ $hubHost }}</p>
                </div>
            </div>
            <ol class="space-y-3 ps-5 list-decimal text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                <li><strong>{{ __('Account Registration:') }}</strong> {{ __('Sign up once at :host/register using your email address or Google Sign-In. You only need one account for the entire family.', ['host' => $hubHost]) }}</li>
                <li><strong>{{ __('Security & Two-Factor Authentication (2FA):') }}</strong> {{ __('Enable two-factor authentication in your HOP ID Settings under Two-factor. Scan the QR code with an authenticator app (e.g. Aegis, 1Password, Google Authenticator) and save your emergency recovery codes in a safe place.') }}</li>
                <li><strong>{{ __('Opening Member Apps:') }}</strong> {{ __('From the central Launcher at :host/dashboard, click on any member app to sign in seamlessly without re-entering your credentials.', ['host' => $hubHost]) }}</li>
                <li><strong>{{ __('Changing Your Email:') }}</strong> {{ __('The new address has to confirm the change. Your old address gets a link that stops the change, and that takes the account back for 7 days after it.') }}</li>
                <li><strong>{{ __('Data Backup & Deletion:') }}</strong> {{ __('In Settings, "Export data" gives you your account data as JSON and links to the exports of the apps. PayHop has no export yet. If you wish to leave, "Delete account" removes your data from every connected app.') }}</li>
            </ol>
        </div>

        {{-- Guides Grid for Apps --}}
        <div class="hop-bento">
            {{-- LinkHop Guide --}}
            @if (\Hop\Ui\Apps::installed('linkhop'))
            <div class="space-y-3" data-spot>
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-indigo-500"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __(':app user guide', ['app' => 'LinkHop']) }}</h2>
                </div>
                <ul class="space-y-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    <li>&bull; <strong>{{ __('Shortening Links:') }}</strong> {{ hop_own_hosts(__('Enter a destination URL, pick an optional custom slug, and click Shorten. Your short link is immediately live at hel.ink/l/{slug}.')) }}</li>
                    <li>&bull; <strong>{{ __('QR Codes:') }}</strong> {{ __('Every short link automatically generates high-resolution QR codes downloadable in SVG, PNG or JPG format.') }}</li>
                    <li>&bull; <strong>{{ __('Password Protection:') }}</strong> {{ __('Add a passcode to any link to require visitors to enter the passphrase before being redirected.') }}</li>
                    <li>&bull; <strong>{{ __('Reporting Abuse:') }}</strong> {{ hop_own_hosts(__('If you encounter a suspicious or malicious short link, click the "Report abuse" button on the error page or visit link.hel.ink/report-abuse.')) }}</li>
                </ul>
                <div class="pt-2 border-t border-slate-200/60 dark:border-white/10">
                    <a href="{{ hop_app_address('linkhop') }}/help" class="text-xs font-semibold text-indigo-600 underline hover:text-indigo-700 dark:text-indigo-400">{{ __('Open LinkHop Help') }} &rarr;</a>
                </div>
            </div>
            @endif

            {{-- BioHop Guide --}}
            @if (\Hop\Ui\Apps::installed('biohop'))
            <div class="space-y-3" data-spot>
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-purple-500"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __(':app user guide', ['app' => 'BioHop']) }}</h2>
                </div>
                <ul class="space-y-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    <li>&bull; <strong>{{ __('Claiming Your Page:') }}</strong> {{ hop_own_hosts(__('Choose your username at hel.ink/b/{yourname}. You can edit your bio page at bio.hel.ink.')) }}</li>
                    <li>&bull; <strong>{{ __('Adding Blocks:') }}</strong> {{ __('Add link cards, social media links, embedded audio/video players, map locations, and contact cards in any order with drag-and-drop reordering.') }}</li>
                    <li>&bull; <strong>{{ __('Selecting Themes:') }}</strong> {{ __('Choose one of 17 ready-made themes in the editor, or set the background, button style and font yourself.') }}</li>
                    <li>&bull; <strong>{{ __('Gated Content:') }}</strong> {{ __('Enable an 18+ content disclaimer or a passcode protection gate in page settings for private or mature portfolios.') }}</li>
                </ul>
                <div class="pt-2 border-t border-slate-200/60 dark:border-white/10">
                    <a href="{{ hop_app_address('biohop') }}/help" class="text-xs font-semibold text-purple-700 underline hover:text-purple-800 dark:text-purple-400">{{ __('Open BioHop Help') }} &rarr;</a>
                </div>
            </div>
            @endif

            {{-- PixelHop Guide --}}
            @if (\Hop\Ui\Apps::installed('pixelhop'))
            <div class="space-y-3" data-spot>
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-cyan-500"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __(':app user guide', ['app' => 'PixelHop']) }}</h2>
                </div>
                <ul class="space-y-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    <li>&bull; <strong>{{ __('Uploading Files:') }}</strong> {{ hop_own_hosts(__('Drag and drop images, short video clips, or PDF documents into pixel.hel.ink to receive instant shareable links at p.hel.ink/{slug}.')) }}</li>
                    <li>&bull; <strong>{{ __('Metadata Sanitization:') }}</strong> {{ __('PixelHop automatically strips GPS location coordinates and camera details from JPEG, PNG and WebP photos and from videos. GIFs and the document properties of a PDF stay as they are.') }}</li>
                    <li>&bull; <strong>{{ __('In-Browser Studio:') }}</strong> {{ __('Crop, resize, compress, convert, adjust, blur or watermark an uploaded image in your browser.') }}</li>
                    <li>&bull; <strong>{{ __('Desktop ShareX:') }}</strong> {{ __('Download your custom .sxcu config file in PixelHop settings to enable one-click screenshot uploads directly from your desktop.') }}</li>
                </ul>
                <div class="pt-2 border-t border-slate-200/60 dark:border-white/10">
                    <a href="{{ hop_app_address('pixelhop') }}/help" class="text-xs font-semibold text-cyan-700 underline hover:text-cyan-800 dark:text-cyan-400">{{ __('Open PixelHop Help') }} &rarr;</a>
                </div>
            </div>
            @endif

            {{-- NoteHop Guide --}}
            @if (\Hop\Ui\Apps::installed('notehop'))
            <div class="space-y-3" data-spot>
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-emerald-500"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __(':app user guide', ['app' => 'NoteHop']) }}</h2>
                </div>
                <ul class="space-y-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    <li>&bull; <strong>{{ __('Writing Encrypted Notes:') }}</strong> {{ hop_own_hosts(__('Type your note at note.hel.ink. Your browser encrypts the content with AES-GCM before it leaves your machine.')) }}</li>
                    <li>&bull; <strong>{{ __('Sharing Secret Links:') }}</strong> {{ hop_own_hosts(__('Copy the generated link (n.hel.ink/{slug}#k=...). The decryption key is embedded in the hash fragment and is never sent to the server.')) }}</li>
                    <li>&bull; <strong>{{ __('Self-Destruct Timers:') }}</strong> {{ __('Let a note delete itself after 1, 3 or 10 openings, or after a time from 10 minutes to 30 days.') }}</li>
                    <li>&bull; <strong>{{ __('Key Responsibility:') }}</strong> {{ __('Nobody can make a new key for you. If you were signed in and saved the note to your account, open My notes, unlock your vault, and the note opens from there. Otherwise an encrypted note stays closed. A basic note has no such key: you only need its link.') }}</li>
                </ul>
                <div class="pt-2 border-t border-slate-200/60 dark:border-white/10">
                    <a href="{{ hop_app_address('notehop') }}/faq" class="text-xs font-semibold text-emerald-700 underline hover:text-emerald-800 dark:text-emerald-400">{{ __('Open NoteHop Help') }} &rarr;</a>
                </div>
            </div>
            @endif

            {{-- FileHop Guide --}}
            @if (\Hop\Ui\Apps::installed('filehop'))
            <div class="space-y-3" data-spot>
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-amber-500"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __(':app user guide', ['app' => 'FileHop']) }}</h2>
                </div>
                <ul class="space-y-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    <li>&bull; <strong>{{ __('Converting Files:') }}</strong> {{ hop_own_hosts(__('Drop files on file.hel.ink, pick a format on each card, press Convert and download the result. Up to 50 files at a time.')) }}</li>
                    <li>&bull; <strong>{{ __('Private by Design:') }}</strong> {{ __('Files are converted inside your browser tab and are not uploaded. A file leaves your device only when you send it yourself: with Send to another device, or with Save to PixelHop.') }}</li>
                    <li>&bull; <strong>{{ __('PDF Tools:') }}</strong> {{ __('Merge several PDFs, split one into pages, rotate it, pick pages, or turn pages into PNG or JPEG images.') }}</li>
                    <li>&bull; <strong>{{ __('Hostile Files:') }}</strong> {{ __('Archives are measured before or while they are unpacked, so zip bombs and paths that point outside the archive are refused.') }}</li>
                </ul>
                <div class="pt-2 border-t border-slate-200/60 dark:border-white/10">
                    <a href="{{ hop_app_address('filehop') }}" class="text-xs font-semibold text-amber-700 underline hover:text-amber-800 dark:text-amber-400">{{ __('Open FileHop') }} &rarr;</a>
                </div>
            </div>
            @endif

            {{-- PayHop Guide --}}
            @if (\Hop\Ui\Apps::installed('payhop'))
            <div class="space-y-3" data-spot>
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-teal-500"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __(':app user guide', ['app' => 'PayHop']) }}</h2>
                </div>
                <ul class="space-y-2 text-xs leading-relaxed text-slate-600 dark:text-slate-400">
                    <li>&bull; <strong>{{ __('Making a Code:') }}</strong> {{ hop_own_hosts(__('Pick a format on pay.hel.ink, fill in the details, check who the code pays, then download the QR.')) }}</li>
                    <li>&bull; <strong>{{ __('Splitting a Bill:') }}</strong> {{ __('Add people and items, set tax and tip, and get each person\'s share with a QR code of their own.') }}</li>
                    <li>&bull; <strong>{{ __('Private by Design:') }}</strong> {{ __('Codes are made inside your browser tab, so what you type is not sent to a server. Saving a payment method is optional and needs a HOP ID.') }}</li>
                    <li>&bull; <strong>{{ __('Not Tested Yet:') }}</strong> {{ __('Each format says so until a real wallet has scanned it. Pay a small amount first before you rely on a code.') }}</li>
                </ul>
                <div class="pt-2 border-t border-slate-200/60 dark:border-white/10">
                    <a href="{{ hop_app_address('payhop') }}" class="text-xs font-semibold text-teal-700 underline hover:text-teal-800 dark:text-teal-400">{{ __('Open PayHop') }} &rarr;</a>
                </div>
            </div>
            @endif
        </div>

        {{-- Troubleshooting & Support --}}
        <div class="{{ $card }} space-y-3">
            <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ __('Troubleshooting & Support') }}</h2>
            <p class="text-xs leading-relaxed {{ $muted }}">
                {{ hop_own_hosts(__('If an application appears down or unresponsive, consult our live status monitor at hel.ink/status. For technical bugs or feature suggestions, please open an issue on our GitHub repository.')) }}
            </p>
            <div class="mt-4 flex flex-wrap gap-3">
                <a href="{{ route('status') }}" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-white dark:text-slate-900">{{ __('Check System Status') }}</a>
                <a href="https://github.com/navi-crwn/HEL.ink/issues" target="_blank" rel="noopener noreferrer" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 dark:border-white/10 dark:text-white/80">{{ __('GitHub Issues') }}</a>
                <a href="{{ route('contact') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 dark:border-white/10 dark:text-white/80">{{ __('Contact Us') }}</a>
            </div>
        </div>
    </section>
</x-marketing-layout>

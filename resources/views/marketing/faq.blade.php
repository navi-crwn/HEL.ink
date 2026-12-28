@php
    $card = 'rounded-3xl border border-slate-200/80 bg-white/70 p-6 dark:border-white/10 dark:bg-white/3';
    $muted = 'text-slate-600 dark:text-white/70';
    // Where people sign in: hub.hel.ink on hel.ink, this hub's own host when self-hosted.
    $hubHost = preg_replace('#^https?://#', '', rtrim(hub_url(), '/'));
@endphp
<x-marketing-layout :title="__('Master FAQ') . ' · HOP'" :description="__('Answers to common questions about HOP: accounts, privacy, languages, open source and how the apps work together.')" :themed="true">
    <section class="mx-auto max-w-4xl px-4 py-14 sm:px-6 space-y-12">
        <div class="space-y-3">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-indigo-200 bg-indigo-50/80 px-3 py-1 text-xs font-semibold text-indigo-700 dark:border-indigo-500/20 dark:bg-indigo-500/10 dark:text-indigo-300">
                {{ __('Frequently Asked Questions') }}
            </span>
            <h1 class="text-3xl font-extrabold tracking-tight text-slate-900 sm:text-4xl dark:text-white">{{ __('Frequently Asked Questions') }}</h1>
            <p class="text-lg {{ $muted }}">
                {{ __('Everything you need to know about HOP, your HOP ID, and each app in our family.') }}
            </p>
        </div>

        {{-- Table of Contents Quick Links --}}
        <div class="flex flex-wrap gap-2 text-xs">
            <a href="#general" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">{{ __('General & HOP ID') }}</a>
            @if (\Hop\Ui\Apps::installed('linkhop'))
            <a href="#linkhop" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">LinkHop</a>
            @endif
            @if (\Hop\Ui\Apps::installed('biohop'))
            <a href="#biohop" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">BioHop</a>
            @endif
            @if (\Hop\Ui\Apps::installed('pixelhop'))
            <a href="#pixelhop" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">PixelHop</a>
            @endif
            @if (\Hop\Ui\Apps::installed('notehop'))
            <a href="#notehop" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">NoteHop</a>
            @endif
            @if (\Hop\Ui\Apps::installed('filehop'))
            <a href="#filehop" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">FileHop</a>
            @endif
            @if (\Hop\Ui\Apps::installed('payhop'))
            <a href="#payhop" class="rounded-xl border border-slate-200 bg-white/80 px-3 py-1.5 font-semibold text-slate-700 transition hover:bg-slate-100 dark:border-white/10 dark:bg-white/5 dark:text-white/80">PayHop</a>
            @endif
        </div>

        {{-- Section 1: General & HOP ID --}}
        <section id="general" class="space-y-4 scroll-mt-24">
            <div class="flex items-center gap-3">
                <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-600 text-white font-bold text-xs">ID</span>
                <h2 class="text-xl font-bold text-slate-900 dark:text-white">{{ __('1. General & HOP ID') }}</h2>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What is HOP and what apps belong to the family?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('HOP is a family of independent, open-source web services: LinkHop (short links & QR codes), BioHop (link-in-bio pages), PixelHop (image and document hosting), NoteHop (zero-knowledge encrypted notes), FileHop (file conversion in the browser), and PayHop (payment QR codes and bill splitting). They are tied together by one account system: your HOP ID.') }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How does Single Sign-On (SSO) work with my HOP ID?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('You sign in once at :host. When you open LinkHop, BioHop, PixelHop, NoteHop, FileHop, or PayHop, you are automatically recognized via signed cryptographic session tickets. You never have to create separate accounts or remember multiple passwords.', ['host' => $hubHost]) }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What is chained logout and how does it protect me?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('When you log out from any member app or the hub, HOP executes a chained logout sequence that securely terminates your active sessions across all connected applications. This ensures that leaving a shared computer leaves no active login behind.') }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Is HOP free? Are there paid tiers, limits, or ads?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Every app is 100% free with no premium paywalls, no subscription tiers, and no advertising. Generous fair-use quotas are applied uniformly to protect server resources from spam and denial-of-service abuse.') }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How is visitor privacy protected across all apps?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('We do not use surveillance trackers, third-party analytics, or data brokers. LinkHop and BioHop count visits with a hash of the IP address that changes every day. The address itself is not stored, and the detailed records are deleted after 30 days.') }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How do I export my data or delete my account?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Open Settings in :host. Under "Export data" you can download your account data as JSON and open the exports of LinkHop, BioHop, PixelHop and NoteHop. PayHop has no export yet. Under "Delete account" you can permanently erase your profile and your data in LinkHop, BioHop, PixelHop, NoteHop, FileHop and PayHop.', ['host' => $hubHost]) }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What languages does HOP support?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ hop_own_hosts(__('hel.ink and HOP ID are available in nine languages: English (default), Chinese (简体中文), German (Deutsch), Bahasa Indonesia, Japanese (日本語), Portuguese (Português do Brasil), Spanish (Español), French (Français), and Russian (Русский). Each app shows the languages it offers in its own language menu.')) }}</p>
                </details>

                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Can I self-host HOP on my own server?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes! Every app is open-source under the MIT license. You can clone the repositories and run the hub and applications behind nginx. The hub, LinkHop and BioHop share one database; every other app has its own database file. Documentation is available in our GitHub repositories.') }}</p>
                </details>
            </div>
        </section>

        {{-- Section 2: LinkHop --}}
        @if (\Hop\Ui\Apps::installed('linkhop'))
        <section id="linkhop" class="space-y-4 scroll-mt-24">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-indigo-500"></span>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white">LinkHop</h2>
                </div>
                <a href="{{ hop_app_address('linkhop') }}/faq" class="text-xs font-semibold text-indigo-600 underline underline-offset-2 dark:text-indigo-400">{{ __('Full LinkHop FAQ') }} &rarr;</a>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ hop_own_hosts(__('Why do short links live at hel.ink/l/{slug}?')) }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('LinkHop uses the /l/ prefix to cleanly isolate short links from bio pages (/b/) and hub marketing pages. Legacy short links without /l/ automatically redirect during the transition period.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Can I choose a custom slug and password-protect my link?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes. When shortening a link, you can specify a custom alias slug and optionally configure a password gate so only people with the passcode can be redirected.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What analytics are recorded when someone clicks my link?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('LinkHop records total clicks, top referrers, device breakdown (mobile vs. desktop), browser families, and countries. IP addresses are hashed and never shown to link owners.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How does LinkHop prevent malware and phishing?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Destination URLs are checked against security blocklists and automated heuristic filters. New and changed links are checked again every hour, and all links every night. Flagged destinations are blocked, and visitors can report suspicious links via the "Report abuse" form.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What happens to the name of a link I delete?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Nobody else can use it for 90 days, so a link people still have does not suddenly lead somewhere else. You can use it again at once. The same goes for a name you change and for the address of a bio page. If you delete your account, its names are closed to everybody for 90 days.') }}</p>
                </details>
                <details class="group p-5">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Can I use LinkHop via API or ShareX?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes. Make an API key in your HOP ID settings and use it with the LinkHop API (:url) or in ShareX. The LinkHop API page has the calls and a ready-made ShareX file.', ['url' => preg_replace('#^https?://#', '', (string) config('hop.apps.linkhop.url')).config('hop.api_docs.linkhop.base')]) }}</p>
                </details>
            </div>
        </section>
        @endif

        {{-- Section 3: BioHop --}}
        @if (\Hop\Ui\Apps::installed('biohop'))
        <section id="biohop" class="space-y-4 scroll-mt-24">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-purple-500"></span>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white">BioHop</h2>
                </div>
                <a href="{{ hop_app_address('biohop') }}/faq" class="text-xs font-semibold text-purple-700 underline underline-offset-2 dark:text-purple-400">{{ __('Full BioHop FAQ') }} &rarr;</a>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ hop_own_hosts(__('How do bio pages work at hel.ink/b/{slug}?')) }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ hop_own_hosts(__('BioHop lets you build a personalized profile page under hel.ink/b/yourname to aggregate your links, social media handles, portfolio, media embeds, and contact details.')) }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What types of blocks can I add to my bio page?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('You can add standard link buttons, rich media embeds (YouTube, Spotify, Soundcloud), interactive maps, image galleries, vCard contact cards, and text notes in any order.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Can I choose how my page looks?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes. BioHop has 17 ready-made themes. You can also set the colors, the font, the button style, a background in one color, a gradient or a picture, and a moving background such as snow or stars.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Can I password-protect or age-gate my page?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes. You can add a passcode gate to keep your bio private, or toggle an 18+ content disclaimer warning visitors before sensitive material is displayed.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Are bio page usernames separate from LinkHop link slugs?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes! LinkHop short links (/l/name) and BioHop profiles (/b/name) exist in separate namespaces. Both can share the same slug without collision.') }}</p>
                </details>
            </div>
        </section>
        @endif

        {{-- Section 4: PixelHop --}}
        @if (\Hop\Ui\Apps::installed('pixelhop'))
        <section id="pixelhop" class="space-y-4 scroll-mt-24">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-cyan-500"></span>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white">PixelHop</h2>
                </div>
                <a href="{{ hop_app_address('pixelhop') }}/faq" class="text-xs font-semibold text-cyan-700 underline underline-offset-2 dark:text-cyan-400">{{ __('Full PixelHop FAQ') }} &rarr;</a>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What media files can I host on PixelHop?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('PixelHop takes photos (JPG, PNG, WebP and GIF), videos (MP4, WebM and MOV) and PDF documents.') }}</p>
                </details>
                @if (\Hop\Ui\Apps::isProduction()) {{-- two hosts only on hel.ink --}}
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ hop_own_hosts(__('What is the difference between pixel.hel.ink and p.hel.ink?')) }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ hop_own_hosts(__('pixel.hel.ink is the application interface where you log in, upload, manage albums, and edit photos. p.hel.ink is the dedicated public content domain serving raw media and shared views (p.hel.ink/{slug}).')) }}</p>
                </details>
                @endif
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Does PixelHop strip GPS location and EXIF metadata?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Yes, from JPEG, PNG and WebP photos and from videos: the GPS location, the camera and its serial number, and details of the device are removed when you upload. GIFs are stored as they are, and a PDF keeps its document properties, so remove personal details from those yourself first.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How do albums and direct links work?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('You can group multiple files into an album with a single shareable link, or copy direct image URLs (/i/slug.png) for embedding in forums, chats, and markdown documents.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How do I configure ShareX or upload via the API?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('In PixelHop, open Settings and download the ShareX file (.sxcu). ShareX then sends your screenshots to PixelHop. For your own scripts, use the PixelHop API with an API key from your HOP ID settings.') }}</p>
                </details>
            </div>
        </section>
        @endif

        {{-- Section 5: NoteHop --}}
        @if (\Hop\Ui\Apps::installed('notehop'))
        <section id="notehop" class="space-y-4 scroll-mt-24">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-emerald-500"></span>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white">NoteHop</h2>
                </div>
                <a href="{{ hop_app_address('notehop') }}/faq" class="text-xs font-semibold text-emerald-700 underline underline-offset-2 dark:text-emerald-400">{{ __('Full NoteHop FAQ') }} &rarr;</a>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How does client-side end-to-end encryption work in NoteHop?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('An encrypted note, which is the default, is locked before it is sent: its text and attachments are encrypted in your browser with AES-GCM. The key is made in your browser and sits in the part of the link after # (#k=...), which browsers do not send to the server.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Does the server ever see my unencrypted note or key?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Not an encrypted note, which is the default: its cryptographic key is in the URL hash fragment, which browsers never send to the server. A basic note is readable by the server.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Can the server recover my note if I lose the link or key?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Nobody can make a new key for you. If you were signed in and saved the note to your account, open My notes, unlock your vault, and the note opens from there. Otherwise an encrypted note stays closed. A basic note has no such key: you only need its link.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('What are self-destructing and burn-after-reading notes?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('A note can delete itself after it was opened once, 3 times or 10 times, or after a time you choose, from 10 minutes to 30 days. Its text is gone at once after the last opening, its attachments within about ten minutes.') }}</p>
                </details>
                @if (\Hop\Ui\Apps::isProduction()) {{-- two hosts only on hel.ink --}}
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ hop_own_hosts(__('What is the difference between note.hel.ink and n.hel.ink?')) }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ hop_own_hosts(__('note.hel.ink is the web application where you write, view, and collaborate on notes. n.hel.ink is the lightweight short redirect domain that keeps URLs compact while preserving the cryptographic fragment (n.hel.ink/slug#k=...).')) }}</p>
                </details>
                @endif
            </div>
        </section>
        @endif

        {{-- Section 6: FileHop --}}
        @if (\Hop\Ui\Apps::installed('filehop'))
        <section id="filehop" class="space-y-4 scroll-mt-24">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-amber-500"></span>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white">FileHop</h2>
                </div>
                <a href="{{ hop_app_address('filehop') }}" class="text-xs font-semibold text-amber-700 underline underline-offset-2 dark:text-amber-400">{{ __('Open FileHop') }} &rarr;</a>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('How does FileHop convert files without uploading them?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Your browser opens the file and converts it in the tab with your own device. The result comes back as a download. A conversion sends nothing to a server.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Which formats can FileHop convert?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Images (PNG, JPEG, WebP, AVIF, GIF, BMP, TIFF, ICO, SVG, HEIC, JPEG XL and camera RAW) to WebP, AVIF, JPEG, PNG, JPEG XL, GIF or PDF. PDFs merged, split, rotated or turned into images. CSV, TSV, JSON and YAML in any direction, and tables from XLSX. Markdown, HTML and plain text. ZIP, TAR and GZIP archives, and checksums. Any file can be packed into a ZIP or GZIP. Video, audio and DOCX are not supported yet.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Do I need a HOP ID to use FileHop?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('No. Every conversion works without an account. With a HOP ID you get a dashboard, you can send files of up to 4 GB instead of 2 GB to another device, and where it is switched on you can save a result to PixelHop.') }}</p>
                </details>
            </div>
        </section>
        @endif

        {{-- Section 7: PayHop --}}
        @if (\Hop\Ui\Apps::installed('payhop'))
        <section id="payhop" class="space-y-4 scroll-mt-24">
            <div class="flex items-center justify-between">
                <div class="flex items-center gap-3">
                    <span class="h-3 w-3 rounded-full bg-teal-500"></span>
                    <h2 class="text-xl font-bold text-slate-900 dark:text-white">PayHop</h2>
                </div>
                <a href="{{ hop_app_address('payhop') }}" class="text-xs font-semibold text-teal-700 underline underline-offset-2 dark:text-teal-400">{{ __('Open PayHop') }} &rarr;</a>
            </div>
            <div class="space-y-3">
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Does PayHop move money?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('No. PayHop only makes the QR code. Your bank or wallet app makes the payment.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Which payment formats does PayHop make?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('Nine: PayPal.me, Cash App, Venmo, Solana Pay, UPI, EPC (SEPA), PromptPay, VietQR and QRIS. A format says so as long as no real wallet has scanned it yet.') }}</p>
                </details>
                <details class="group p-5">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Are my payment details uploaded?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('No. Codes are made in your browser tab. If you sign in and choose to save a payment method, it is stored encrypted and you can delete it at any time.') }}</p>
                </details>
                <details class="{{ $card }}">
                    <summary class="cursor-pointer font-semibold text-slate-900 dark:text-white">{{ __('Do I need a HOP ID to use PayHop?') }}</summary>
                    <p class="mt-3 text-sm leading-relaxed {{ $muted }}">{{ __('No. Every tool works without an account. A HOP ID only adds saved payment methods and history.') }}</p>
                </details>
            </div>
        </section>
        @endif

        {{-- Footer Help Link --}}
        <div class="rounded-2xl border border-slate-200/80 bg-slate-100/50 p-6 text-center text-sm dark:border-white/10 dark:bg-white/5">
            <h3 class="font-bold text-slate-900 dark:text-white">{{ __('Still have questions?') }}</h3>
            <p class="mt-1 {{ $muted }}">{{ __('Explore our detailed guides in the Help Center or get in touch directly.') }}</p>
            <div class="mt-4 flex justify-center gap-3">
                <a href="{{ route('help') }}" class="rounded-xl bg-slate-900 px-4 py-2 text-xs font-semibold text-white dark:bg-white dark:text-slate-900">{{ __('Help Center') }}</a>
                <a href="{{ route('contact') }}" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 dark:border-white/10 dark:text-white/80">{{ __('Contact Us') }}</a>
            </div>
        </div>
    </section>
</x-marketing-layout>

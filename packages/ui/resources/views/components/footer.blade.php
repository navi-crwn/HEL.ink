@props([
    'app' => 'hub',
    'name' => 'HEL.ink',
    'tagline' => 'One hop to every app.',
    'repo' => 'https://github.com/navi-crwn/HEL.ink',
    'featuresUrl' => '/features',
    'statusUrl' => '/status',
    'abuseUrl' => null, // default: LinkHop's report form when LinkHop is installed here, else no link
    'feedbackUrl' => null, // the Feedback form of the hub; no link when the hub has none
    'languages' => false, // deprecated, ignored: the language menu lives in the top bar
])
@php
    // Only the apps installed here, each at this install's address (never production hel.ink on a self-hosted hub).
    $family = \Hop\Ui\Apps::family($app);
    if ($abuseUrl === null) {
        $linkhop = collect($family)->firstWhere('slug', 'linkhop');
        $abuseUrl = $linkhop ? rtrim((string) $linkhop['url'], '/').'/report-abuse' : null;
    }
    $hopMark = collect(\Hop\Ui\Assets::manifest()['apps'] ?? [])->firstWhere('slug', 'hub')['icons']['mark']['url'] ?? null;
@endphp
<footer {{ $attributes->merge(['class' => 'hop-footer border-t border-slate-200/80 bg-slate-50/50 py-12 text-sm dark:border-white/10 dark:bg-slate-950/40']) }}>
    <div class="mx-auto max-w-6xl px-4 sm:px-6">
        @isset($brand)
            <div class="hop-footer-brand mb-8">{{ $brand }}</div>
        @else
            {{-- Family row, first inside the footer: HOP ID mark + "Part of HEL.ink", for everyone. --}}
            <a href="{{ \Hop\Ui\Apps::siteUrl() }}" class="mb-8 flex w-fit items-center gap-2.5 text-[13px] text-slate-500 dark:text-slate-400">
                @if ($hopMark)<img src="{{ $hopMark }}" alt="" width="20" height="20" class="h-5 w-5 rounded">@endif
                <span>{!! __('Part of :name', ['name' => '<b class="font-medium text-slate-900 dark:text-white">HEL.ink</b>']) !!}</span>
            </a>
        @endisset
        <div class="grid grid-cols-2 gap-8 md:grid-cols-4 lg:gap-12">
            {{-- Column 1: App --}}
            <div class="space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-900 dark:text-white">{{ $name }}</h3>
                <ul class="space-y-2 text-slate-600 dark:text-slate-400">
                    <li><a href="/about" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('About') }}</a></li>
                    @if ($featuresUrl)
                        <li><a href="{{ $featuresUrl }}" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Features') }}</a></li>
                    @endif
                    <li><a href="{{ $statusUrl }}" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Status') }}</a></li>
                    <li><a href="/changelog" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Changelog') }}</a></li>
                    @if ($repo)
                        <li><a href="{{ $repo }}" target="_blank" rel="noopener noreferrer" class="transition hover:text-slate-900 dark:hover:text-white">GitHub</a></li>
                    @endif
                </ul>
            </div>

            {{-- Column 2: Support --}}
            <div class="space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-900 dark:text-white">{{ __('Support') }}</h3>
                <ul class="space-y-2 text-slate-600 dark:text-slate-400">
                    <li><a href="/help" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Help') }}</a></li>
                    @if ($feedbackUrl)
                        <li><a href="{{ $feedbackUrl }}" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Feedback') }}</a></li>
                    @endif
                    <li><a href="/faq" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('FAQ') }}</a></li>
                    <li><a href="/contact" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Contact') }}</a></li>
                    @if ($abuseUrl)
                        <li><a href="{{ $abuseUrl }}" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Report abuse') }}</a></li>
                    @endif
                </ul>
            </div>

            {{-- Column 3: Policies --}}
            <div class="space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-900 dark:text-white">{{ __('Policies') }}</h3>
                <ul class="space-y-2 text-slate-600 dark:text-slate-400">
                    <li><a href="/terms" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Terms') }}</a></li>
                    <li><a href="/privacy" class="transition hover:text-slate-900 dark:hover:text-white">{{ __('Privacy') }}</a></li>
                </ul>
            </div>

            {{-- Column 4: HOP Family (installed apps only) --}}
            <div class="space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-900 dark:text-white">{{ __('HOP Family') }}</h3>
                <ul class="space-y-2 text-slate-600 dark:text-slate-400">
                    @foreach ($family as $fapp)
                        <li>
                            @if ($fapp['current'])
                                <span class="inline-flex items-center gap-2 font-medium text-slate-900 dark:text-white" aria-current="page">@if (! empty($fapp['icons']['mark']['url']))<img src="{{ $fapp['icons']['mark']['url'] }}" alt="" width="16" height="16" loading="lazy" class="h-4 w-4 shrink-0 rounded">@endif{{ $fapp['name'] }}</span>
                            @else
                                <a href="{{ $fapp['url'] }}" class="inline-flex items-center gap-2 transition hover:text-slate-900 dark:hover:text-white">@if (! empty($fapp['icons']['mark']['url']))<img src="{{ $fapp['icons']['mark']['url'] }}" alt="" width="16" height="16" loading="lazy" class="h-4 w-4 shrink-0 rounded">@endif{{ $fapp['name'] }}</a>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </div>
        </div>

        {{-- Bottom row: licence, right-aligned on desktop and centred on phones --}}
        <div class="mt-12 flex flex-col items-center gap-4 border-t border-slate-200/80 pt-8 sm:flex-row sm:justify-end dark:border-white/10">
            <p class="text-center font-mono text-xs sm:text-right text-slate-500 dark:text-slate-400">
                &copy; {{ date('Y') }} navi-crwn · {{ __('Open source under MIT License') }}
            </p>
        </div>
    </div>
</footer>

@php
    $stories = \App\Support\FamilyStory::all();
@endphp
@push('head')
    {{-- Structured data, not a script that runs: the apps come from the same registry as the page (HopApps::all()). --}}
    <script type="application/ld+json" nonce="{{ Vite::cspNonce() }}">{!! json_encode(\App\Support\Seo::homeGraph($apps), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP) !!}</script>
    <link rel="stylesheet" href="{{ asset('hop-assets/v9/hop-home.css') }}">
    <script src="{{ asset('hop-assets/v9/hop-hero3d.js') }}" defer></script>
    <script src="{{ asset('hop-assets/v9/hop-home.js') }}" defer></script>
    @vite(['resources/css/home.css', 'resources/css/coss-home.css', 'resources/js/home.js'])
@endpush
<x-marketing-layout :title="'HEL.ink · '.__('One account. Every HOP app.')" :themed="true" :back="false" :alternates="true">
<div class="hop-home">
    <section class="h-hero" aria-labelledby="home-title">
        <div><span class="h-chip">@if ($stories){{ count($stories) }} {{ __('apps') }} · @endif{{ __('Open source') }}</span><h1 id="home-title">{{ __('One account.') }} <em>{{ __('Every HOP app.') }}</em></h1><p class="h-lead">{{ __('Short links, a page for your links, images, private notes and file conversion. One free HOP ID connects them all.') }}</p><div class="h-cta"><a class="h-pill dark" href="{{ hub_url('register') }}">{{ __('Create HOP ID') }}</a>@if ($stories)<a class="h-pill" href="#{{ array_key_first($stories) }}">{{ __('See the apps') }}</a>@endif</div>
        @foreach ($announcements as $a)<aside><a href="{{ route('announcements.show', $a) }}">{{ $a->title }} ↗</a></aside>@endforeach
        </div><x-home-art preset="hub" name="HOP ID" :eager="true" />
    </section>
    @php
        $commits = app(\App\Support\GithubStats::class)->totalCommits();
        $repoCount = count((array) config('hop.github.repos', []));
    @endphp
    <div class="hx-marq" data-hx-marq aria-label="{{ __('What you get') }}"><div>@foreach (['One free account', 'A family of apps', 'Short links', 'Link in bio', 'Image hosting', 'Private notes', 'File conversion', 'No ads', 'No trackers', 'Open source', 'Self-host if you like'] as $t)<span>{{ __($t) }}</span>@endforeach</div></div>
    <div class="hx-nums hop-bento" data-tiles data-hx-nums>
        @if ($stories)
            <div data-spot><b data-count="{{ count($stories) }}">{{ count($stories) }}</b><span>{{ __('apps') }}</span></div>
        @endif
        <div data-spot><b data-count="{{ count(\Hop\Ui\Locales::codes()) }}">{{ count(\Hop\Ui\Locales::codes()) }}</b><span>{{ __('languages') }}</span></div>
        <div data-spot><b data-count="0">0</b><span>{{ __('ads and trackers') }}</span></div>
        @if ($commits !== null)
            <div data-spot><b data-count="{{ $commits }}">{{ number_format($commits) }}</b><span>{{ __('commits in the open') }}</span></div>
        @else
            <div data-spot><b data-count="{{ $repoCount }}">{{ $repoCount }}</b><span>{{ __('open source repositories') }}</span></div>
        @endif
    </div>
    {{-- A hub without apps (fresh from install.sh) has nothing to connect yet. --}}
    @includeWhen($stories !== [], 'partials.home-account')
    <span id="apps" aria-hidden="true"></span>
    @foreach ($stories as $slug => $app)
    <section id="{{ $slug }}" class="h-sec h-app" style="--app-accent: {{ $app['color'] }}" aria-labelledby="{{ $slug }}-title" data-app-section="{{ $slug }}">
        <div class="h-app-copy"><span class="h-tag" data-rv><img src="{{ $app['mark'] }}" alt="" width="28" height="28">{{ $app['name'] }}</span><h2 id="{{ $slug }}-title" data-split><em>{{ $app['kicker'] }}</em></h2><p class="h-sub" data-rv>{{ $app['story'] }}</p>
            <ul class="h-feats">@foreach ($app['steps'] as [$title, $description])<li><span aria-hidden="true">✓</span><span><b>{{ $title }}</b>{{ $description }}</span></li>@endforeach</ul>
            <div class="h-cta"><a class="h-pill dark" href="{{ hop_app_url($slug, $app['url']) }}">{{ __('Open :app', ['app' => $app['name']]) }}</a><a class="h-pill" href="{{ $app['url'] }}/#features"><span aria-hidden="true">{{ __('Learn more') }}</span><span class="sr-only">{{ __('Learn more about :app', ['app' => $app['name']]) }}</span></a></div>
        </div><div><x-home-art :preset="$slug" :name="$app['name']" />@include('partials.home-mini-demo')</div>
    </section>
    @endforeach
    @include('partials.home-open')
    @include('partials.home-faq')
    <section class="hx hx-final" aria-labelledby="final-title">
        <div class="hx-wrap"><h2 id="final-title"><span>{{ __('One small hop.') }} <em>{{ __('So many possibilities.') }}</em></span></h2><p class="h-sub"><span>{{ __('Short links, a page for your links, images, private notes and file conversion. One free HOP ID connects them all.') }}</span></p><div class="h-cta"><a class="h-pill dark" href="{{ hub_url('register') }}">{{ __('Create HOP ID') }}</a>@if ($stories)<a class="h-pill" href="#{{ array_key_first($stories) }}">{{ __('See the apps') }}</a>@endif</div></div>
    </section>
</div>
</x-marketing-layout>

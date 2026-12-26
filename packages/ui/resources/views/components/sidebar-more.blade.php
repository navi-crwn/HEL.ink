{{-- The light foot of a dashboard sidebar: the secondary links (Help, Feedback, Terms, Privacy, Changelog, GitHub,
     Announcements, …) folded under one "More", then "Part of HEL.ink". The colour choice is not here any more: it
     lives in the account menu (<x-hop::account-menu palettes />).
     Give the addresses the app has; a link without an address is left out. `links` adds or replaces entries
     (label => url, in order). The fold opens on its own when the current page is one of its links. --}}
@props([
    'helpUrl' => null,
    'feedbackUrl' => null,
    'termsUrl' => null,
    'privacyUrl' => null,
    'changelogUrl' => null,
    'githubUrl' => null,
    'announcementsUrl' => null,
    'statusUrl' => null,
    'links' => [],
    'partOf' => true,
    'markUrl' => null,
])
@php
    $items = array_filter([
        __('Help') => $helpUrl,
        __('Feedback') => $feedbackUrl,
        __('Announcements') => $announcementsUrl,
        __('Status') => $statusUrl,
        __('Terms') => $termsUrl,
        __('Privacy') => $privacyUrl,
        __('Changelog') => $changelogUrl,
        'GitHub' => $githubUrl,
    ]);
    foreach ((array) $links as $label => $url) {
        if ($url) {
            $items[$label] = $url;
        } else {
            unset($items[$label]);
        }
    }
    $here = rtrim(url()->current(), '/');
    $open = collect($items)->contains(fn ($u) => rtrim(strtok((string) $u, '?#'), '/') === $here);
    $mark = $markUrl ?? (collect(\Hop\Ui\Assets::manifest()['apps'] ?? [])->firstWhere('slug', 'hub')['icons']['mark']['url'] ?? null);
@endphp
<div {{ $attributes->merge(['class' => 'hop-more']) }} data-hop-more>
    @if ($items !== [])
        <details class="hop-more-fold" @if ($open) open @endif>
            <summary class="nav-item"><span class="flex-1">{{ __('More') }}</span><svg class="hop-more-chev h-3.5 w-3.5 opacity-60" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6"/></svg></summary>
            <ul class="hop-more-list">
                @foreach ($items as $label => $url)
                    @php $external = ! str_starts_with((string) $url, '/') && parse_url((string) $url, PHP_URL_HOST) !== request()->getHost(); @endphp
                    <li><a href="{{ $url }}"{!! $external ? ' rel="noopener"' : '' !!}>{{ $label }}</a></li>
                @endforeach
            </ul>
        </details>
    @endif
    @if ($partOf)
        <p class="hop-more-partof" data-part-of>
            @if ($mark)<img src="{{ $mark }}" alt="" width="20" height="20">@endif
            <span>{!! str_replace('@@N@@', '<a href="'.e(\Hop\Ui\Apps::siteUrl()).'">HEL.ink</a>', e(__('Part of :name', ['name' => '@@N@@']))) !!}</span>
        </p>
    @endif
</div>
@once
<style nonce="{{ \Hop\Ui\Assets::nonce() }}">
.hop-more{border-top:1px solid rgb(100 116 139 / .12);padding-top:6px}.hop-more-fold>summary{list-style:none;cursor:pointer;font-size:13px}.hop-more-fold>summary::-webkit-details-marker{display:none}.hop-more-fold[open] .hop-more-chev{transform:rotate(180deg)}.hop-more-list{display:grid;gap:2px;margin:2px 0 4px;padding:0 0 0 12px;list-style:none;font-size:12px}.hop-more-list a{display:flex;align-items:center;min-height:28px;padding:0 10px;border-radius:8px;color:inherit;opacity:.75;text-decoration:none}.hop-more-list a:hover{opacity:1;text-decoration:underline}.hop-more-partof{display:flex;align-items:center;gap:8px;margin:6px 0 0;padding:0 10px;font-size:12px;opacity:.75}.hop-more-partof img{width:20px;height:20px;border-radius:6px}.hop-more-partof a{color:inherit;font-weight:600;text-decoration:none}.hop-more-partof a:hover{text-decoration:underline}
</style>
@endonce

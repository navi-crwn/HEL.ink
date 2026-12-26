{{-- The family error page from hop-ui (one look in every app): HOP ID, a short menu, "Back" and the way home
     (the dashboard for a member, the home page for a visitor). --}}
@php
    [$homeUrl, $homeLabel] = hop_error_home();
    try {
        $menu = [__('Status') => route('status'), __('Help') => route('help')];
    } catch (\Throwable) {
        $menu = [];
    }
@endphp
<x-hop::error-page code="500" app-name="HOP ID" :home-url="$homeUrl" :home-label="$homeLabel" :menu="$menu" :family="false">
    @if (config('app.debug') && isset($exception))
        <p class="hop-err-msg" data-debug>{{ $exception->getMessage() }}</p>
    @endif
</x-hop::error-page>

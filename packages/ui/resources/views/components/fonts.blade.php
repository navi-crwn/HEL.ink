{{-- HOP family typography (Inter, Instrument Serif, JetBrains Mono), self-hosted on hel.ink
     (or on this hub's own /hop-assets/ when hop-ui.assets.local_base is set).
     Put in <head>; then use var(--hop-font-display|body|mono) or the app's Tailwind tokens. --}}
@php($css = \Hop\Ui\Assets::asset('fonts_css'))
@if ($css)
    @php($fontsOrigin = \Hop\Ui\Assets::origin($css['url']))
    @if ($fontsOrigin)
        <link rel="preconnect" href="{{ $fontsOrigin }}" crossorigin>
    @endif
    <link rel="stylesheet" href="{{ $css['url'] }}" integrity="{{ $css['integrity'] }}" crossorigin="anonymous">
@endif

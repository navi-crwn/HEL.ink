{{-- The family's error page (403, 404, 419, 429, 500, 503, …), the same in every Laravel app: the app's name and mark,
     a short menu (this app's home and the installed HOP apps), one plain sentence, and "Back" / "Home".
     The page is self-contained (its own small stylesheet, no Vite build), so it also draws when the app is broken.
     The app chooses the words: <x-hop::error-page code="404" :title="__('Link not found')" :message="…" />.
     Without title and message the defaults for the code are used ("Page not found", …).
     Use it from resources/views/errors/404.blade.php: @include('hop::errors.404'), or the component directly. --}}
@props([
    'code' => 404,
    'title' => null,
    'message' => null,
    'appName' => null,
    'homeUrl' => null,
    'homeLabel' => null,
    'menu' => null,
    'family' => true,
    'back' => true,
])
@php
    $code = (int) $code;
    $defaults = [
        401 => [__('Please sign in'), __('Sign in to open this page.')],
        403 => [__('You can’t open this page'), __('Your account does not have access to this page. If you think it should, ask the owner of this site.')],
        404 => [__('Page not found'), __('This page does not exist or has moved. Check the address, or go back.')],
        410 => [__('Page not found'), __('This page was removed and is not coming back.')],
        419 => [__('This page has expired'), __('The page was open for too long. Go back, reload it and try again.')],
        429 => [__('Too many tries'), __('Please wait a minute, then try again.')],
        500 => [__('Something went wrong'), __('We could not open this page. Please try again in a minute.')],
        503 => [__('Back soon'), __('This site is being updated. Please try again in a few minutes.')],
    ];
    [$defTitle, $defMessage] = $defaults[$code] ?? ($code >= 500 ? $defaults[500] : $defaults[404]);
    $title ??= $defTitle;
    $message ??= $defMessage;
    $appName ??= (string) config('app.name', 'HOP');
    $homeUrl ??= url('/');
    $homeLabel ??= __('Home');
    $current = (string) config('hop.current', '');
    try {
        $manifestApps = collect(\Hop\Ui\Assets::manifest()['apps'] ?? []);
        $mark = $manifestApps->firstWhere('slug', $current)['icons']['mark']['url'] ?? $manifestApps->firstWhere('slug', 'hub')['icons']['mark']['url'] ?? null;
        $familyItems = $family ? array_values(array_filter(\Hop\Ui\Apps::family($current), fn ($a) => ! $a['current'])) : [];
    } catch (\Throwable) {
        $mark = null;
        $familyItems = [];
    }
    $links = is_array($menu) ? $menu : [];
    $nonce = \Hop\Ui\Assets::nonce();
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>{{ $title }} · {{ $appName }}</title>
    <script @if ($nonce) nonce="{{ $nonce }}" @endif>try{var m=document.cookie.match(/(?:^|; )hop_theme=(light|dark)/),t=m?m[1]:localStorage.getItem('helink-theme');if(t==='dark'||(!t&&matchMedia('(prefers-color-scheme: dark)').matches))document.documentElement.classList.add('dark');var p=document.cookie.match(/(?:^|; )hop_palette=(mist|sand)/);if(p)document.documentElement.dataset.palette=p[1];}catch(e){}</script>
    <x-hop::fonts />
    <style @if ($nonce) nonce="{{ $nonce }}" @endif>
        *{box-sizing:border-box}html{color-scheme:light}html.dark{color-scheme:dark}
        body{margin:0;min-height:100vh;display:flex;flex-direction:column;font-family:var(--hop-font-body,Inter,ui-sans-serif,system-ui,sans-serif);color:#172033;background:radial-gradient(1200px 600px at 10% -10%,#e0e7ff 0,transparent 60%),radial-gradient(900px 500px at 110% 10%,#fce7f3 0,transparent 55%),#f8fafc}
        .dark body{color:#f1f5f9;background:radial-gradient(1200px 600px at 10% -10%,#312e8155 0,transparent 60%),radial-gradient(900px 500px at 110% 10%,#83184355 0,transparent 55%),#0b1020}
        a{color:inherit}
        .hop-err-top{display:flex;flex-wrap:wrap;align-items:center;gap:8px 16px;margin:12px;padding:10px 14px;border:1px solid #cbd5e180;border-radius:18px;background:#ffffffb3;backdrop-filter:blur(12px)}
        .dark .hop-err-top{background:#151b2bb3;border-color:#39415580}
        .hop-err-brand{display:flex;align-items:center;gap:10px;font-weight:600;text-decoration:none}
        .hop-err-brand img{width:28px;height:28px;border-radius:8px}
        .hop-err-menu{display:flex;flex-wrap:wrap;gap:4px;margin:0 0 0 auto;padding:0;list-style:none;font-size:14px}
        .hop-err-menu a{display:flex;align-items:center;gap:6px;min-height:36px;padding:0 10px;border-radius:10px;text-decoration:none;opacity:.8}
        .hop-err-menu a:hover{opacity:1;background:#6366f115}
        .hop-err-menu img{width:16px;height:16px;border-radius:4px}
        main{flex:1;display:grid;place-items:center;padding:24px}
        .hop-err-card{width:min(520px,100%);padding:32px;border:1px solid #cbd5e180;border-radius:24px;background:#ffffffcc;box-shadow:0 18px 55px #0f172a14;text-align:center}
        .dark .hop-err-card{background:#151b2bcc;border-color:#39415580}
        .hop-err-code{margin:0;font:600 13px/1 var(--hop-font-mono,ui-monospace,monospace);letter-spacing:.2em;color:#4f46e5}.dark .hop-err-code{color:#a5b4fc}
        h1{margin:12px 0 8px;font-family:var(--hop-font-display,inherit);font-size:30px;font-weight:600;line-height:1.2}
        .hop-err-msg{margin:0 auto;max-width:42ch;line-height:1.55;opacity:.8}
        .hop-err-actions{display:flex;flex-wrap:wrap;justify-content:center;gap:10px;margin-top:24px}
        .hop-err-actions a,.hop-err-actions button{display:inline-flex;align-items:center;gap:6px;min-height:44px;padding:0 18px;border-radius:14px;font:600 15px/1 inherit;text-decoration:none;cursor:pointer}
        .hop-err-home{border:0;background:#0f172a;color:#fff}.dark .hop-err-home{background:#f1f5f9;color:#0f172a}
        .hop-err-back{border:1px solid #cbd5e1;background:none;color:inherit}.dark .hop-err-back{border-color:#394155}
        :focus-visible{outline:2px solid var(--hop-focus,#4f46e5);outline-offset:2px}.dark :focus-visible{outline-color:var(--hop-focus,#a5b4fc)}
        @media(max-width:560px){.hop-err-menu{margin:0;width:100%}.hop-err-card{padding:24px}h1{font-size:25px}.hop-err-actions a,.hop-err-actions button{flex:1;justify-content:center}}
    </style>
</head>
<body>
    <header class="hop-err-top">
        <a class="hop-err-brand" href="{{ $homeUrl }}">
            @if ($mark)<img src="{{ $mark }}" alt="" width="28" height="28">@endif
            <span>{{ $appName }}</span>
        </a>
        @if ($links !== [] || $familyItems !== [])
            <nav aria-label="{{ __('Menu') }}">
                <ul class="hop-err-menu">
                    @foreach ($links as $label => $url)
                        <li><a href="{{ $url }}">{{ $label }}</a></li>
                    @endforeach
                    @foreach ($familyItems as $item)
                        <li><a href="{{ $item['open'] }}">@if (! empty($item['icons']['mark']['url']))<img src="{{ $item['icons']['mark']['url'] }}" alt="" width="16" height="16">@endif{{ $item['slug'] === 'hub' ? 'HOP ID' : $item['name'] }}</a></li>
                    @endforeach
                </ul>
            </nav>
        @endif
    </header>
    <main>
        <div class="hop-err-card" data-hop-error="{{ $code }}">
            <p class="hop-err-code">{{ $code }}</p>
            <h1>{{ $title }}</h1>
            <p class="hop-err-msg">{{ $message }}</p>
            {{ $slot }}
            <div class="hop-err-actions">
                @if ($back)
                    <button type="button" class="hop-err-back" data-hop-back data-fallback="{{ $homeUrl }}"><span aria-hidden="true">&larr;</span> {{ __('Back') }}</button>
                @endif
                <a href="{{ $homeUrl }}" class="hop-err-home">{{ $homeLabel }}</a>
            </div>
        </div>
    </main>
    <script @if ($nonce) nonce="{{ $nonce }}" @endif>document.querySelectorAll('[data-hop-back]').forEach(function(b){b.addEventListener('click',function(){var same=document.referrer&&new URL(document.referrer).origin===location.origin;if(history.length>1&&same){history.back();}else{location.href=b.dataset.fallback;}});});</script>
</body>
</html>

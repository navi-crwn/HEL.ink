{{-- The signed-in person in the top bar of every dashboard: who you are, your HOP ID, this app's settings, sign out.
     The same menu in every app, in the same place, so the dashboards feel like one product.
     Optional: `admin-url` (an Admin entry for people with a role), `help-url`, extra entries in the slot, and
     `palettes` (the family colour choice, Classic / Mist / Sand, moved here from the sidebar foot; it calls the
     app's window.hopSetPalette, the one writer of the hop_palette cookie). --}}
@props(['user', 'settingsUrl' => null, 'accountUrl' => null, 'logoutUrl' => null, 'adminUrl' => null, 'helpUrl' => null, 'palettes' => false])
@php
    $name = (string) ($user->name ?? '');
    $initial = strtoupper(mb_substr($name !== '' ? $name : (string) ($user->email ?? 'U'), 0, 1));
@endphp
<details class="hop-switcher hop-account" data-hop-switcher>
    <summary aria-label="{{ __('Account') }}" title="{{ $name }}">
        <span class="hop-avatar" aria-hidden="true">{{ $initial }}</span>
    </summary>
    <nav class="hop-switcher-panel hop-account-panel" aria-label="{{ __('Account') }}">
        <div class="hop-account-who">
            <span class="hop-avatar" aria-hidden="true">{{ $initial }}</span>
            <span><b>{{ $name }}</b><small>{{ $user->email ?? '' }}</small></span>
        </div>
        @if ($accountUrl)<a href="{{ $accountUrl }}">{{ __('Your HOP ID') }}</a>@endif
        @if ($settingsUrl)<a href="{{ $settingsUrl }}">{{ __('Settings') }}</a>@endif
        @if ($adminUrl)<a href="{{ $adminUrl }}" data-hop-account-admin>{{ __('Admin') }}</a>@endif
        {{ $slot }}
        @if ($helpUrl)<a href="{{ $helpUrl }}">{{ __('Help') }}</a>@endif
        @if ($palettes)
            <div class="hop-account-palette" data-palette-picker>
                <p id="hop-account-pal">{{ __('Colours') }} <small>{{ __('on this browser') }}</small></p>
                <div role="group" aria-labelledby="hop-account-pal">
                    @foreach (['classic' => __('Classic'), 'mist' => __('Mist'), 'sand' => __('Sand')] as $key => $label)
                        <button type="button" data-palette-choice="{{ $key }}" aria-pressed="false"><span class="hop-pal-swatch hop-pal-{{ $key }}" aria-hidden="true"></span>{{ $label }}</button>
                    @endforeach
                </div>
            </div>
        @endif
        @if ($logoutUrl)
            <form method="POST" action="{{ $logoutUrl }}">
                @csrf
                <button type="submit">{{ __('Sign out') }}</button>
            </form>
        @endif
    </nav>
</details>
<x-hop::switcher-assets />
@once
<style nonce="{{ \Hop\Ui\Assets::nonce() }}">
.hop-account>summary{width:40px;height:40px}.hop-avatar{display:inline-grid;place-items:center;width:32px;height:32px;border-radius:10px;background:#0f172a;color:#fff;font:600 14px/1 inherit}.dark .hop-avatar{background:#f1f5f9;color:#0f172a}.hop-account-panel{width:280px}.hop-account-who{display:flex;align-items:center;gap:12px;padding:8px 10px 12px;border-bottom:1px solid #94a3b844;margin-bottom:6px}.hop-account-who b{display:block;font-size:14px}.hop-account-who small{display:block;max-width:190px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;font-size:12px;opacity:.7}.hop-account-panel form button{display:flex;width:100%;align-items:center;padding:10px;border-radius:12px;font-size:14px;text-align:start;color:inherit;background:none;border:0;cursor:pointer}.hop-account-panel form button:hover{background:#ef444418;color:#b91c1c}.dark .hop-account-panel form button:hover{color:#fca5a5}
.hop-account-palette{margin:6px 0;padding:8px 10px;border-block:1px solid #94a3b844}.hop-account-palette p{margin:0 0 6px;font-size:12px;font-weight:600}.hop-account-palette p small{font-weight:400;opacity:.65}.hop-account-palette div{display:flex;gap:6px}.hop-account-palette button{flex:1;display:flex;flex-direction:column;align-items:center;gap:4px;padding:6px 4px;border:1px solid #94a3b855;border-radius:10px;background:none;color:inherit;font-size:12px;cursor:pointer}.hop-account-palette button[aria-pressed=true]{border-color:#6366f1;box-shadow:0 0 0 1px #6366f1}.hop-pal-swatch{width:28px;height:14px;border-radius:5px}.hop-pal-classic{background:linear-gradient(90deg,#6366f1,#ec4899)}.hop-pal-mist{background:linear-gradient(90deg,#64748b,#38bdf8)}.hop-pal-sand{background:linear-gradient(90deg,#b45309,#f5d0a9)}
</style>
<script nonce="{{ \Hop\Ui\Assets::nonce() }}">
(function(){function cur(){return document.documentElement.dataset.palette||'classic';}function mark(){document.querySelectorAll('.hop-account-palette [data-palette-choice]').forEach(function(b){b.setAttribute('aria-pressed',b.dataset.paletteChoice===cur()?'true':'false');});}document.addEventListener('click',function(e){var b=e.target.closest&&e.target.closest('.hop-account-palette [data-palette-choice]');if(!b)return;if(typeof window.hopSetPalette==='function'){window.hopSetPalette(b.dataset.paletteChoice);}else{var p=b.dataset.paletteChoice;if(p==='classic'){delete document.documentElement.dataset.palette;}else{document.documentElement.dataset.palette=p;}}mark();});if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',mark);}else{mark();}})();
</script>
@endonce

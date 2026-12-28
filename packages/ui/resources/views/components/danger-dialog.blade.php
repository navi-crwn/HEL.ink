{{-- The family's dialog for an action that cannot be undone (delete, suspend, revoke, …), the same in every app:
       - the title names the object ("Delete the link hel.ink/l/spring?"),
       - one sentence says what happens ("Everyone who opens it will see Link not found."),
       - the button is named after the action ("Delete link"), never "OK" or "Yes",
       - optional preset reasons (`reasons`, value => label), sent as `reason-name` (default "reason").
     It is a native <dialog> with a real form: `url` and `method` (POST, DELETE, PATCH, PUT) are where it submits.
     Extra fields (a password, a note) go in the slot. The trigger is the `trigger` slot, or a button labelled
     `trigger-label` (default: the action); any other element with data-hop-dialog="<id>" opens it too.
     Cancel has the focus when it opens, Escape closes it. --}}
@props([
    'id',
    'title',
    'consequence' => null,
    'action',
    'url',
    'method' => 'POST',
    'reasons' => [],
    'reasonName' => 'reason',
    'reasonRequired' => false,
    'triggerLabel' => null,
    'triggerClass' => 'hop-danger-trigger',
    'cancel' => null,
])
@php
    $method = strtoupper((string) $method);
    $spoof = ! in_array($method, ['GET', 'POST'], true);
@endphp
@isset($trigger)
    {{ $trigger }}
@else
    <button type="button" class="{{ $triggerClass }}" data-hop-dialog="{{ $id }}">{{ $triggerLabel ?? $action }}</button>
@endisset
<dialog id="{{ $id }}" class="hop-danger" aria-labelledby="{{ $id }}-title" aria-describedby="{{ $id }}-what" {{ $attributes }}>
    <form method="{{ $method === 'GET' ? 'GET' : 'POST' }}" action="{{ $url }}" class="hop-danger-body">
        @if ($method !== 'GET')
            @csrf
        @endif
        @if ($spoof)
            <input type="hidden" name="_method" value="{{ $method }}">
        @endif
        <span class="hop-danger-icon" aria-hidden="true"><svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 9v4m0 4h.01M10.3 3.9 1.8 18a2 2 0 0 0 1.7 3h17a2 2 0 0 0 1.7-3L13.7 3.9a2 2 0 0 0-3.4 0Z"/></svg></span>
        <h2 id="{{ $id }}-title" class="hop-danger-title">{{ $title }}</h2>
        <p id="{{ $id }}-what" class="hop-danger-what">{{ $consequence ?? __('This cannot be undone.') }}</p>
        @if ($reasons)
            <fieldset class="hop-danger-reasons">
                <legend>{{ __('Reason') }}@unless ($reasonRequired) <small>({{ __('optional') }})</small>@endunless</legend>
                @foreach ($reasons as $value => $label)
                    <label><input type="radio" name="{{ $reasonName }}" value="{{ is_int($value) ? $label : $value }}" @if ($reasonRequired && $loop->first) required @endif> <span>{{ $label }}</span></label>
                @endforeach
            </fieldset>
        @endif
        {{ $slot }}
        <div class="hop-danger-actions">
            <button type="button" class="hop-danger-cancel" data-hop-dialog-close autofocus>{{ $cancel ?? __('Cancel') }}</button>
            <button type="submit" class="hop-danger-go">{{ $action }}</button>
        </div>
    </form>
</dialog>
@once
<style nonce="{{ \Hop\Ui\Assets::nonce() }}">
.hop-danger{width:min(440px,calc(100vw - 24px));padding:0;border:1px solid #fecaca;border-radius:20px;background:#fff;color:#172033;box-shadow:0 24px 70px #0f172a40}.hop-danger::backdrop{background:#0f172a66;backdrop-filter:blur(2px)}.dark .hop-danger{background:#151b2b;color:#f1f5f9;border-color:#7f1d1d}.hop-danger-body{display:grid;gap:10px;margin:0;padding:22px}.hop-danger-icon{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;background:#fee2e2;color:#dc2626}.dark .hop-danger-icon{background:#7f1d1d55;color:#fca5a5}.hop-danger-title{margin:0;font-size:17px;font-weight:600;line-height:1.35;overflow-wrap:anywhere}.hop-danger-what{margin:0;font-size:14px;line-height:1.5;opacity:.8}.hop-danger-reasons{display:grid;gap:4px;margin:4px 0 0;padding:0;border:0;font-size:14px}.hop-danger-reasons legend{margin-bottom:4px;font-size:13px;font-weight:600}.hop-danger-reasons legend small{font-weight:400;opacity:.65}.hop-danger-reasons label{display:flex;align-items:center;gap:8px;min-height:36px;padding:0 10px;border:1px solid #94a3b855;border-radius:10px;cursor:pointer}.hop-danger-reasons label:has(input:checked){border-color:#dc2626;background:#fee2e244}.hop-danger-actions{display:flex;flex-wrap:wrap;justify-content:flex-end;gap:8px;margin-top:8px}.hop-danger-actions button{min-height:40px;padding:0 16px;border-radius:12px;font:600 14px/1 inherit;cursor:pointer}.hop-danger-cancel{border:1px solid #cbd5e1;background:none;color:inherit}.dark .hop-danger-cancel{border-color:#394155}.hop-danger-go{border:0;background:#dc2626;color:#fff}.hop-danger-go:hover{background:#b91c1c}.hop-danger :focus-visible{outline:2px solid var(--hop-focus,#4f46e5);outline-offset:2px}.dark .hop-danger :focus-visible{outline-color:var(--hop-focus,#a5b4fc)}@media(max-width:480px){.hop-danger-actions{flex-direction:column-reverse}.hop-danger-actions button{width:100%}}
</style>
<script nonce="{{ \Hop\Ui\Assets::nonce() }}">
document.addEventListener('click',function(e){var t=e.target.closest&&e.target.closest('[data-hop-dialog]');if(t){var d=document.getElementById(t.getAttribute('data-hop-dialog'));if(d&&d.showModal){e.preventDefault();d.showModal();}return;}var c=e.target.closest&&e.target.closest('[data-hop-dialog-close]');if(c){var dd=c.closest('dialog');if(dd)dd.close();return;}if(e.target instanceof HTMLDialogElement&&e.target.classList.contains('hop-danger')){var r=e.target.getBoundingClientRect();if(e.clientX<r.left||e.clientX>r.right||e.clientY<r.top||e.clientY>r.bottom)e.target.close();}});
</script>
@endonce

{{-- The Save button of a settings form, the same in every app:
       - primary colour when the form has unsaved changes,
       - muted, with the reason next to it, while there is nothing to save ("No changes yet") or while the app says
         why it cannot save (`disabled-reason`, e.g. "Fill in the name first").
     It watches the form it sits in (or `form="<id>"`): any edit marks it ready, undoing the edit mutes it again.
     A muted button still says why instead of silently doing nothing. Without JavaScript it is a plain submit button.
     `dirty` starts it as ready (e.g. after a failed submit the old input is back and still unsaved). --}}
@props(['label' => null, 'form' => null, 'dirty' => false, 'disabledReason' => null, 'cleanReason' => null])
@php
    $reasonId = 'hop-save-why-'.substr(md5(uniqid('', true)), 0, 8);
    $blocked = filled($disabledReason);
@endphp
<span class="hop-save" data-hop-save @if ($form) data-form="{{ $form }}" @endif data-state="{{ $blocked ? 'blocked' : ($dirty ? 'dirty' : 'clean') }}">
    <button type="submit" @if ($form) form="{{ $form }}" @endif aria-describedby="{{ $reasonId }}" @if ($blocked) aria-disabled="true" @endif {{ $attributes->merge(['class' => 'hop-save-btn']) }}>{{ $label ?? __('Save changes') }}</button>
    <small id="{{ $reasonId }}" class="hop-save-why" data-clean="{{ $cleanReason ?? __('No changes to save yet') }}" data-blocked="{{ $disabledReason }}" aria-live="polite">{{ $blocked ? $disabledReason : ($dirty ? '' : ($cleanReason ?? __('No changes to save yet'))) }}</small>
</span>
@once
<style nonce="{{ \Hop\Ui\Assets::nonce() }}">
.hop-save{display:inline-flex;flex-wrap:wrap;align-items:center;gap:6px 12px}.hop-save-btn{min-height:40px;padding:0 18px;border:0;border-radius:12px;font:600 14px/1 inherit;cursor:pointer;background:#4f46e5;color:#fff;transition:background .15s,color .15s}.hop-save-btn:hover{background:#4338ca}.hop-save[data-state=clean] .hop-save-btn,.hop-save[data-state=blocked] .hop-save-btn{background:#e2e8f0;color:#64748b;cursor:default}.dark .hop-save[data-state=clean] .hop-save-btn,.dark .hop-save[data-state=blocked] .hop-save-btn{background:#1e293b;color:#94a3b8}.hop-save-why{font-size:12px;color:#475569}.dark .hop-save-why{color:#94a3b8}.hop-save[data-state=blocked] .hop-save-why{color:#b45309}.dark .hop-save[data-state=blocked] .hop-save-why{color:#fbbf24}.hop-save-why.hop-save-nudge{animation:hop-save-nudge .35s}@keyframes hop-save-nudge{25%{transform:translateX(-3px)}75%{transform:translateX(3px)}}.hop-save-btn:focus-visible{outline:2px solid var(--hop-focus,#4f46e5);outline-offset:2px}.dark .hop-save-btn:focus-visible{outline-color:var(--hop-focus,#a5b4fc)}
</style>
<script nonce="{{ \Hop\Ui\Assets::nonce() }}">
(function(){function snap(f){var o=[];new FormData(f).forEach(function(v,k){if(k!=='_token')o.push(k+'='+(typeof v==='string'?v:(v&&v.name)||''));});return o.join('&');}
function init(w){if(w.dataset.hopSaveReady)return;w.dataset.hopSaveReady='1';var b=w.querySelector('button'),f=w.dataset.form?document.getElementById(w.dataset.form):b.form||w.closest('form'),why=w.querySelector('.hop-save-why');if(!f)return;var start=snap(f),first=w.dataset.state;
function set(s){w.dataset.state=s;if(s==='blocked'){b.setAttribute('aria-disabled','true');why.textContent=why.dataset.blocked;}else{b.removeAttribute('aria-disabled');why.textContent=s==='clean'?why.dataset.clean:'';}}
function check(){if(w.dataset.state==='blocked'&&why.dataset.blocked)return;set(first==='dirty'||snap(f)!==start?'dirty':'clean');}
f.addEventListener('input',check);f.addEventListener('change',check);
b.addEventListener('click',function(e){if(w.dataset.state!=='dirty'){e.preventDefault();why.classList.remove('hop-save-nudge');void why.offsetWidth;why.classList.add('hop-save-nudge');}});
w.hopSaveBlock=function(r){why.dataset.blocked=r||'';set(r?'blocked':(snap(f)!==start?'dirty':'clean'));};}
function all(){document.querySelectorAll('[data-hop-save]').forEach(init);}if(document.readyState==='loading'){document.addEventListener('DOMContentLoaded',all);}else{all();}})();
</script>
@endonce

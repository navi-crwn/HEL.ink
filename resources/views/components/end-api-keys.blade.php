@props(['count', 'checked' => false])
{{-- With a new password: a session ends by itself, an API key does not. --}}
<label class="flex items-start gap-3">
    <input type="checkbox" name="end_api_keys" value="1" class="mt-0.5" @checked($checked)>
    <span class="text-sm text-ink">{{ __('End my API keys too (:count)', ['count' => $count]) }}
        <span class="block text-xs text-muted">{{ __('They keep working with a new password. Tools that use them stop until you give them a new key.') }}
            @if (config('hop.apps.pixelhop.enabled')){{ __('Keys you made in PixelHop itself (ph_…) are ended there.') }}@endif
        </span>
    </span>
</label>

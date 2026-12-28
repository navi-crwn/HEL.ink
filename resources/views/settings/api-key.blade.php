{{-- One API key in Settings. Also rendered by ApiTokenController::store, so a new key appears in the list without a reload.
     Wraps at narrow widths: the facts break per item and Revoke drops under them instead of leaving the card (375 px). --}}
@php
    $service = $key->serviceName();
    $serviceApp = $service === null ? null : (\App\Support\HopApps::find($service)?->name ?? ucfirst($service));
    $expired = ! $key->isValid();
    $ownLimit = \Hop\Auth\ApiLimits::ownLimit($key);
@endphp
<li class="glass-inset flex flex-wrap items-start justify-between gap-3 rounded-xl p-4" data-api-key="{{ $key->id }}">
    <div class="min-w-0 flex-1 basis-56">
        <h4 class="truncate font-semibold text-ink">{{ $service === null ? $key->name : __('Made by :app', ['app' => $serviceApp]) }}</h4>
        <ul class="mt-1 text-sm text-ink">
            @foreach (\App\Services\ApiKeys::describe($key, $apps) as $line)
                <li class="break-words">{{ $line }}</li>
            @endforeach
        </ul>
        @if ($service !== null)
            <p class="mt-1 text-sm text-muted">{{ __(config("hop.service_keys.{$service}", ':app made this key for itself. If you revoke it, :app can no longer use your other apps with it.'), ['app' => $serviceApp]) }}</p>
        @endif
        <div class="mt-1 flex flex-wrap gap-x-4 gap-y-1 text-xs text-muted">
            <span class="tabular-nums">{{ __('Created :date', ['date' => \Hop\Ui\Format::date(\App\Support\LocalDate::here($key->created_at))]) }}</span>
            @if ($key->last_used_at)
                <span>{{ __('Last used :when', ['when' => \Hop\Ui\Format::ago($key->last_used_at)]) }}</span>
            @else
                <span>{{ __('Never used') }}</span>
            @endif
            @if ($expired)
                <span class="font-medium text-rose-700 dark:text-rose-400">{{ __('Expired on :date', ['date' => \Hop\Ui\Format::date(\App\Support\LocalDate::here($key->expires_at))]) }}</span>
            @elseif ($key->expires_at)
                <span class="tabular-nums">{{ __('Expires on :date', ['date' => \Hop\Ui\Format::date(\App\Support\LocalDate::here($key->expires_at))]) }}</span>
            @else
                <span>{{ __('Does not expire') }}</span>
            @endif
            @if ($ownLimit !== null)
                <span class="tabular-nums">{{ __('This key: at most :count requests an hour', ['count' => \Hop\Ui\Format::number($ownLimit)]) }}</span>
            @endif
        </div>
    </div>
    <form method="POST" action="{{ route('api-tokens.destroy', $key) }}" class="shrink-0" data-revoke-key data-confirm="{{ __('Revoke the key “:name”? Anything using it stops working at once.', ['name' => $key->name]) }}" data-danger data-subject="{{ $key->name }}" data-confirm-title="{{ __('Revoke') }}" data-confirm-ok="{{ __('Revoke') }}">
        @csrf
        @method('DELETE')
        <button type="submit" class="btn-danger-outline btn-sm" aria-label="{{ __('Revoke the key :name', ['name' => $key->name]) }}">{{ __('Revoke') }}</button>
    </form>
</li>

<x-app-layout>
    <x-slot name="pageTitle">{{ $user->email }} · HOP</x-slot>
    <a href="{{ route('admin.users.index') }}" class="btn-link btn-sm -ml-1.5" data-back-accounts><span aria-hidden="true">&larr;</span> {{ __('Accounts') }}</a>
    <x-page-header :title="$user->name" :subtitle="$user->email.($user->username ? ' · @'.$user->username : '')" />
    <x-flash />
    @php
        $subject = $user->username ? '@'.$user->username : $user->email;
    @endphp
    <div class="grid gap-4 lg:grid-cols-3">
        <div class="glass min-w-0 space-y-3 rounded-2xl p-5">
            <h2 class="section-title">{{ __('Account') }}</h2>
            <dl class="text-sm">
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">{{ __('Status') }}</dt><dd>@if ($user->isSuspended())<span class="chip-red">{{ __('Suspended') }}</span>@elseif (! $user->hasVerifiedEmail())<span class="chip-gray">{{ __('Not verified') }}</span>@else<span class="chip-green">{{ __('Active') }}</span>@endif</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">{{ __('Roles') }}</dt><dd class="text-right text-ink">{{ \App\Support\HubNav::roles($user) ?: '—' }}</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">{{ __('Email verified') }}</dt><dd class="text-ink">{{ $user->hasVerifiedEmail() ? __('Yes') : __('No') }}</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">Google</dt><dd class="text-ink">{{ $user->google_id ? __('Linked') : '—' }}</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">{{ __('Two-factor') }}</dt><dd class="text-ink">{{ $user->hasTwoFactor() ? __('On') : __('Off') }}</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">{{ __('Joined') }}</dt><dd class="text-ink">{{ \Hop\Ui\Format::date($user->created_at) }}</dd></div>
                <div class="flex justify-between gap-3 py-1"><dt class="text-muted">{{ __('API keys') }}</dt><dd class="text-right text-ink">{{ __(':count of :max keys', ['count' => $activeKeys, 'max' => \Hop\Auth\ApiLimits::get('max_keys')]) }}@foreach ($tokens->map->serviceName()->filter()->unique() as $service)<br>{{ __('Made by :app', ['app' => \App\Support\HopApps::find($service)?->name ?? ucfirst($service)]) }}: {{ \Hop\Ui\Format::number($tokens->filter(fn ($t) => $t->serviceName() === $service)->count()) }}@endforeach</dd></div>
            </dl>
            <div class="flex flex-wrap gap-2 pt-2">
                @if ($user->isSuperAdmin())
                    <p class="text-sm text-muted" role="status">{{ __("The owner account can't be changed or deleted here.") }}</p>
                @else
                    @if ($user->isSuspended())
                        <form method="POST" action="{{ route('admin.users.activate', $user) }}">@csrf<button class="btn-primary btn-sm">{{ __('Reinstate') }}</button></form>
                    @else
                        <x-hop::danger-dialog id="suspend-account" :title="__('Suspend :name?', ['name' => $subject])"
                            :consequence="__('They are signed out of every HOP app and cannot sign in until you reinstate them.')"
                            :action="__('Suspend account')" :url="route('admin.users.suspend', $user)" trigger-class="btn-outline btn-sm" :trigger-label="__('Suspend')" />
                    @endif
                    @if (auth()->user()->isOwner())
                        <form method="POST" action="{{ route('admin.users.role', $user) }}">@csrf<input type="hidden" name="role" value="admin"><input type="hidden" name="grant" value="{{ $user->hasRole('admin') ? 0 : 1 }}"><button class="btn-outline btn-sm">{{ $user->hasRole('admin') ? __('Remove admin') : __('Make admin') }}</button></form>
                    @endif
                    <x-hop::danger-dialog id="delete-account" :title="__('Delete the account :name?', ['name' => $subject])"
                        :consequence="__('Everything they made in every app is deleted for good. This cannot be undone.')"
                        :action="__('Delete account')" :url="route('admin.users.destroy', $user)" method="DELETE" trigger-class="btn-danger-outline btn-sm" :trigger-label="__('Delete')" />
                @endif
            </div>
        </div>
        <div class="glass min-w-0 space-y-4 rounded-2xl p-5 lg:col-span-2">
            <div>
                <h2 class="section-title">{{ __('Recent sign-ins') }}</h2>
                <ul class="divide-glass mt-2 text-sm [overflow-wrap:anywhere]">
                    @forelse ($logins as $l)
                        <li class="flex flex-wrap gap-2 py-1.5"><time class="text-muted" datetime="{{ $l->logged_in_at->toIso8601String() }}">{{ \Hop\Ui\Format::date($l->logged_in_at->timezone(\App\Support\LocalDate::zone(auth()->user())), true) }}</time><span class="text-ink">{{ $l->provider }}</span><span class="text-muted">{{ $l->ip_address }} {!! country_flag($l->country) !!} {{ $l->city }}</span><span class="text-muted">{{ $l->device }} · {{ $l->browser }}</span>@if ($l->is_proxy)<span class="chip-amber">{{ __('Maybe a VPN or proxy') }}</span>@endif</li>
                    @empty
                        <li class="py-1.5 text-muted">{{ __('No sign-ins recorded yet.') }}</li>
                    @endforelse
                </ul>
            </div>
            <div>
                <h2 class="section-title">{{ __('Activity') }}</h2>
                <ul class="divide-glass mt-2 text-sm [overflow-wrap:anywhere]">
                    @forelse ($activity as $a)
                        <li class="py-1.5"><time class="text-muted" datetime="{{ $a->created_at->toIso8601String() }}">{{ \Hop\Ui\Format::date($a->created_at->timezone(\App\Support\LocalDate::zone(auth()->user())), true) }}</time> <span class="text-ink">{{ \App\Support\ActivityText::of($a->description) }}</span></li>
                    @empty
                        <li class="py-1.5 text-muted">{{ __('No activity yet.') }}</li>
                    @endforelse
                </ul>
            </div>
        </div>
    </div>
</x-app-layout>

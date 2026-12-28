<x-app-layout>
    <x-slot name="pageTitle">{{ __('Accounts') }} · HOP</x-slot>
    <x-page-header :title="__('Accounts')" :subtitle="__('Every HOP ID. Suspending here signs the account out of every app.')" />
    <x-flash />
    {{-- App trouble in plain words; the technical line stays one click away. --}}
    @if ($registryProblems !== [])
        @php
            $types = ['profile.updated' => __('a profile change'), 'account.status' => __('a suspension or reinstatement'), 'account.deleted' => __('an account deletion'), 'account.purge' => __('an account deletion'), 'api_tokens.revoked' => __('a revoked API key'), 'session.revoked' => __('a sign-out')];
        @endphp
        <div class="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm" role="alert" data-registry-problems>
            <p class="font-semibold text-ink">{{ __('Some apps may not know about recent account changes') }}</p>
            <ul class="mt-2 space-y-2 text-muted">
                @foreach ($registryProblems as $p)
                    <li>
                        @switch($p['problem'])
                            @case('missed')
                                {{ trans_choice('{1} :app missed 1 account change (:what, :when).|[0,*] :app missed :count account changes (last: :what, :when).', $p['count'], [
                                    'app' => $p['app'], 'count' => \Hop\Ui\Format::number($p['count']),
                                    'what' => $types[$p['type']] ?? __('an account change'),
                                    'when' => $p['at'] ? \Hop\Ui\Format::date(\App\Support\LocalDate::here($p['at']), true) : __('time unknown'),
                                ]) }}
                                {{ __('Check that :app is running and has the right secret.', ['app' => $p['app']]) }}
                                @if (($p['waiting'] ?? 0) > 0)
                                    {{ __('Deletions, suspensions and revoked keys are sent again every day until :app accepts them.', ['app' => $p['app']]) }}
                                @endif
                                @break
                            @case('waiting')
                                {{ __('Account changes that wait for :app: :count (last: :what, :when). The app is switched off or not fully connected. They are sent within a day after it is back.', [
                                    'app' => $p['app'], 'count' => \Hop\Ui\Format::number($p['count']), 'what' => $types[$p['type']] ?? __('an account change'),
                                    'when' => $p['at'] ? \Hop\Ui\Format::date(\App\Support\LocalDate::here($p['at']), true) : __('time unknown'),
                                ]) }}
                                @break
                            @case('not_registered')
                            @case('no_events')
                            @case('not_configured')
                                {{ __(':app is not fully connected, so it does not hear when an account is suspended, deleted or signed out.', ['app' => $p['app']]) }}
                                @break
                            @default
                                {{ __('The list of apps cannot be read right now.') }}
                        @endswitch
                        @if ($p['detail'] !== '')
                            <details class="mt-1 text-xs"><summary class="cursor-pointer">{{ __('Technical details') }}</summary><p class="mt-1 break-words font-mono">{{ $p['detail'] }}</p></details>
                        @endif
                    </li>
                @endforeach
            </ul>
            @if (auth()->user()->isOwner())
                <a href="{{ \App\Support\HubNav::adminAppsUrl() }}" class="btn-link btn-sm -ml-1.5 mt-2">{{ __('Go to Admin → Apps') }}</a>
            @endif
        </div>
    @endif
    <form method="GET" class="glass flex flex-wrap items-center gap-2 rounded-2xl p-3">
        <div class="search min-w-0 flex-1 basis-56">
            <svg fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path stroke-linecap="round" d="m20 20-3.5-3.5"/></svg>
            <input type="search" name="q" value="{{ $q }}" placeholder="{{ __('Email, name or @username') }}" aria-label="{{ __('Search accounts') }}" class="input">
        </div>
        <label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="status" value="suspended" @checked(request('status') === 'suspended')> {{ __('Suspended only') }}</label>
        <button class="btn-outline">{{ __('Search') }}</button>
    </form>
    @php
        $statusChip = function ($u) {
            if ($u->isSuspended()) {
                return '<span class="chip-red">'.e(__('Suspended')).'</span>';
            }
            if (! $u->hasVerifiedEmail()) {
                return '<span class="chip-gray">'.e(__('Not verified')).'</span>';
            }

            return '<span class="chip-green">'.e(__('Active')).'</span>';
        };
        $twoFactor = fn ($u) => $u->hasTwoFactor()
            ? '<span class="chip-green">'.e(__('On')).'</span>'
            : '<span class="text-xs text-muted">'.e(__('Off')).'</span>';
    @endphp
    {{-- Phones: one card per account, nothing cut off. From sm up: the table. --}}
    <ul class="grid gap-2 sm:hidden" data-accounts-cards>
        @forelse ($users as $u)
            <li class="glass min-w-0 rounded-2xl p-3">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <a href="{{ route('admin.users.show', $u) }}" class="font-medium text-ink [overflow-wrap:anywhere] hover:underline">{{ $u->name }}</a>
                        <p class="text-xs text-muted [overflow-wrap:anywhere]">{{ $u->email }}{{ $u->username ? ' · @'.$u->username : '' }}</p>
                    </div>
                    {!! $statusChip($u) !!}
                </div>
                <dl class="mt-2 grid grid-cols-2 gap-x-3 gap-y-1 text-xs">
                    <div><dt class="text-muted">{{ __('Two-factor') }}</dt><dd>{!! $twoFactor($u) !!}</dd></div>
                    <div><dt class="text-muted">{{ __('Roles') }}</dt><dd class="text-ink">{{ \App\Support\HubNav::roles($u) ?: '—' }}</dd></div>
                    <div><dt class="text-muted">{{ __('Last sign-in') }}</dt><dd class="text-ink">{{ $u->last_login_at ? \Hop\Ui\Format::ago($u->last_login_at) : __('Never') }}</dd></div>
                    <div><dt class="text-muted">{{ __('Joined') }}</dt><dd class="text-ink">{{ \Hop\Ui\Format::date(\App\Support\LocalDate::here($u->created_at)) }}</dd></div>
                </dl>
            </li>
        @empty
            <li class="glass rounded-2xl px-4 py-6 text-center text-sm text-muted">{{ __('No accounts match.') }}</li>
        @endforelse
    </ul>
    <div class="glass hidden overflow-x-auto rounded-2xl sm:block">
        <table class="min-w-full text-sm">
            <thead class="text-left text-xs uppercase tracking-wider text-muted"><tr><th class="px-4 py-3">{{ __('Account') }}</th><th class="px-4 py-3">{{ __('Roles') }}</th><th class="px-4 py-3">{{ __('Status') }}</th><th class="px-4 py-3">{{ __('Two-factor') }}</th><th class="px-4 py-3">{{ __('Last sign-in') }}</th><th class="px-4 py-3">{{ __('Joined') }}</th></tr></thead>
            <tbody class="divide-glass">
                @forelse ($users as $u)
                    <tr>
                        <td class="px-4 py-3"><a href="{{ route('admin.users.show', $u) }}" class="font-medium text-ink [overflow-wrap:anywhere] hover:underline">{{ $u->name }}</a><br><span class="text-xs text-muted">{{ $u->email }}{{ $u->username ? ' · @'.$u->username : '' }}</span></td>
                        <td class="px-4 py-3 text-xs text-muted">{{ \App\Support\HubNav::roles($u) ?: '—' }}</td>
                        <td class="px-4 py-3">{!! $statusChip($u) !!}</td>
                        <td class="px-4 py-3">{!! $twoFactor($u) !!}</td>
                        <td class="px-4 py-3 text-xs text-muted">{{ $u->last_login_at ? \Hop\Ui\Format::ago($u->last_login_at) : __('Never') }}</td>
                        <td class="px-4 py-3 text-xs text-muted">{{ \Hop\Ui\Format::date(\App\Support\LocalDate::here($u->created_at)) }}</td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-6 text-center text-muted">{{ __('No accounts match.') }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $users->links() }}
</x-app-layout>

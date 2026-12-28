{{-- Admin → Apps (route admin.apps). Self-contained: its texts are in lang/<locale>/admin-apps.php. --}}
<x-app-layout>
    <x-slot name="pageTitle">{{ __('admin-apps.title') }} · HOP</x-slot>
    <x-page-header :title="__('admin-apps.title')" :subtitle="__('admin-apps.subtitle')" />
    <x-flash />

    @if ($revealed)
        <section class="glass space-y-3 rounded-2xl border border-emerald-500/40 p-5" role="status" data-testid="app-revealed">
            <p class="font-semibold text-ink">{{ match ($revealed['what']) { 'added' => __('admin-apps.revealed_added', ['app' => $revealed['name']]), 'rotated' => __('admin-apps.revealed_rotated', ['app' => $revealed['name']]), default => __('admin-apps.revealed_updated', ['app' => $revealed['name']]) } }}</p>
            @if ($revealed['secret'])
                <div class="space-y-1">
                    <label class="label" for="app-secret">{{ __('admin-apps.secret_label', ['app' => $revealed['name']]) }}</label>
                    <div class="flex flex-wrap gap-2">
                        <input id="app-secret" type="text" readonly class="input min-w-0 flex-1 font-mono text-xs" value="{{ $revealed['secret'] }}" autocomplete="off" spellcheck="false">
                        <button type="button" class="btn-outline btn-sm" data-copy-from="#app-secret">{{ __('admin-apps.copy') }}</button>
                    </div>
                    <p class="text-xs text-muted">{{ __('admin-apps.secret_note') }}</p>
                </div>
            @else
                <p class="text-sm text-muted">{{ __('admin-apps.shared_note', ['app' => $revealed['name']]) }}</p>
            @endif
            @foreach (['here' => __('admin-apps.cmd_here', ['app' => $revealed['name']]), 'elsewhere' => __('admin-apps.cmd_elsewhere', ['app' => $revealed['name']])] as $key => $label)
                @if (! empty($revealed['join'][$key]))
                    <div class="space-y-1">
                        <label class="label" for="app-cmd-{{ $key }}">{{ $label }}</label>
                        <div class="flex flex-wrap gap-2">
                            <input id="app-cmd-{{ $key }}" type="text" readonly class="input min-w-0 flex-1 font-mono text-xs" value="{{ $revealed['join'][$key] }}" spellcheck="false">
                            <button type="button" class="btn-outline btn-sm" data-copy-from="#app-cmd-{{ $key }}">{{ __('admin-apps.copy') }}</button>
                        </div>
                    </div>
                @endif
            @endforeach
            @if ($revealed['hub_command'])
                <div class="space-y-1">
                    <label class="label" for="app-cmd-hub">{{ __('admin-apps.cmd_hub') }}</label>
                    <div class="flex flex-wrap gap-2">
                        <input id="app-cmd-hub" type="text" readonly class="input min-w-0 flex-1 font-mono text-xs" value="{{ $revealed['hub_command'] }}" spellcheck="false">
                        <button type="button" class="btn-outline btn-sm" data-copy-from="#app-cmd-hub">{{ __('admin-apps.copy') }}</button>
                    </div>
                </div>
            @endif
        </section>
    @endif

    @if ($warnings !== [])
        <div class="rounded-2xl border border-amber-500/40 bg-amber-500/10 p-4 text-sm" role="alert">
            <p class="font-semibold text-ink">{{ __('admin-apps.warnings_title') }}</p>
            <ul class="mt-1 list-disc space-y-1 pl-5 text-muted">
                @foreach ($warnings as $warning)
                    <li>{{ $warning }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="glass overflow-x-auto rounded-2xl">
        @if ($apps === [])
            <p class="px-5 py-6 text-sm text-muted">{{ __('admin-apps.none_yet') }}</p>
        @else
            <table class="min-w-full text-sm">
                <thead class="text-left text-xs uppercase tracking-wider text-muted">
                    <tr>
                        <th class="px-4 py-3">{{ __('admin-apps.col_app') }}</th>
                        <th class="px-4 py-3">{{ __('admin-apps.col_status') }}</th>
                        <th class="px-4 py-3">{{ __('admin-apps.col_health') }}</th>
                        <th class="px-4 py-3">{{ __('admin-apps.col_secret') }}</th>
                        <th class="px-4 py-3">{{ __('admin-apps.col_here') }}</th>
                        @if ($canManage)<th class="px-4 py-3"><span class="sr-only">{{ __('admin-apps.col_actions') }}</span></th>@endif
                    </tr>
                </thead>
                <tbody class="divide-glass">
                    @foreach ($apps as $a)
                        <tr data-app="{{ $a['slug'] }}">
                            <td class="px-4 py-3">
                                <span class="font-medium text-ink">{{ $a['name'] }}</span>
                                @if ($a['url'])<br><a href="{{ $a['url'] }}" class="break-all text-xs text-muted hover:underline" rel="noopener">{{ $a['url'] }}</a>@endif
                            </td>
                            <td class="px-4 py-3">
                                @if ($a['on'])<span class="chip-green">{{ __('admin-apps.status_on') }}</span>@else<span class="chip-gray">{{ __('admin-apps.status_off') }}</span>@endif
                                @if (! $a['row'])<br><span class="text-xs text-muted">{{ __('admin-apps.no_row') }}</span>@endif
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @if (! $a['health'])
                                    <span class="text-muted">{{ __('admin-apps.health_unknown') }}</span>
                                @elseif (\App\Services\Watchdog::isStale($a['health']))
                                    <span class="text-muted">{{ __('not checked, last check :when', ['when' => $a['health']->checked_at?->diffForHumans()]) }}</span>
                                @elseif ($a['health']->ok)
                                    <span class="chip-green">{{ __('admin-apps.health_up') }}</span> <span class="text-muted">{{ $a['health']->checked_at?->diffForHumans() }}</span>
                                @else
                                    <span class="chip-red">{{ __('admin-apps.health_down') }}</span> <span class="text-muted">{{ $a['health']->checked_at?->diffForHumans() }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-muted">{{ $a['shared'] ? __('admin-apps.secret_shared') : __('admin-apps.secret_own') }}</td>
                            <td class="px-4 py-3 text-xs text-muted">@if ($a['local'])<span class="font-mono break-all">{{ $a['local']['dir'] }}</span> · {{ __('admin-apps.port', ['port' => $a['local']['port']]) }}@else — @endif</td>
                            @if ($canManage)
                                <td class="px-4 py-3">
                                    <div class="flex flex-wrap justify-end gap-2">
                                        @if ($a['row'] && ! $a['shared'] && $a['on'])
                                            <form method="POST" action="{{ route('admin.apps.rotate', $a['slug']) }}" data-confirm="{{ __('admin-apps.confirm_rotate', ['app' => $a['name']]) }}">@csrf<button class="btn-outline btn-sm">{{ __('admin-apps.action_rotate') }}</button></form>
                                        @endif
                                        @if ($a['on'])
                                            <form method="POST" action="{{ route('admin.apps.status', $a['slug']) }}" data-confirm="{{ __('admin-apps.confirm_off', ['app' => $a['name']]) }}" data-danger data-subject="{{ $a['name'] }}">@csrf<input type="hidden" name="status" value="off"><button class="btn-danger-outline btn-sm">{{ __('admin-apps.action_off') }}</button></form>
                                        @elseif ($a['row'])
                                            <form method="POST" action="{{ route('admin.apps.status', $a['slug']) }}">@csrf<input type="hidden" name="status" value="on"><button class="btn-outline btn-sm">{{ __('admin-apps.action_on') }}</button></form>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </div>

    @if ($canManage)
        @if ($addable !== [])
            <form method="POST" action="{{ route('admin.apps.store') }}" class="glass grid gap-3 rounded-2xl p-5 md:grid-cols-[minmax(0,12rem)_minmax(0,1fr)_auto] md:items-end">
                @csrf
                <div class="md:col-span-3">
                    <h2 class="font-semibold text-ink">{{ __('admin-apps.add_title') }}</h2>
                    <p class="text-sm text-muted">{{ __('admin-apps.add_help') }}</p>
                </div>
                <div class="field-narrow"><label class="label" for="app-slug">{{ __('admin-apps.field_app') }}</label>
                    <select id="app-slug" name="slug" class="input">@foreach ($addable as $slug => $name)<option value="{{ $slug }}" @selected(old('slug') === $slug)>{{ $name }}{{ $slug === 'imperium' ? ' ('.__('admin-apps.admin_panel').')' : '' }}</option>@endforeach</select>
                </div>
                <div class="field"><label class="label" for="app-url">{{ __('admin-apps.field_url') }}</label>
                    <input id="app-url" name="url" type="url" class="input" required maxlength="200" placeholder="https://note.example.com" value="{{ \App\Support\Input::text(old('url')) }}">
                </div>
                <div><button class="btn-primary">{{ __('admin-apps.add_button') }}</button></div>
            </form>
        @endif
    @else
        <p class="text-sm text-muted">{{ __('admin-apps.owner_only_note') }}</p>
    @endif

    <p class="text-xs text-muted">{{ __('admin-apps.imperium_note') }}</p>
    <p class="text-xs text-muted">{{ __('admin-apps.cli_note') }}</p>
</x-app-layout>

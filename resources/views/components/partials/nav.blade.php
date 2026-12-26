@php
    $icons = [
        'home' => 'M3 10.5 12 3l9 7.5V20a1 1 0 0 1-1 1h-5v-6h-6v6H4a1 1 0 0 1-1-1v-9.5Z',
        'settings' => 'M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm7.4-3a7.4 7.4 0 0 0-.1-1.2l2-1.6-2-3.4-2.4 1a7.6 7.6 0 0 0-2-1.2L14.5 3h-5l-.4 2.6a7.6 7.6 0 0 0-2 1.2l-2.4-1-2 3.4 2 1.6a7.4 7.4 0 0 0 0 2.4l-2 1.6 2 3.4 2.4-1a7.6 7.6 0 0 0 2 1.2l.4 2.6h5l.4-2.6a7.6 7.6 0 0 0 2-1.2l2.4 1 2-3.4-2-1.6c.1-.4.1-.8.1-1.2Z',
        'bell' => 'M15 17h5l-1.4-1.4A2 2 0 0 1 18 14.2V11a6 6 0 0 0-4-5.7V5a2 2 0 1 0-4 0v.3C7.7 6.2 6 8.4 6 11v3.2c0 .5-.2 1-.6 1.4L4 17h5m6 0v1a3 3 0 1 1-6 0v-1',
        'pulse' => 'M3 12h4l3-8 4 16 3-8h4',
        'users' => 'M16 19v-1a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v1M9 10a3 3 0 1 0 0-6 3 3 0 0 0 0 6Zm13 9v-1a4 4 0 0 0-3-3.9M16 4.1a3 3 0 0 1 0 5.8',
        'megaphone' => 'M3 11v2a1 1 0 0 0 1 1h2l5 4V6L6 10H4a1 1 0 0 0-1 1Zm12-3a5 5 0 0 1 0 8m3-11a9 9 0 0 1 0 14',
        'grid' => 'M4 4h6v6H4V4Zm10 0h6v6h-6V4ZM4 14h6v6H4v-6Zm10 0h6v6h-6v-6Z',
    ];
    $items = [
        ['label' => __('Launcher'), 'icon' => 'home', 'href' => route('dashboard'), 'active' => 'dashboard'],
        ['label' => __('Announcements'), 'icon' => 'bell', 'href' => route('announcements.index'), 'active' => 'announcements.*'],
        ['label' => __('Status'), 'icon' => 'pulse', 'href' => route('status'), 'active' => 'status'],
        ['label' => __('Settings'), 'icon' => 'settings', 'href' => route('settings'), 'active' => 'settings'],
    ];
    // The hub's own admin pages, for admins and the owner (HUB2-12). Apps: the owner's page to add and check apps.
    $admin = [];
    if (auth()->user()?->isAdmin()) {
        $admin[] = ['label' => __('Accounts'), 'icon' => 'users', 'href' => route('admin.users.index'), 'active' => 'admin.users.*'];
        $admin[] = ['label' => __('Manage announcements'), 'icon' => 'megaphone', 'href' => route('admin.announcements.index'), 'active' => 'admin.announcements.*'];
        if (auth()->user()->isOwner()) {
            $admin[] = ['label' => __('Apps'), 'icon' => 'grid', 'href' => \App\Support\HubNav::adminAppsUrl(), 'active' => 'admin.apps*'];
        }
    }
@endphp
<ul class="space-y-1">
    @foreach ($items as $item)
        <li>
            <a href="{{ $item['href'] }}" class="nav-item {{ request()->routeIs(...(array) $item['active']) ? 'nav-item-active' : '' }}" @if (request()->routeIs(...(array) $item['active'])) aria-current="page" @endif>
                <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$item['icon']] }}"/></svg>
                <span class="flex-1">{{ $item['label'] }}</span>
            </a>
        </li>
    @endforeach
</ul>
@if ($admin !== [])
    <p class="mt-5 px-3 pb-1 text-[11px] font-semibold uppercase tracking-wide text-muted" id="nav-admin">{{ __('Admin') }}</p>
    <ul class="space-y-1" aria-labelledby="nav-admin" data-nav-admin>
        @foreach ($admin as $item)
            <li>
                <a href="{{ $item['href'] }}" class="nav-item {{ request()->routeIs(...(array) $item['active']) ? 'nav-item-active' : '' }}" @if (request()->routeIs(...(array) $item['active'])) aria-current="page" @endif>
                    <svg class="h-[18px] w-[18px] shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="{{ $icons[$item['icon']] }}"/></svg>
                    <span class="flex-1">{{ $item['label'] }}</span>
                </a>
            </li>
        @endforeach
    </ul>
@endif
{{-- The apps: installed ones only (hop-ui), so the block is gone on a hub with no apps yet. --}}
<x-hop::family-nav app="hub" :label="__('HOP family')" />

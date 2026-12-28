<x-marketing-layout :title="__('HOP announcements')" :description="__('News and notices from HOP: new features, planned maintenance and anything that affects your account or your apps.')" :themed="true">
    <section class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <h1 class="text-3xl font-bold text-slate-900 dark:text-white">{{ __('Announcements') }}</h1>
        <p class="mt-2 text-sm text-slate-600 dark:text-white/70">{{ __('Changes to any HOP app are announced here first, as the terms promise.') }}</p>
        <div class="mt-8 space-y-3">
            @forelse ($announcements as $a)
                <a href="{{ route('announcements.show', $a) }}" class="block rounded-2xl border border-slate-200/80 bg-white/70 p-5 transition hover:shadow-md dark:border-white/10 dark:bg-white/3">
                    <p class="text-xs font-semibold uppercase tracking-wider {{ $a->level === 'critical' ? 'text-rose-700 dark:text-rose-400' : ($a->level === 'warning' ? 'text-amber-700 dark:text-amber-400' : 'text-indigo-600 dark:text-indigo-300') }}">{{ $a->app_slug ? (\App\Support\HopApps::find($a->app_slug)?->name ?? ucfirst($a->app_slug)) : 'HOP' }} · {{ \Hop\Ui\Format::date(\App\Support\LocalDate::here($a->published_at)) }}</p>
                    <h2 class="mt-1 break-words text-lg font-semibold text-slate-900 dark:text-white">{{ $a->title }}</h2>
                    <p class="mt-1 line-clamp-2 break-words text-sm text-slate-600 dark:text-white/70">{{ \Illuminate\Support\Str::limit(strip_tags($a->body), 200) }}</p>
                </a>
            @empty
                <p class="text-sm text-slate-600 dark:text-white/70">{{ __('Nothing announced right now.') }}</p>
            @endforelse
        </div>
        <div class="mt-6">{{ $announcements->links() }}</div>
    </section>
</x-marketing-layout>

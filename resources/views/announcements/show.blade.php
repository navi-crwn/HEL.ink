<x-marketing-layout :title="$announcement->title.' - HOP'" :description="\App\Support\Seo::description($announcement->body ?: $announcement->title)" :themed="true">
    <article class="mx-auto max-w-3xl px-4 py-12 sm:px-6">
        <a href="{{ route('announcements.index') }}" class="text-xs text-slate-600 hover:underline dark:text-white/60">← {{ __('All announcements') }}</a>
        <p class="mt-4 text-xs font-semibold uppercase tracking-wider text-indigo-600 dark:text-indigo-300">{{ $announcement->app_slug ? (\App\Support\HopApps::find($announcement->app_slug)?->name ?? ucfirst($announcement->app_slug)) : 'HOP' }} · {{ \Hop\Ui\Format::date(\App\Support\LocalDate::here($announcement->published_at)) ?: __('Draft') }}</p>
        <h1 class="mt-1 break-words text-3xl font-bold text-slate-900 dark:text-white">{{ $announcement->title }}</h1>
        <div class="prose prose-slate mt-6 max-w-none break-words text-slate-700 dark:text-white/80">{!! nl2br(e($announcement->body)) !!}</div>
    </article>
</x-marketing-layout>

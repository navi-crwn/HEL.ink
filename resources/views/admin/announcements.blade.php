<x-app-layout>
    @php($tz = \App\Support\LocalDate::zone(auth()->user()))
    <x-slot name="pageTitle">{{ __('Manage announcements') }} · HOP</x-slot>
    <x-page-header :title="__('Manage announcements')" :subtitle="__('Shown on the home page, the launcher and the Announcements page.')" />
    <x-flash />
    <form method="POST" action="{{ route('admin.announcements.store') }}" class="glass grid gap-3 rounded-2xl p-5 md:grid-cols-2">
        @csrf
        <div class="field md:col-span-2"><label class="label" for="a-title">{{ __('Title') }}</label><input id="a-title" name="title" type="text" class="input" required maxlength="160" value="{{ \App\Support\Input::text(old('title')) }}"></div>
        <div class="field-wide md:col-span-2"><label class="label" for="a-body">{{ __('Message') }}</label><textarea id="a-body" name="body" rows="5" class="input" required>{{ \App\Support\Input::text(old('body')) }}</textarea></div>
        <div class="field-narrow"><label class="label" for="a-level">{{ __('Level') }}</label><select id="a-level" name="level" class="input">@foreach (\App\Models\Announcement::LEVELS as $l)<option value="{{ $l }}" @selected(old('level') === $l)>{{ __(ucfirst($l)) }}</option>@endforeach</select></div>
        <div class="field-narrow"><label class="label" for="a-app">{{ __('App') }}</label><select id="a-app" name="app_slug" class="input"><option value="">{{ __('All apps') }}</option>@foreach ($apps as $app)<option value="{{ $app->slug }}" @selected(old('app_slug') === $app->slug)>{{ $app->name }}</option>@endforeach</select></div>
        <div class="field-datetime"><label class="label" for="a-pub">{{ __('When to publish (leave empty to keep as draft)') }}</label><input id="a-pub" type="datetime-local" name="published_at" class="input" value="{{ \App\Support\Input::text(old('published_at')) }}"></div>
        <div class="field-datetime"><label class="label" for="a-exp">{{ __('Hide after') }}</label><input id="a-exp" type="datetime-local" name="expires_at" class="input" value="{{ \App\Support\Input::text(old('expires_at')) }}" @error('expires_at') aria-invalid="true" @enderror></div>
        {{-- The form sends the zone it names. Without a saved one that is the browser's (resources/js/time-zone.js). --}}
        <input type="hidden" name="timezone" value="{{ $tz }}" data-browser-zone>
        <p class="help md:col-span-2" data-browser-zone="{{ __('Times are in your timezone, :zone.', ['zone' => '{zone}']) }}">{{ __('Times are in your timezone, :zone.', ['zone' => $tz.' ('.\App\Support\LocalDate::offset($tz).')']) }} <a href="{{ route('settings') }}#account" class="underline">{{ __('Change') }}</a></p>
        <div class="flex items-center gap-3 md:col-span-2"><label class="flex items-center gap-2 text-sm text-muted"><input type="checkbox" name="publish_now" value="1" @checked(old('publish_now'))> {{ __('Publish now') }}</label><button class="btn-primary ml-auto">{{ __('Save') }}</button></div>
    </form>
    <div class="glass divide-glass rounded-2xl">
        @forelse ($announcements as $a)
            <div class="flex flex-wrap items-center gap-3 px-5 py-3">
                <span class="chip-blue">{{ $a->app_slug ? (\App\Support\HopApps::find($a->app_slug)?->name ?? ucfirst($a->app_slug)) : __('All apps') }}</span>
                <a href="{{ route('announcements.show', $a) }}" class="min-w-0 max-w-full break-words font-medium text-ink hover:underline">{{ $a->title }}</a>
                <span class="text-xs text-muted">{{ __(ucfirst($a->level)) }} · {{ $a->isLive() ? __('Live') : ($a->published_at ? ($a->published_at->isFuture() ? __('Scheduled') : __('Ended')) : __('Draft')) }}{{ $a->published_at ? ' · '.\Hop\Ui\Format::date($a->published_at->copy()->timezone($tz), true) : '' }}</span>
                <div class="ml-auto flex gap-2">
                    @unless ($a->published_at)
                        <form method="POST" action="{{ route('admin.announcements.update', $a) }}">@csrf @method('PUT')<input type="hidden" name="title" value="{{ $a->title }}"><input type="hidden" name="body" value="{{ $a->body }}"><input type="hidden" name="level" value="{{ $a->level }}"><input type="hidden" name="app_slug" value="{{ $a->app_slug }}"><input type="hidden" name="publish_now" value="1"><button class="btn-outline btn-sm">{{ __('Publish') }}</button></form>
                    @endunless
                    <form method="POST" action="{{ route('admin.announcements.destroy', $a) }}" data-confirm="{{ __('Delete this announcement?') }}" data-danger data-subject="{{ $a->title }}">@csrf @method('DELETE')<button class="btn-danger-outline btn-sm">{{ __('Delete') }}</button></form>
                </div>
            </div>
        @empty
            <p class="px-5 py-4 text-sm text-muted">{{ __('No announcements yet.') }}</p>
        @endforelse
    </div>
    {{ $announcements->links() }}
</x-app-layout>

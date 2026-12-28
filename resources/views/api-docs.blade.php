<x-app-layout>
    <x-slot name="pageTitle">API · HOP</x-slot>
    @php
        $apps = \App\Support\HopApps::all();
        $withApi = \App\Http\Controllers\ApiTokenController::hubTokenApps($apps);
        $ownKeys = \App\Http\Controllers\ApiTokenController::ownKeyApps($apps);
        $withoutApi = array_values(array_filter($apps, fn ($a) => ! config('hop.api_docs.'.$a->slug)));
        $limits = \App\Http\Controllers\ApiTokenController::limitWords();
        // Apps where a key without scopes (made before scopes existed) works, and apps whose scopes have to be named.
        $named = array_filter($withApi, fn ($a) => in_array(config('hop.api_docs.'.$a->slug.'.scopes'), \App\Models\ApiToken::EXPLICIT, true));
        $old = array_udiff($withApi, $named, fn ($a, $b) => $a->slug <=> $b->slug);
        $names = fn (array $list) => implode(', ', array_map(fn ($a) => $a->name, $list));
    @endphp
    <x-page-header :title="__('API keys')" :subtitle="__('One place for the keys of :apps.', ['apps' => $names($withApi)])" />
    <div class="glass space-y-4 rounded-2xl p-5 text-sm text-ink">
        <p>{!! __('Make a key in :settings and send it with every request. An app refuses a key that lacks the scope for what you ask.', ['settings' => '<a href="'.route('settings').'#api" class="underline">'.e(__('Settings → API keys')).'</a>']) !!}</p>
        <pre class="overflow-x-auto rounded-xl bg-slate-900 p-4 text-xs text-slate-100">Authorization: Bearer hlk_…</pre>
        <p>{{ __('An account can have :max keys at a time and make :count an hour. Expired keys and keys made by an app do not count. A revoked key normally stops working at once.', ['max' => \Hop\Auth\ApiLimits::get('max_keys'), 'count' => \Hop\Auth\ApiLimits::get('new_keys_per_hour')]) }}</p>
        <h2 class="section-title">{{ __('Where the APIs live') }}</h2>
        <ul class="list-disc space-y-1 pl-5">
            @foreach ($withApi as $app)
                @php($api = config('hop.api_docs.'.$app->slug))
                <li><strong>{{ $app->name }}</strong>: <code class="break-all">{{ $app->url.$api['base'] }}</code>, {!! __('documented at :link', ['link' => '<a href="'.e($app->url.$api['docs']).'" class="underline">'.e(parse_url($app->url, PHP_URL_HOST).$api['docs']).'</a>']) !!}</li>
            @endforeach
            @if ($withoutApi)
                <li>{{ __(':apps: no API yet.', ['apps' => $names($withoutApi)]) }}</li>
            @endif
        </ul>
        @foreach ($ownKeys as $app)
            @php($own = config('hop.api_docs.'.$app->slug.'.own_keys'))
            <p>{!! __('Keys you made in :app earlier (:prefix…) keep working. You find and revoke them at :link.', ['app' => e($app->name), 'prefix' => e($own['prefix']), 'link' => '<a href="'.e($app->url.$own['path']).'" class="underline">'.e(parse_url($app->url, PHP_URL_HOST).$own['path']).'</a>']) !!}</p>
        @endforeach
        <h2 class="section-title">{{ __('Scopes') }}</h2>
        <ul class="list-disc space-y-1 pl-5">
            @foreach (\App\Http\Controllers\ApiTokenController::availableScopes(array_map(fn ($a) => $a->slug, $withApi)) as $scope => $what)
                <li><code>{{ $scope }}</code>: {{ __($what) }}</li>
            @endforeach
        </ul>
        @if ($old && $named)
            <p class="text-muted">{{ __('A key made before scopes existed can do everything in :apps. :others needs a key that names its scopes.', ['apps' => $names($old), 'others' => $names($named)]) }}</p>
        @endif
        <h2 class="section-title">{{ __('Request limits') }}</h2>
        <p>{{ __('In each app, all your keys together can make :minute requests a minute and :hour an hour. Of those, :wminute a minute and :whour an hour can create, change or delete something.', $limits) }}</p>
        <p>{{ __('Every answer says how much is left:') }}</p>
        <ul class="list-disc space-y-1 pl-5">
            <li><code>RateLimit-Limit</code>, <code>RateLimit-Remaining</code>: {{ __('the limit you are closest to, and what is left of it') }}</li>
            <li><code>RateLimit-Reset</code>: {{ __('seconds until it starts again') }}</li>
        </ul>
        <p>{!! __('The same three come as :headers, where the reset is a Unix time. A request over the limit is not carried out: the answer is :status, and :retry says how many seconds to wait.', ['headers' => '<code>X-RateLimit-*</code>', 'status' => '<code>429</code>', 'retry' => '<code>Retry-After</code>']) !!}</p>
        <p class="text-muted">{{ __('Requests with a wrong or missing key are limited to :count a minute per IP address.', ['count' => \Hop\Auth\ApiLimits::get('refused_per_minute')]) }}</p>
    </div>
</x-app-layout>

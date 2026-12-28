<x-app-layout>
    <x-slot name="pageTitle">{{ __('Settings') }} · HOP</x-slot>
    @php
        $settingsTabs = [
            'account' => [__('Account'), 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'],
            '2fa' => [__('Two-factor'), 'M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z'],
            'backup' => [__('Export data'), 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4'],
            'activity' => [__('Activity log'), 'M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-3 7h3m-3 4h3m-6-4h.01M9 16h.01'],
            'login' => [__('Login history'), 'M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z'],
            'api' => [__('API keys'), 'M10 20l4-16m4 4l4 4-4 4M6 16l-4-4 4-4'],
        ];
        $u = auth()->user();
        $actionLabels = ['created' => __('Created'), 'updated' => __('Updated'), 'deleted' => __('Deleted'), 'suspended' => __('Suspended'), 'activated' => __('Activated'), 'login' => __('Login')];
        // The API tab: the apps that accept hub keys, the keys (newest first; those an app made for itself apart) and the limits.
        $apiApps = collect(\App\Http\Controllers\ApiTokenController::hubTokenApps($apps));
        $ownKeyApps = \App\Http\Controllers\ApiTokenController::ownKeyApps($apps);
        $apiKeys = $u->apiTokens()->latest()->latest('id')->get();
        $serviceKeys = $apiKeys->filter(fn ($key) => $key->serviceName() !== null);
        $activeKeys = \App\Services\ApiKeys::active($u);
        $maxKeys = \Hop\Auth\ApiLimits::get('max_keys');
        $apiLimits = \App\Http\Controllers\ApiTokenController::limitWords();
        // An app can link here with the choice made: /settings?scopes=pixel:upload#api.
        $linkedScopes = array_values(array_intersect(explode(',', \App\Support\Input::text(request('scopes'))), array_keys(\App\Http\Controllers\ApiTokenController::availableScopes($apiApps->pluck('slug')->all()))));
        // old() also holds what the profile form sent, which has a `name` too.
        $keyForm = session('active_tab') === 'api' ? (array) old() : [];
        $chosenScopes = (array) ($keyForm['scopes'] ?? $linkedScopes);
        // Sign-in and activity times are shown in the person's timezone (the app's when none or an unknown one is saved), and say so.
        $tz = \App\Support\LocalDate::zone($u);
        // Apps on this hub that keep something of the member but have no export yet.
        $notExported = collect($apps)->whereIn('slug', (array) config('hop.export_missing'))->pluck('name')->implode(', ');
        $activityFrom = \App\Support\Input::text(request('activity_from'));
        $activityTo = \App\Support\Input::text(request('activity_to'));
    @endphp

    <x-page-header :title="__('Settings')" :subtitle="__('Your account, security and data.')" />

    <div class="grid gap-4 lg:grid-cols-[13rem_minmax(0,1fr)]" x-data="{
        tab: '{{ session('active_tab', $linkedScopes ? 'api' : 'account') }}',
        fromHash() {
            // Older links from the apps (LinkHop: #security, #data) and obvious guesses still land on the right tab.
            const aliases = { security: '2fa', 'two-factor': '2fa', data: 'backup', export: 'backup', tokens: 'api', keys: 'api', logins: 'login', profile: 'account', password: 'account', delete: 'account', 'delete-account': 'account' };
            const hash = window.location.hash.substring(1);
            const hashTab = aliases[hash] || hash;
            if (@js(array_keys($settingsTabs)).includes(hashTab)) {
                this.tab = hashTab;
            }
            // The links from the apps (#delete-account) open the Account tab and go down to the delete section.
            if (hash === 'delete' || hash === 'delete-account') {
                // The tab has to be on screen before there is anything to scroll to: try again on the next frame, a few times.
                const goDown = (tries = 0) => {
                    const el = document.getElementById('delete-account');
                    if (el && el.getBoundingClientRect().height > 0) { el.scrollIntoView({ block: 'start' }); }
                    else if (el && tries < 30) { requestAnimationFrame(() => goDown(tries + 1)); }
                };
                requestAnimationFrame(() => goDown());
            }
        },
        // On a phone the tab row scrolls sideways: bring the active tab into view (opened via #api it sat off-screen).
        reveal() {
            this.$nextTick(() => {
                const row = this.$refs.tabs, active = row && row.querySelector('[aria-selected=true]');
                if (active && row.scrollWidth > row.clientWidth) {
                    // From the rectangles, not offsetLeft: the row is not the tab's offset parent.
                    const a = active.getBoundingClientRect(), r = row.getBoundingClientRect();
                    row.scrollLeft += a.left - r.left - (r.width - a.width) / 2;
                }
            });
        },
        // The language links drop the #tab of the address: put it back when one is used, so the tab stays.
        keepTabOnLanguageLinks() {
            document.addEventListener('click', event => {
                const link = event.target.closest && event.target.closest('a[hreflang]');
                if (link && window.location.hash && !link.href.includes('#')) { link.href += window.location.hash; }
            }, true);
        },
        init() {
            this.keepTabOnLanguageLinks();
            this.fromHash();
            this.reveal();
            // The row gets wider when the web font arrives, which moves the tabs: place it again then.
            document.fonts?.ready.then(() => this.reveal());
            this.$watch('tab', value => { history.replaceState(null, '', '#' + value); this.reveal(); });
        }
    }" @tab-changed.window="tab = $event.detail" @hashchange.window="fromHash()">
        <nav x-ref="tabs" role="tablist" class="focus-inside -mx-1 flex gap-1 overflow-x-auto px-1 pb-1 lg:sticky lg:top-24 lg:mx-0 lg:flex-col lg:self-start lg:overflow-visible lg:px-0" aria-label="{{ __('Settings sections') }}">
            @foreach ($settingsTabs as $key => [$label, $icon])
                <button type="button" role="tab" @click="tab = '{{ $key }}'" class="nav-item min-h-11 shrink-0 whitespace-nowrap" :class="tab === '{{ $key }}' && 'nav-item-active'" :aria-selected="tab === '{{ $key }}' ? 'true' : 'false'" :tabindex="tab === '{{ $key }}' ? 0 : -1">
                    <svg class="h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.8"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg>
                    {{ $label }}
                </button>
            @endforeach
        </nav>
        <div class="min-w-0 space-y-4">
            <x-flash />
            @error('password', 'userDeletion')
                <div class="glass rounded-2xl border-rose-400/40 px-4 py-3 text-sm text-rose-700 dark:text-rose-300" role="alert"><strong>{{ __('Your account was not deleted.') }}</strong> {{ $message }}</div>
            @enderror
            <div class="glass rounded-2xl">
                <div x-show="tab === 'account'" class="divide-glass">
                    @if ($u->isSuperAdmin())
                        <p class="p-5" role="status">{{ __('Superadmin accounts are permanent and read-only, including for the account itself.') }}</p>
                        <dl class="p-5"><dt>{{ __('Name') }}</dt><dd>{{ $u->name }}</dd><dt>{{ __('Email') }}</dt><dd>{{ $u->email }}</dd></dl>
                        @include('settings.time-zone')
                    @else
                    {{-- Each setting is a row: what it is on the left, the fields on the right. --}}
                    <section class="grid gap-4 p-5 md:grid-cols-3 md:gap-8">
                        <div>
                            <h2 class="section-title">{{ __('HOP ID profile') }}</h2>
                            <p class="mt-1 text-xs text-muted">{{ __('One profile for every HOP app: :apps. A new email address counts once you open the link we send there.', ['apps' => collect($apps)->pluck('name')->join(', ')]) }}</p>
                        </div>
                        <div class="space-y-5 md:col-span-2">
                            {{-- A photo that does not load (file missing, storage not linked) falls back to the initial, like the top bar. --}}
                            <div class="flex items-center gap-4" x-data="{ broken: false }">
                                @php $initial = mb_strtoupper(mb_substr($u->name, 0, 1)); @endphp
                                @if ($u->avatarUrl())
                                    <img src="{{ $u->avatarUrl() }}" alt="" class="h-16 w-16 shrink-0 rounded-full object-cover ring-1 ring-slate-500/20" x-show="!broken" x-on:error="broken = true" data-avatar-img>
                                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-slate-500/15 text-xl font-semibold text-ink" x-show="broken" x-cloak data-avatar-initial>{{ $initial }}</div>
                                @else
                                    <div class="flex h-16 w-16 shrink-0 items-center justify-center rounded-full bg-slate-500/15 text-xl font-semibold text-ink">{{ $initial }}</div>
                                @endif
                                <div class="min-w-0 space-y-1.5">
                                    {{-- Change and Remove side by side, the hint under them. --}}
                                    <div class="flex flex-wrap items-center gap-2">
                                        <form method="POST" action="{{ route('profile.avatar') }}" enctype="multipart/form-data">
                                            @csrf
                                            <label class="btn-outline btn-sm cursor-pointer">
                                                <input type="file" name="avatar" accept="image/png,image/jpeg,image/webp,image/gif" class="sr-only" @change="$el.form.requestSubmit()">
                                                {{ __('Change photo') }}
                                            </label>
                                            <button type="submit" class="sr-only">{{ __('Save') }}</button>
                                        </form>
                                        @if ($u->avatar_path)
                                            <form method="POST" action="{{ route('profile.avatar.destroy') }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn-ghost btn-sm">{{ __('Remove') }}</button>
                                            </form>
                                        @endif
                                    </div>
                                    <p class="text-xs text-muted">{{ __('JPG, PNG or WebP, up to :max. Shown as a 400×400 square.', ['max' => \App\Support\Avatar::maxLabel()]) }}</p>
                                </div>
                            </div>
                            @error('avatar')<p class="text-sm text-rose-700 dark:text-rose-400">{{ $message }}</p>@enderror
                            <form method="POST" action="{{ route('profile.update') }}" class="space-y-4"
                                  x-data="{
                                      current: @js((string) $u->username), value: @js((string) ($usernameBlocked ? $u->username : \App\Support\Input::text(old('username', $u->username)))), ok: null,
                                      message: @js(__('Your handle in every HOP app: 3 to 30 lowercase letters, numbers, dots, dashes or underscores.')),
                                      async check() {
                                          const v = (this.value || '').trim().toLowerCase().replace(/^@/, '');
                                          if (v === this.current) { this.ok = null; this.message = @js(__('This is your current username.')); return; }
                                          try {
                                              const r = await fetch(@js(route('profile.username-check')) + '?u=' + encodeURIComponent(v), { headers: { 'Accept': 'application/json' } });
                                              const d = await r.json();
                                              this.ok = d.ok; this.message = d.message;
                                          } catch (e) { this.ok = null; }
                                      },
                                  }">
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="_profile_form" value="1">
                                <input type="hidden" name="_back" value="{{ route('settings', [], false) }}#account">
                                {{-- Two capped columns: no field here is wider than 24rem, whatever the screen. --}}
                                <div class="grid max-w-[49rem] gap-4 sm:grid-cols-2">
                                    <div>
                                        <label for="fsettin-1" class="label">{{ __('Name') }}</label>
                                        <input id="fsettin-1" type="text" name="name" value="{{ \App\Support\Input::text(old('name', $u->name)) }}" class="input" required autocomplete="name">
                                        @error('name')<p class="help-error">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="fsettin-3" class="label">{{ __('Username') }}</label>
                                        <div class="relative">
                                            <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center text-muted">@</span>
                                            <input id="fsettin-3" type="text" name="username" value="{{ $usernameBlocked ? $u->username : \App\Support\Input::text(old('username', $u->username)) }}" class="input pl-7" required autocomplete="username" minlength="3" maxlength="30" x-model="value" @input.debounce.400ms="check()" spellcheck="false" @readonly($usernameBlocked)>
                                        </div>
                                        <p class="help" :class="ok === false && 'help-error'" x-text="message">{{ __('Your handle in every HOP app: 3 to 30 lowercase letters, numbers, dots, dashes or underscores.') }}</p>
                                        {{-- Said before one is used up, not after. --}}
                                        <p class="help" data-username-changes>{{ $usernameBlocked ?? __('You can change it :count times in :days days. Changes left: :left.', ['count' => \App\Support\Username::CHANGES, 'days' => \App\Support\Username::CHANGE_DAYS, 'left' => $usernameChangesLeft]) }}</p>
                                        @error('username')<p class="help-error">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="fsettin-2" class="label">{{ __('Email') }}</label>
                                        <input id="fsettin-2" type="email" name="email" value="{{ \App\Support\Input::text(old('email', $u->email)) }}" class="input" required autocomplete="email">
                                        @error('email')<p class="help-error">{{ $message }}</p>@enderror
                                        @if ($emailChange)
                                            <div class="glass-inset mt-2 space-y-2 rounded-xl p-3 text-sm" role="status" data-email-waiting>
                                                <p class="break-words text-ink">{{ __('Waiting for you to confirm :email.', ['email' => $emailChange->new_email]) }}</p>
                                                <p class="text-xs text-muted">{{ __('Open the link we sent there by :date. Until then you sign in with :old.', ['date' => \App\Support\LocalDate::format($emailChange->expires_at), 'old' => $u->email]) }}</p>
                                                <div class="flex flex-wrap gap-2">
                                                    <button type="submit" form="email-change-resend" class="btn-outline btn-sm">{{ __('Send the link again') }}</button>
                                                    <button type="submit" form="email-change-drop" class="btn-ghost btn-sm">{{ __('Keep my old address') }}</button>
                                                </div>
                                            </div>
                                        @endif
                                    </div>
                                    <div>
                                        <label for="fsettin-2b" class="label">{{ __('Current password (only to change your email)') }}</label>
                                        <input id="fsettin-2b" type="password" name="current_password" class="input" autocomplete="current-password">
                                        @error('current_password')<p class="help-error">{{ $message }}</p>@enderror
                                    </div>
                                    <div>
                                        <label for="fsettin-4" class="label">{{ __('Location') }} <span class="text-muted">({{ __('optional') }})</span></label>
                                        <input id="fsettin-4" type="text" name="location" value="{{ \App\Support\Input::text(old('location', $u->location)) }}" class="input" maxlength="100" autocomplete="address-level2">
                                    </div>
                                    <div class="field sm:col-span-2">
                                        <label for="fsettin-5" class="label">{{ __('Website') }} <span class="text-muted">({{ __('optional') }})</span></label>
                                        <input id="fsettin-5" type="text" name="website" value="{{ \App\Support\Input::text(old('website', $u->website)) }}" class="input" maxlength="200" placeholder="https://" autocomplete="url">
                                        @error('website')<p class="help-error">{{ $message }}</p>@enderror
                                    </div>
                                    <div class="field-wide sm:col-span-2">
                                        <label for="fsettin-6" class="label">{{ __('Bio') }} <span class="text-muted">({{ __('optional') }})</span></label>
                                        <textarea id="fsettin-6" name="bio" rows="3" maxlength="300" class="input">{{ \App\Support\Input::text(old('bio', $u->bio)) }}</textarea>
                                        @error('bio')<p class="help-error">{{ $message }}</p>@enderror
                                    </div>
                                    <label class="flex items-start gap-3 sm:col-span-2">
                                        <input type="checkbox" name="show_owner" value="1" class="mt-0.5" @checked(old('show_owner', $u->show_owner))>
                                        <span class="text-sm text-ink">{{ __('Show my name and photo on what I share in the apps') }}<span class="block text-xs text-muted">{{ __("Off: images, notes and pages you share don't say who made them.") }}</span></span>
                                    </label>
                                </div>
                                <div class="form-actions">
                                    <button type="submit" class="btn-primary">{{ __('Save profile') }}</button>
                                </div>
                            </form>
                            @if ($emailChange)
                                <form id="email-change-resend" method="POST" action="{{ route('email-change.resend') }}" class="hidden">@csrf</form>
                                <form id="email-change-drop" method="POST" action="{{ route('email-change.drop') }}" class="hidden">@csrf @method('DELETE')</form>
                            @endif
                        </div>
                    </section>
                    <section class="grid gap-4 p-5 md:grid-cols-3 md:gap-8">
                        <div>
                            <h2 class="section-title">{{ __('Password') }}</h2>
                            <p class="mt-1 text-xs text-muted">{{ __("Use a long, random password you don't use anywhere else.") }}</p>
                            <x-no-password-hint class="mt-2" />
                        </div>
                        <form method="POST" action="{{ route('password.update') }}" class="space-y-4 md:col-span-2">
                            @csrf
                            @method('PUT')
                            @if ($errors->updatePassword->any())
                                <ul class="glass-inset list-disc space-y-0.5 border-rose-400/40 py-2.5 pl-8 pr-3 text-sm text-rose-700 dark:text-rose-300">
                                    @foreach ($errors->updatePassword->all() as $error)
                                        <li>{{ $error }}</li>
                                    @endforeach
                                </ul>
                            @endif
                            <div class="field-narrow">
                                <label for="fsettin-pw-3" class="label">{{ __('Current password') }}</label>
                                <input id="fsettin-pw-3" type="password" name="current_password" class="input" required autocomplete="current-password">
                            </div>
                            <div class="grid max-w-[49rem] gap-4 sm:grid-cols-2">
                                <div>
                                    <label for="fsettin-pw-4" class="label">{{ __('New password') }}</label>
                                    <input id="fsettin-pw-4" type="password" name="password" class="input" required autocomplete="new-password">
                                </div>
                                <div>
                                    <label for="fsettin-pw-5" class="label">{{ __('Confirm new password') }}</label>
                                    <input id="fsettin-pw-5" type="password" name="password_confirmation" class="input" required autocomplete="new-password">
                                </div>
                            </div>
                            @if ($workingApiKeys > 0)
                                <x-end-api-keys :count="$workingApiKeys" />
                            @endif
                            <div class="form-actions">
                                <button type="submit" class="btn-outline">{{ __('Update password') }}</button>
                            </div>
                        </form>
                    </section>
                    @include('settings.time-zone')
                    <section class="grid gap-4 p-5 md:grid-cols-3 md:gap-8">
                        <div>
                            <h2 class="section-title">{{ __('Interface style') }}</h2>
                            <p class="mt-1 text-xs text-muted">{{ __('Applies to every HOP app on this browser.') }}</p>
                        </div>
                        <div class="md:col-span-2">
                            <div class="form-actions" role="group" aria-label="{{ __('Interface style') }}">
                                <button type="button" class="btn-outline" data-ui-choice="hop" aria-pressed="true" data-call="setHopUi" data-args='["hop"]'>HOP</button>
                                <button type="button" class="btn-outline" data-ui-choice="clean" aria-pressed="false" data-call="setHopUi" data-args='["clean"]'>{{ __('Clean') }}</button>
                            </div>
                        </div>
                    </section>
                    @unless($u->isSuperAdmin())
                        <section id="delete-account" class="grid scroll-mt-24 gap-4 p-5 md:grid-cols-3 md:gap-8" x-data="{
                            showModal: false,
                            password: '',
                            countdown: 10,
                            canDelete: false,
                            timer: null,
                            startCountdown() {
                                this.countdown = 10;
                                this.canDelete = false;
                                clearInterval(this.timer);
                                this.timer = setInterval(() => {
                                    this.countdown--;
                                    if (this.countdown <= 0) {
                                        this.canDelete = true;
                                        clearInterval(this.timer);
                                    }
                                }, 1000);
                            }
                        }">
                            <div>
                                <h2 class="section-title text-rose-700 dark:text-rose-400">{{ __('Delete account') }}</h2>
                                <p class="mt-1 text-xs text-muted">{{ __('Removes your HOP ID and everything you made in the HOP family for good: LinkHop (links, analytics), BioHop (bio pages), PixelHop (images), NoteHop (notes, folders, tags), FileHop and PayHop (your account there).') }}</p>
                                @if ($notExported !== '')
                                    <p class="mt-2 text-xs font-medium text-ink">{{ __('There is no export yet for :apps. What you keep there is gone after this, so copy it yourself first.', ['apps' => $notExported]) }}</p>
                                @endif
                            </div>
                            <div class="flex items-start md:col-span-2">
                                <button type="button" @click="showModal = true; $nextTick(() => startCountdown())" class="btn-danger-outline">{{ __('Delete my account') }}</button>
                            </div>
                            {{-- In <body>: the glass card around this section would otherwise be the frame of "fixed", and on a phone the dialog opened above the screen. --}}
                            <template x-teleport="body">
                            <div x-show="showModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs" @click.self="showModal = false; password = ''" @keydown.escape.window="showModal = false; password = ''">
                                <div class="glass-strong w-full max-w-sm rounded-2xl p-5" x-modal="showModal" data-modal-close="showModal = false; password = ''" role="dialog" aria-modal="true" aria-labelledby="delete-account-title">
                                    <h2 id="delete-account-title" class="text-base font-semibold text-rose-700 dark:text-rose-400">{{ __('Delete account') }}</h2>
                                    <p class="mt-1 text-sm text-muted"><strong class="text-ink">{{ __('This is permanent.') }}</strong> {{ __('What you have in LinkHop, BioHop, PixelHop, NoteHop, FileHop and PayHop is deleted together with your HOP ID.') }}</p>
                                    @if ($notExported !== '')
                                        <p class="mt-2 text-sm text-muted">{{ __('There is no export yet for :apps. What you keep there is gone after this, so copy it yourself first.', ['apps' => $notExported]) }}</p>
                                    @endif
                                    <form method="POST" action="{{ route('profile.destroy') }}" class="mt-4 space-y-3">
                                        @csrf
                                        @method('DELETE')
                                        <div>
                                            <label for="fsettin-pw-6" class="label">{{ __('Confirm your password') }}</label>
                                            <input id="fsettin-pw-6" type="password" name="password" x-model="password" class="input" required autocomplete="current-password">
                                            <x-no-password-hint class="mt-1" />
                                        </div>
                                        <p class="text-center text-xs text-muted">
                                            <span x-show="!canDelete">{!! str_replace('@@S@@', '<span x-text="countdown" class="font-semibold tabular-nums text-ink"></span>', e(__('You can confirm in :seconds s', ['seconds' => '@@S@@']))) !!}</span>
                                            <span x-show="canDelete">{{ __('You can now delete your account.') }}</span>
                                        </p>
                                        <div class="form-actions sm:justify-end">
                                            <button type="button" @click="showModal = false; password = ''" class="btn-outline">{{ __('Cancel') }}</button>
                                            <button type="submit" :disabled="!canDelete || !password" class="btn-danger">{{ __('Delete forever') }}</button>
                                        </div>
                                    </form>
                                </div>
                            </div>
                            </template>
                        </section>
                    @endunless
                    @endif
                </div>
                <div x-show="tab === '2fa'" x-cloak class="space-y-4 p-5">
                    <div>
                        <h2 class="text-base font-semibold text-ink">{{ __('Two-factor authentication') }}</h2>
                        <p class="text-sm text-muted">{{ __('A code from your phone at sign-in, on top of your password.') }}</p>
                    </div>
                    @if(!$u->two_factor_secret)
                        <div class="glass-inset rounded-xl p-4">
                            <h3 class="font-sans tracking-normal font-medium text-ink">{{ __('Turn on two-factor') }}</h3>
                            <p class="mt-1 text-sm text-muted">
                                {{ __('Each sign-in then asks for a code from your authenticator app. You also get recovery codes for when the phone is not at hand.') }}
                            </p>
                            <form method="POST" action="{{ route('settings.2fa.enable') }}" class="mt-4 space-y-3">
                                @csrf
                                <div class="field-narrow">
                                    <label for="fsettin-7" class="label">{{ __('Confirm your password') }}</label>
                                    <input id="fsettin-7" type="password" name="password" class="input" required autocomplete="current-password">
                                    <x-no-password-hint class="mt-1" />
                                </div>
                                <button type="submit" class="btn-primary">
                                    {{ __('Enable 2FA') }}
                                </button>
                            </form>
                        </div>
                    @else
                        @if(!$u->two_factor_confirmed_at)
                            <div class="rounded-xl border border-indigo-500/30 bg-indigo-500/10 p-4">
                                <h3 class="font-sans tracking-normal font-medium text-ink">{{ __('Finish the setup') }}</h3>
                                <p class="mt-1 text-sm text-muted">
                                    {{ __('Scan the QR code with your authenticator app (Google Authenticator, Authy, Aegis, …), then enter the code it shows.') }}
                                </p>
                                <div class="mt-4 flex items-center justify-center bg-white p-4 rounded-lg">
                                    @php
                                        $google2fa = new \PragmaRX\Google2FA\Google2FA();
                                        $secret = decrypt($u->two_factor_secret);
                                        $qrCodeUrl = $google2fa->getQRCodeUrl(
                                            config('app.name'),
                                            $u->email,
                                            $secret
                                        );
                                    @endphp
                                    {!! QrCode::size(200)->generate($qrCodeUrl) !!}
                                </div>
                                <div class="glass-inset mt-4 rounded-xl p-3">
                                    <p class="text-center text-xs text-muted">{{ __("Can't scan? Type this code into the app") }}</p>
                                    <p class="text-center font-mono text-sm text-ink">{{ $secret }}</p>
                                </div>
                                <form method="POST" action="{{ route('settings.2fa.confirm') }}" class="mt-4 space-y-3">
                                    @csrf
                                    <div class="field-short">
                                        <label for="fsettin-8" class="label">{{ __('Enter the 6-digit code from your app') }}</label>
                                        <input id="fsettin-8" type="text" name="code" maxlength="6" pattern="[0-9]{6}" inputmode="numeric" autocomplete="one-time-code" class="input tabular-nums" required @error('code') aria-invalid="true" aria-describedby="fsettin-8-error" @enderror>
                                        {{-- The error sits under the field it is about, not at the top of the page. --}}
                                        @error('code')<p id="fsettin-8-error" class="mt-1.5 text-sm text-rose-700 dark:text-rose-400">{{ $message }}</p>@enderror
                                    </div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <button type="submit" class="btn-primary">
                                            {{ __('Confirm and activate') }}
                                        </button>
                                        <button type="submit" form="cancel-2fa-setup" class="btn-ghost" data-cancel-2fa>{{ __('Cancel setup') }}</button>
                                    </div>
                                </form>
                                <form id="cancel-2fa-setup" method="POST" action="{{ route('settings.2fa.cancel') }}" class="hidden">
                                    @csrf
                                    @method('DELETE')
                                </form>
                            </div>
                        @else
                            <div class="rounded-lg border border-green-200 bg-green-50 p-4 dark:border-green-900/30 dark:bg-green-900/20">
                                <div class="flex items-center gap-2">
                                    <svg class="w-5 h-5 text-green-700 dark:text-green-400" fill="currentColor" viewBox="0 0 20 20">
                                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.707-9.293a1 1 0 00-1.414-1.414L9 10.586 7.707 9.293a1 1 0 00-1.414 1.414l2 2a1 1 0 001.414 0l4-4z" clip-rule="evenodd"/>
                                    </svg>
                                    <h3 class="font-sans tracking-normal font-medium text-green-900 dark:text-green-100">{{ __('Two-factor is on') }}</h3>
                                </div>
                                <p class="mt-1 text-sm text-green-800 dark:text-green-200">
                                    {{ __('Your account asks for a code from your authenticator app at every sign-in.') }}
                                </p>
                            </div>
                            <div class="glass-inset rounded-xl p-4">
                                <h3 class="font-sans tracking-normal font-medium text-ink">{{ __('Recovery codes') }}</h3>
                                <p class="mt-1 text-sm text-muted">
                                    {{ __('Keep these codes somewhere safe. Each one signs you in once if you lose your phone.') }}
                                </p>
                                @php
                                    $recoveryCodes = $u->recoveryCodes();
                                @endphp
                                @if ($recoveryCodes === [])
                                    <p class="mt-4 text-sm font-medium text-ink">{{ trans_choice('{0} You have no recovery codes left|{1} You have :count recovery code left|[2,*] You have :count recovery codes left', 0) }}</p>
                                @else
                                <div class="glass-inset mt-4 grid grid-cols-2 gap-2 rounded-xl p-3">
                                    @foreach($recoveryCodes as $code)
                                        <div class="font-mono text-sm tabular-nums text-ink">{{ $code }}</div>
                                    @endforeach
                                </div>
                                @endif
                                <form method="POST" action="{{ route('settings.2fa.recovery-codes') }}" class="mt-4" data-confirm="{{ __('Make new recovery codes? The old ones stop working.') }}">
                                    @csrf
                                    <input type="hidden" name="password" value="">
                                    <button type="button" data-prompt-password="{{ __('Enter your password to make new recovery codes:') }}" class="btn-outline">
                                        {{ __('Make new codes') }}
                                    </button>
                                </form>
                            </div>
                            @if ($u->isSuperAdmin())
                                <p class="text-sm text-muted" role="status">{{ __('Two-factor stays on for this account. If the authenticator is lost, the server owner can reset it with the hop:reset-2fa command.') }}</p>
                            @else
                            <div class="rounded-lg border border-red-200 bg-red-50 p-4 dark:border-red-900/30 dark:bg-red-900/20">
                                <h3 class="font-sans tracking-normal font-medium text-red-900 dark:text-red-100">{{ __('Turn off two-factor') }}</h3>
                                <p class="mt-1 text-sm text-red-800 dark:text-red-200">
                                    {{ __('Your password alone then signs you in. The account is less protected without it.') }}
                                </p>
                                <form method="POST" action="{{ route('settings.2fa.disable') }}" class="mt-4" data-confirm="{{ __('Turn off two-factor authentication?') }}">
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="password" value="">
                                    <button type="button" data-prompt-password="{{ __('Enter your password to turn off two-factor:') }}" class="btn-danger">
                                        {{ __('Disable 2FA') }}
                                    </button>
                                </form>
                            </div>
                            @endif
                        @endif
                    @endif
                </div>
                <div x-show="tab === 'backup'" x-cloak class="space-y-4 p-5">
                    <div>
                        <h2 class="text-base font-semibold text-ink">{{ __('Export data') }}</h2>
                        <p class="text-sm text-muted">{{ __('Your account lives here; your content lives in each app. Download both.') }}</p>
                    </div>
                    <div class="glass-inset rounded-xl p-4">
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div>
                                <h3 class="font-sans tracking-normal font-medium text-ink">{{ __('Account data (JSON)') }}</h3>
                                <p class="mt-1 text-sm text-muted">{{ __('Profile, roles, recent sign-ins, activity log, API key names and the feedback you sent.') }}</p>
                            </div>
                            <form method="POST" action="{{ route('settings.export.account') }}">
                                @csrf
                                <button type="submit" class="btn-primary btn-sm">{{ __('Download JSON') }}</button>
                            </form>
                        </div>
                    </div>
                    @foreach ($apps as $app)
                        @if ($app->exportUrl())
                            <div class="glass-inset flex flex-wrap items-center justify-between gap-3 rounded-xl p-4">
                                <div>
                                    <h3 class="font-sans tracking-normal font-medium text-ink">{{ $app->name }}</h3>
                                    <p class="mt-1 text-sm text-muted">{{ __(config('hop.export_notes.'.$app->slug) ?? $app->tagline) }}</p>
                                </div>
                                <a href="{{ $app->exportUrl() }}" class="btn-soft btn-sm">{{ __('Export in :app', ['app' => $app->name]) }}</a>
                            </div>
                        @elseif ($note = config('hop.export_notes.'.$app->slug))
                            <div class="glass-inset flex flex-wrap items-center justify-between gap-3 rounded-xl p-4">
                                <div>
                                    <h3 class="font-sans tracking-normal font-medium text-ink">{{ $app->name }}</h3>
                                    <p class="mt-1 text-sm text-muted">{{ __($note) }}</p>
                                </div>
                                <span class="text-xs text-muted">{{ in_array($app->slug, (array) config('hop.export_missing'), true) ? __('No export yet') : __('Nothing to export') }}</span>
                            </div>
                        @endif
                    @endforeach
                </div>
                <div x-show="tab === 'activity'" x-cloak class="space-y-4 p-5">
                    <div class="flex items-center justify-between">
                        <div>
                            <h2 class="text-base font-semibold text-ink">{{ __('Activity log') }}</h2>
                            <p class="text-sm text-muted">{{ __('25 actions a page, newest first. Pick a type or dates to narrow the list.') }} {{ __('Times in :zone', ['zone' => $tz]) }}.</p>
                        </div>
                    </div>
                    <form method="GET" action="{{ route('settings') }}#activity" class="glass-inset rounded-xl p-4">
                        <input type="hidden" name="tab" value="activity">
                        {{-- Dates are short fields; the buttons sit on their row at the same height. --}}
                        <div class="flex flex-wrap items-end gap-3">
                            @if (count($activityTypes) > 1 || $activityType !== '')
                                <div class="field-short">
                                    <label for="activity-type" class="label">{{ __('Type') }}</label>
                                    <select id="activity-type" name="activity_type" class="input">
                                        <option value="">{{ __('All') }}</option>
                                        @foreach ($activityTypes as $type)
                                            <option value="{{ $type }}" @selected($activityType === $type)>{{ $actionLabels[$type] ?? ucfirst($type) }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            @endif
                            <div class="field-short">
                                <label for="fsettin-15" class="label">{{ __('From date') }}</label>
                                <input id="fsettin-15" type="date" name="activity_from" value="{{ $activityFrom }}" class="input tabular-nums">
                            </div>
                            <div class="field-short">
                                <label for="fsettin-16" class="label">{{ __('To date') }}</label>
                                <input id="fsettin-16" type="date" name="activity_to" value="{{ $activityTo }}" class="input tabular-nums">
                            </div>
                            <div class="form-actions w-full sm:w-auto">
                                <a href="{{ route('settings') }}#activity" class="btn-ghost">{{ __('Clear') }}</a>
                                <button type="submit" class="btn-outline">{{ __('Apply filter') }}</button>
                            </div>
                        </div>
                        @if ($activityFrom && $activityTo && $activityFrom > $activityTo)
                            <p class="mt-3 text-sm text-rose-700 dark:text-rose-400" role="alert">{{ __('The start date is after the end date, so nothing matches.') }}</p>
                        @endif
                    </form>
                    <div class="space-y-2">
                        @forelse ($activityLogs as $log)
                            <div class="glass-inset rounded-xl p-3">
                                <div class="flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <p class="break-words text-sm font-medium text-ink">{{ \App\Support\ActivityText::of($log->description) }}</p>
                                        <p class="text-xs tabular-nums text-muted">{{ \Hop\Ui\Format::date(\Carbon\Carbon::parse($log->created_at)->timezone($tz), true) }}</p>
                                    </div>
                                    <span class="chip-gray shrink-0">
                                        {{ $actionLabels[$log->action] ?? ucfirst($log->action) }}
                                    </span>
                                </div>
                            </div>
                        @empty
                            <p class="text-sm text-muted">{{ __('No activity in this period.') }}</p>
                        @endforelse
                    </div>
                    @if ($activityLogs->hasPages())
                        <nav class="flex items-center justify-between gap-2" aria-label="{{ __('Activity log pages') }}">
                            @if ($activityLogs->onFirstPage())
                                <span class="btn-ghost pointer-events-none opacity-50" aria-disabled="true">{{ __('Back') }}</span>
                            @else
                                <a href="{{ $activityLogs->previousPageUrl() }}" rel="prev" class="btn-ghost">{{ __('Back') }}</a>
                            @endif
                            <span class="text-xs text-muted">{{ __('Page :page', ['page' => $activityLogs->currentPage()]) }}</span>
                            @if ($activityLogs->hasMorePages())
                                <a href="{{ $activityLogs->nextPageUrl() }}" rel="next" class="btn-ghost">{{ __('Next') }}</a>
                            @else
                                <span class="btn-ghost pointer-events-none opacity-50" aria-disabled="true">{{ __('Next') }}</span>
                            @endif
                        </nav>
                    @endif
                </div>
                <div x-show="tab === 'login'" x-cloak class="space-y-4 p-5">
                    <div>
                        <h2 class="text-base font-semibold text-ink">{{ __('Login history') }}</h2>
                        <p class="text-sm text-muted">{{ __('Your last 5 sign-ins') }} · {{ __('Times in :zone', ['zone' => $tz]) }}</p>
                    </div>
                    @forelse($loginHistories as $index => $history)
                        <div class="glass-inset rounded-xl p-4">
                            <div class="flex items-start justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="flex h-8 w-8 items-center justify-center rounded-xl bg-indigo-500/15 text-sm font-medium tabular-nums text-indigo-600 dark:text-indigo-300">
                                        {{ $index + 1 }}
                                    </span>
                                    <div>
                                        <p class="text-sm font-medium tabular-nums text-ink">
                                            {{ \Hop\Ui\Format::date(\Carbon\Carbon::parse($history->logged_in_at)->timezone($tz), true) }}
                                        </p>
                                        <p class="text-xs text-muted">{{ \Carbon\Carbon::parse($history->logged_in_at)->diffForHumans() }}</p>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2">
                                    @if($history->is_proxy)
                                        <span class="rounded-full bg-red-100 px-2 py-1 text-xs font-medium text-red-700 dark:bg-red-900/30 dark:text-red-400" title="{{ __('Proxy confidence: :percent%', ['percent' => $history->proxy_confidence]) }}">
                                            ⚠ {{ ucfirst($history->proxy_type) }}
                                        </span>
                                    @endif
                                    @if($index === 0)
                                        <span class="rounded-full bg-green-100 px-2 py-1 text-xs font-medium text-green-800 dark:bg-green-900/30 dark:text-green-400">
                                            {{ __('Current') }}
                                        </span>
                                    @endif
                                </div>
                            </div>
                            <div class="mt-3 grid grid-cols-2 md:grid-cols-4 gap-3 text-xs">
                                <div>
                                    <p class="font-medium text-muted">{{ __('IP address') }}</p>
                                    <p class="break-all text-ink">{{ $history->ip_address ?? __('Unknown') }}</p>
                                </div>
                                <div>
                                    <p class="font-medium text-muted">{{ __('Location') }}</p>
                                    <p class="text-ink">
                                        @if($history->city && $history->country)
                                            {!! country_flag($history->country) !!} {{ $history->city }}, {{ country_name($history->country) }}
                                        @elseif($history->country)
                                            {!! country_flag($history->country) !!} {{ country_name($history->country) }}
                                        @else
                                            {{ __('Unknown') }}
                                        @endif
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium text-muted">{{ __('Provider') }}</p>
                                    <p class="text-ink truncate" title="{{ $history->isp ?? $history->provider ?? __('Unknown') }}">
                                        {{ \Illuminate\Support\Str::limit($history->isp ?? $history->provider ?? __('Unknown'), 20) }}
                                    </p>
                                </div>
                                <div>
                                    <p class="font-medium text-muted">{{ __('Device') }}</p>
                                    <p class="text-ink">{{ $history->device ?? __('Desktop') }}</p>
                                </div>
                                <div>
                                    <p class="font-medium text-muted">{{ __('Browser') }}</p>
                                    <p class="text-ink">{{ $history->browser ?? __('Unknown') }}</p>
                                </div>
                            </div>
                        </div>
                    @empty
                        <p class="text-sm text-muted">{{ __('No sign-ins recorded yet.') }}</p>
                    @endforelse
                    {{-- The licence of the DB-IP Lite file asks for this link where its places are shown. --}}
                    @if ($loginHistories->contains(fn ($h) => $h->country !== null) && is_file((string) config('services.geolite.city_db')))
                        <p class="text-xs text-muted"><a href="https://db-ip.com" target="_blank" rel="noopener" class="underline">IP Geolocation by DB-IP</a></p>
                    @endif
                    {{-- Opening an app through the hub is a hand-off, not a new sign-in: kept in its own folded list so it never hides the sign-ins above. --}}
                    @if ($appSignIns->isNotEmpty())
                        <details class="glass-inset rounded-xl">
                            <summary class="flex min-h-11 cursor-pointer items-center justify-between gap-3 px-4 py-2 text-sm font-medium text-ink">
                                <span>{{ __('App sign-ins') }}</span>
                                <span class="text-xs font-normal tabular-nums text-muted">{{ $appSignIns->count() }}</span>
                            </summary>
                            <div class="px-4 pb-4">
                                <p class="text-xs text-muted">{{ __('Each time you open an app from here, the hub signs you in to it. These are not new sign-ins to your account.') }}</p>
                                <ul class="mt-2 divide-y divide-slate-500/10">
                                    @foreach ($appSignIns as $handoff)
                                        <li class="flex flex-wrap items-baseline justify-between gap-x-3 gap-y-0.5 py-2 text-sm">
                                            <span class="min-w-0 truncate font-medium text-ink">{{ $handoff->provider ?? __('Unknown') }}</span>
                                            <time class="shrink-0 text-xs tabular-nums text-muted" datetime="{{ $handoff->logged_in_at->toIso8601String() }}">{{ \Hop\Ui\Format::date($handoff->logged_in_at->timezone($tz), true) }}</time>
                                            <span class="w-full truncate text-xs text-muted">{{ collect([$handoff->device, $handoff->browser, $handoff->ip_address])->filter()->implode(' · ') ?: __('Unknown device') }}</span>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </details>
                    @endif
                </div>
                <!-- API keys -->
                <div x-show="tab === 'api'" x-cloak x-data="apiSettings()" class="space-y-4 p-5">
                    @if ($u->isSuperAdmin())
                        <p role="status">{{ __('Superadmin accounts are permanent and read-only, including for the account itself.') }}</p>
                    @else
                    <div class="space-y-1">
                        <h2 class="text-base font-semibold text-ink">{{ __('API keys') }}</h2>
                        <p class="text-sm text-muted">{{ __('A key lets a program or script use :apps for you. You choose what each key may do.', ['apps' => $apiApps->pluck('name')->join(', ')]) }}</p>
                        <p class="text-sm text-muted">{{ __('In each app, all your keys together can make :minute requests a minute and :hour an hour. Of those, :wminute a minute and :whour an hour can create, change or delete something.', $apiLimits) }}</p>
                        @foreach ($ownKeyApps as $app)
                            @php($own = config('hop.api_docs.'.$app->slug.'.own_keys'))
                            <p class="text-sm text-muted">{!! __('Keys you made in :app earlier (:prefix…) keep working. You find and revoke them at :link.', ['app' => e($app->name), 'prefix' => e($own['prefix']), 'link' => '<a href="'.e($app->url.$own['path']).'" class="underline">'.e(parse_url($app->url, PHP_URL_HOST).$own['path']).'</a>']) !!}</p>
                        @endforeach
                    </div>
                    <div class="glass-inset rounded-xl p-4">
                        <h3 class="font-sans tracking-normal mb-3 text-sm font-semibold text-ink">{{ __('Create a key') }}</h3>
                        <form method="POST" action="{{ route('api-tokens.store') }}" @submit.prevent="createKey" class="space-y-4">
                            @csrf
                            <div class="field-narrow">
                                <label for="api-key-name" class="label">{{ __('Key name') }}</label>
                                <input id="api-key-name" type="text" name="name" value="{{ \App\Support\Input::text($keyForm['name'] ?? '') }}" placeholder="{{ __('ShareX, my script, …') }}" required maxlength="255" class="input">
                                <p class="help">{{ __('A name that tells you where the key is used.') }}</p>
                            </div>
                            <fieldset>
                                <legend class="label">{{ __('What the key may do') }}</legend>
                                <div class="mt-1 grid gap-4 sm:grid-cols-2">
                                    @foreach ($apiApps as $app)
                                        <div role="group" aria-label="{{ $app->name }}">
                                            <p class="text-sm font-medium text-ink">{{ $app->name }}</p>
                                            @foreach (\App\Http\Controllers\ApiTokenController::availableScopes([$app->slug]) as $scope => $what)
                                                <label class="flex min-h-11 items-center gap-2 text-sm text-ink sm:min-h-8"><input type="checkbox" name="scopes[]" value="{{ $scope }}" @checked(in_array($scope, $chosenScopes, true))> <span>{{ __($what) }} <code class="text-xs text-muted">{{ $scope }}</code></span></label>
                                            @endforeach
                                        </div>
                                    @endforeach
                                </div>
                            </fieldset>
                            <div class="field-narrow">
                                <label for="api-key-expiry" class="label">{{ __('Works for') }}</label>
                                <select id="api-key-expiry" name="expires_in" class="input">
                                    @foreach (['never' => __('No end date'), '30' => __('30 days'), '90' => __('90 days'), '365' => __('1 year')] as $value => $label)
                                        <option value="{{ $value }}" @selected(\App\Support\Input::text($keyForm['expires_in'] ?? 'never') === (string) $value)>{{ $label }}</option>
                                    @endforeach
                                </select>
                            </div>
                            @if ($keyForm && $errors->any())
                                <p role="alert" class="text-sm text-rose-700 dark:text-rose-300" x-show="!error && active < max">{{ $errors->first() }}</p>
                            @endif
                            <p x-show="error" x-cloak x-text="error" role="alert" class="text-sm text-rose-700 dark:text-rose-300"></p>
                            <p x-show="active >= max && !error" @if ($activeKeys < $maxKeys) x-cloak @endif class="text-sm text-ink">{{ __('An account can have :max API keys. Revoke keys you no longer use until you have fewer than that, then make a new one.', ['max' => $maxKeys]) }}</p>
                            <button type="submit" class="btn-primary" :disabled="isCreating">
                                <span x-show="!isCreating">{{ __('Create key') }}</span>
                                <span x-show="isCreating" x-cloak>{{ __('Creating…') }}</span>
                            </button>
                        </form>
                    </div>
                    <!-- New keys, shown until the person closes the box -->
                    <template x-for="made in newKeys" :key="made.token">
                        <div class="rounded-xl border border-emerald-300 bg-emerald-50 p-4 dark:border-emerald-700 dark:bg-emerald-900/20" role="status" data-new-key>
                            <h3 class="font-sans tracking-normal mb-1 break-words text-sm font-semibold text-emerald-900 dark:text-emerald-200" x-text="made.name ? @js(__('Key created: :name')).replace(':name', () => made.name) : @js(__('Key created'))"></h3>
                            <p class="mb-3 text-xs text-emerald-800 dark:text-emerald-300">{{ __('Copy it now. It stays here until you close this box or leave the page, and is never shown again.') }}</p>
                            <div class="flex flex-wrap items-center gap-2">
                                <div class="min-w-0 max-w-[28rem] flex-1 basis-56">
                                    <input type="text" :value="made.token" readonly @focus="$el.select()" aria-label="{{ __('New key') }}" class="input font-mono">
                                </div>
                                <button type="button" @click="copyKey(made, $root)" class="btn-secondary">
                                    <span x-show="!made.copied">{{ __('Copy') }}</span>
                                    <span x-show="made.copied">{{ __('Copied!') }}</span>
                                </button>
                                <button type="button" @click="newKeys = newKeys.filter(k => k !== made)" class="btn-outline">{{ __('Close') }}</button>
                            </div>
                        </div>
                    </template>
                    <!-- Keys the person made -->
                    <div>
                        <div class="mb-3 flex flex-wrap items-baseline justify-between gap-2">
                            <h3 class="font-sans tracking-normal text-sm font-semibold text-ink">{{ __('Your API keys') }}</h3>
                            <p class="text-sm tabular-nums text-muted" x-text="countText" data-key-count>{{ __(':count of :max keys', ['count' => $activeKeys, 'max' => $maxKeys]) }}</p>
                        </div>
                        <ul class="space-y-3" x-ref="keys" @submit="revokeKey">
                            @foreach ($apiKeys->filter(fn ($key) => $key->serviceName() === null) as $key)
                                @include('settings.api-key', ['key' => $key, 'apps' => $apiApps])
                            @endforeach
                        </ul>
                        <p class="text-sm text-muted" x-show="listed === 0" @if ($apiKeys->contains(fn ($key) => $key->serviceName() === null)) x-cloak @endif>{{ __('No API keys yet.') }}</p>
                    </div>
                    <!-- Keys an app made for itself -->
                    @if ($serviceKeys->isNotEmpty())
                        <div>
                            <h3 class="font-sans tracking-normal mb-1 text-sm font-semibold text-ink">{{ __('Made by your apps') }}</h3>
                            <p class="mb-3 text-sm text-muted">{{ __('They do not count towards your :max keys and have a request limit of their own.', ['max' => $maxKeys]) }}</p>
                            <ul class="space-y-3" @submit="revokeKey">
                                @foreach ($serviceKeys as $key)
                                    @include('settings.api-key', ['key' => $key, 'apps' => $apiApps])
                                @endforeach
                            </ul>
                        </div>
                    @endif
                    <!-- API documentation -->
                    <div class="rounded-xl border border-indigo-500/30 bg-indigo-500/10 p-4">
                        <h3 class="section-title mb-1">{{ __('API documentation') }}</h3>
                        <p class="mb-3 text-sm text-muted">{{ __('Where each API lives, how to send a key and what happens at the limit.') }}</p>
                        <a href="{{ route('api-docs') }}" class="btn-outline btn-sm">
                            {{ __('View API docs') }}
                        </a>
                    </div>
                    @endif
                </div>
            </div>
        </div>
    </div>
    <script nonce="{{ Vite::cspNonce() }}">
    function apiSettings() {
        const flashed = @js(session('api_token', ''));
        return {
            newKeys: flashed ? [{ token: flashed, name: '', copied: false }] : [],
            active: @js($activeKeys),
            max: @js($maxKeys),
            listed: @js($apiKeys->filter(fn ($key) => $key->serviceName() === null)->count()),
            isCreating: false,
            error: '',
            get countText() {
                return @js(__(':count of :max keys')).replace(':count', this.active).replace(':max', this.max);
            },
            async createKey(event) {
                const form = event.target;
                this.isCreating = true;
                this.error = '';
                try {
                    const body = new FormData(form);
                    body.append('in_page', '1');
                    const response = await fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json' }, body });
                    const data = await response.json();
                    if (typeof data.active === 'number') { this.active = data.active; this.max = data.max; }
                    if (! response.ok || ! data.token) {
                        this.error = response.status === 419 ? @js(__('This page has been open for too long. Reload it and try again.')) : data.message || @js(__('Something went wrong while creating the key.'));
                        return;
                    }
                    // The key stays in its box until it is closed; the list gets its row, with Revoke, at once.
                    this.newKeys.unshift({ token: data.token, id: data.id, name: data.name, copied: false });
                    this.$refs.keys.insertAdjacentHTML('afterbegin', data.row);
                    this.listed++;
                    form.reset();
                    this.$nextTick(() => this.$root.querySelector('[data-new-key] input')?.focus());
                } catch (error) {
                    console.error('Error creating key:', error);
                    this.error = @js(__('Something went wrong while creating the key.'));
                } finally {
                    this.isCreating = false;
                }
            },
            // The question is asked first (data-confirm); this runs on "yes". Without a reload, so a new key above stays readable.
            async revokeKey(event) {
                const form = event.target;
                if (! form.matches('[data-revoke-key]')) return;
                event.preventDefault();
                const button = form.querySelector('button');
                button.disabled = true;
                try {
                    const response = await fetch(form.action, { method: 'POST', headers: { 'Accept': 'application/json' }, body: new FormData(form) });
                    // 404: it was revoked in another tab.
                    if (! response.ok && response.status !== 404) throw new Error('HTTP ' + response.status);
                    const data = response.ok ? await response.json() : {};
                    const row = form.closest('[data-api-key]');
                    this.newKeys = this.newKeys.filter(k => String(k.id) !== row.dataset.apiKey);
                    if (this.$refs.keys.contains(row)) {
                        this.listed--;
                        this.active = data.active ?? Math.max(0, this.active - 1);
                    }
                    row.remove();
                } catch (error) {
                    console.error('Error revoking key:', error);
                    button.disabled = false;
                    window.HopDialogs.alert({ message: @js(__('The key could not be revoked. Reload the page and try again.')) });
                }
            },
            async copyKey(made, root) {
                try {
                    await navigator.clipboard.writeText(made.token);
                    made.copied = true;
                    setTimeout(() => { made.copied = false; }, 2000);
                } catch {
                    // No clipboard here (an address without https): select it, so Ctrl+C works.
                    [...root.querySelectorAll('[data-new-key] input')].find(i => i.value === made.token)?.focus();
                }
            },
        };
    }
    </script>
</x-app-layout>

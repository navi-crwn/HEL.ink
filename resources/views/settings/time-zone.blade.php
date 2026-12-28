{{-- The zone of every date and time the hub shows this person. Needs $tz (LocalDate::zone). --}}
<section class="grid gap-4 p-5 md:grid-cols-3 md:gap-8">
    <div>
        <h2 class="section-title">{{ __('Time zone') }}</h2>
        <p class="mt-1 text-xs text-muted">{{ __('Your sign-ins, activity and announcements show their times in this zone. The first time, the hub takes it from your browser.') }}</p>
    </div>
    <form method="POST" action="{{ route('settings.timezone') }}" class="space-y-4 md:col-span-2">
        @csrf
        @method('PUT')
        <div class="field">
            <label for="fsettin-tz" class="label">{{ __('Time zone') }}</label>
            <select id="fsettin-tz" name="timezone" class="input">
                @foreach (\App\Support\LocalDate::zones($tz) as $name => $label)
                    <option value="{{ $name }}" @selected($name === $tz)>{{ $label }}</option>
                @endforeach
            </select>
            @error('timezone')<p class="help-error">{{ $message }}</p>@enderror
        </div>
        <div class="form-actions">
            <button type="submit" class="btn-outline">{{ __('Save') }}</button>
        </div>
    </form>
</section>

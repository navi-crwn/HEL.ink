<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name') }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; line-height: 1.6; color: #333; max-width: 560px; margin: 0 auto; padding: 20px;">
    <p>{{ __('Hello :name,', ['name' => $user->name]) }}</p>
    @if ($apps !== '')
        <p>{{ __('Your :app account is ready. With it you sign in to :apps, without signing up again.', ['app' => config('app.name'), 'apps' => $apps]) }}</p>
    @else
        <p>{{ __('Your :app account is ready.', ['app' => config('app.name')]) }}</p>
    @endif
    @if ($isGoogleUser)
        <p>{{ __('You can add a password later in your settings, so you can still sign in if you lose access to Google.') }}</p>
    @endif
    <p>{{ __('We recommend two-factor codes. You turn them on in Settings, under Two-factor.') }}</p>
    <p><a href="{{ hub_url('dashboard') }}" style="display: inline-block; padding: 10px 20px; border-radius: 6px; background: #4f46e5; color: #fff; text-decoration: none; font-weight: 600;">{{ __('Open your dashboard') }}</a></p>
    <p>{!! __('Questions? The <a href=":url">Help Center</a> has a short guide for every app.', ['url' => e(\App\Support\Seo::url('help'))]) !!}</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>

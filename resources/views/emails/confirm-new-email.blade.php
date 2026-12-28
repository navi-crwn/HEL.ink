<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name') }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; line-height: 1.6; color: #333; max-width: 560px; margin: 0 auto; padding: 20px;">
    <p>{{ __('Somebody asked to use this address for a :app account. If that was you, confirm it with this link:', ['app' => config('app.name')]) }}</p>
    <p><a href="{{ $url }}" style="display: inline-block; padding: 10px 20px; border-radius: 6px; background: #4f46e5; color: #fff; text-decoration: none; font-weight: 600;">{{ __('Confirm this address') }}</a></p>
    <p style="font-size: 13px; word-break: break-all;"><a href="{{ $url }}" style="color: #4f46e5;">{{ $url }}</a></p>
    <p>{{ __('The link works until :date. If you are signed out, sign in with your old address first. The account keeps the old address until you open the link.', ['date' => $until]) }}</p>
    <p>{{ __('If it was not you, ignore this email. This address is then not used.') }}</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>

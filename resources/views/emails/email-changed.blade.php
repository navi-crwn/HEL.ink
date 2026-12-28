<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name') }}</title>
</head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Arial, sans-serif; line-height: 1.6; color: #333; max-width: 560px; margin: 0 auto; padding: 20px;">
    <p>{{ __('Hello :name,', ['name' => $name]) }}</p>
    @if ($done)
        <p>{{ __('The email address of your :app account was just changed to :email. Your other sessions were signed out.', ['app' => config('app.name'), 'email' => $maskedEmail]) }}</p>
        <p>{{ __('If this was you, there is nothing to do. If it was not, take your account back with this link. It works until :date.', ['date' => $until]) }}</p>
    @else
        <p>{{ __('Somebody who knows your password asked to move your :app account to :email. Nothing has changed yet: this address keeps working until the new one is confirmed.', ['app' => config('app.name'), 'email' => $maskedEmail]) }}</p>
        <p>{{ __('If this was you, there is nothing to do. If it was not, stop it with this link. It also works for :days days after a change.', ['days' => \App\Models\EmailChange::UNDO_DAYS]) }}</p>
    @endif
    <p><a href="{{ $url }}" style="display: inline-block; padding: 10px 20px; border-radius: 6px; background: #be123c; color: #fff; text-decoration: none; font-weight: 600;">{{ __('This was not me') }}</a></p>
    <p style="font-size: 13px; word-break: break-all;"><a href="{{ $url }}" style="color: #be123c;">{{ $url }}</a></p>
    <p>{{ __('It keeps this address on the account, signs everybody out and sends you a link to choose a new password.') }}</p>
    <p>{{ config('app.name') }}</p>
</body>
</html>

{{-- The password and "confirm your address" mails (AppServiceProvider). The framework's own page of this name has English
     sentences around the text. --}}
<x-mail::message>
@if (! empty($greeting))
# {{ $greeting }}
@endif

@foreach ($introLines as $line)
{{ $line }}

@endforeach
@isset($actionText)
<x-mail::button :url="$actionUrl" color="primary">
{{ $actionText }}
</x-mail::button>
@endisset

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
{{ config('app.name') }}

@isset($actionText)
<x-slot:subcopy>
{{ __('If the button does not work, open this address in your browser:') }} <span class="break-all">[{{ $displayableActionUrl }}]({{ $actionUrl }})</span>
</x-slot:subcopy>
@endisset
</x-mail::message>

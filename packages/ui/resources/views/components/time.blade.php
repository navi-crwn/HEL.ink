{{-- A moment as people say it ("3 days ago", "3 hari yang lalu"), with the full date on hover and in datetime.
     relative=false writes the date itself ("27 Dec 2026"). --}}
@props(['at' => null, 'relative' => true, 'withTime' => true, 'locale' => null])
@php $d = \Hop\Ui\Format::carbon($at); @endphp
@if ($d)
<time datetime="{{ $d->toIso8601String() }}" title="{{ \Hop\Ui\Format::date($d, (bool) $withTime, $locale) }}" {{ $attributes }}>{{ $relative ? \Hop\Ui\Format::ago($d, $locale) : \Hop\Ui\Format::date($d, false, $locale) }}</time>
@endif

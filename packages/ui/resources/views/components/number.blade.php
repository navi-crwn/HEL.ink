{{-- A number in the reader's language: 1,532 (en), 1.532 (id). Hop\Ui\Format::number. --}}
@props(['value' => 0, 'decimals' => 0, 'locale' => null])
<span {{ $attributes->merge(['class' => 'tabular-nums']) }}>{{ \Hop\Ui\Format::number($value, (int) $decimals, $locale) }}</span>

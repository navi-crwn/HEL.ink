{{-- An amount of money in the reader's language: "Rp 65.000" (id), "IDR 65,000" (en). Hop\Ui\Format::money. --}}
@props(['amount' => 0, 'currency' => 'IDR', 'locale' => null])
<span {{ $attributes->merge(['class' => 'tabular-nums']) }}>{{ \Hop\Ui\Format::money($amount, $currency, $locale) }}</span>

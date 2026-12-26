<?php

namespace Hop\Ui;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Numbers, money and dates written the way the reader's language writes them: 1,532 in English and
 * 1.532 in Indonesian, "Rp 65.000", "3 days ago" / "3 hari yang lalu". The language is the app's current
 * one unless a code is given. Uses PHP's intl extension when it is there, and a small table of the nine
 * family languages when it is not, so a page never breaks on a server without intl.
 *
 * In Blade: <x-hop::number :value="$n" />, <x-hop::money :amount="65000" currency="IDR" />,
 * <x-hop::time :at="$date" />, or the directives @hopNumber($n), @hopMoney($amount, 'IDR'),
 *
 * @hopDate($date) and @hopAgo($date).
 */
final class Format
{
    /** Thousands and decimal separators per language, for servers without intl. */
    private const SEPARATORS = [
        'en' => [',', '.'], 'zh-CN' => [',', '.'], 'ja' => [',', '.'],
        'id' => ['.', ','], 'de' => ['.', ','], 'es' => ['.', ','], 'pt-BR' => ['.', ','],
        'fr' => ["\u{202F}", ','], 'ru' => ["\u{00A0}", ','],
    ];

    /** Currencies written without cents. */
    private const NO_CENTS = ['IDR', 'JPY', 'KRW', 'VND', 'CLP', 'HUF', 'ISK', 'TWD'];

    public static function locale(?string $locale = null): string
    {
        return Locales::normalize($locale ?? app()->getLocale());
    }

    public static function number(int|float|string|null $value, int $decimals = 0, ?string $locale = null): string
    {
        $value = (float) $value;
        $locale = self::locale($locale);
        if (class_exists(\NumberFormatter::class)) {
            $f = new \NumberFormatter(self::icu($locale), \NumberFormatter::DECIMAL);
            $f->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $decimals);
            $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $decimals);
            $out = $f->format($value);
            if ($out !== false) {
                return $out;
            }
        }
        [$thousands, $point] = self::SEPARATORS[$locale] ?? self::SEPARATORS['en'];

        return number_format($value, $decimals, $point, $thousands);
    }

    /** "Rp 65.000" (id), "IDR 65,000" (en), "€12.50"; whole amounts for currencies without cents (IDR, JPY, …). */
    public static function money(int|float|string|null $amount, string $currency = 'IDR', ?string $locale = null): string
    {
        $amount = (float) $amount;
        $currency = strtoupper($currency);
        $locale = self::locale($locale);
        $cents = in_array($currency, self::NO_CENTS, true) ? 0 : 2;
        if (class_exists(\NumberFormatter::class)) {
            $f = new \NumberFormatter(self::icu($locale), \NumberFormatter::CURRENCY);
            $f->setAttribute(\NumberFormatter::MIN_FRACTION_DIGITS, $cents);
            $f->setAttribute(\NumberFormatter::MAX_FRACTION_DIGITS, $cents);
            $out = $f->formatCurrency($amount, $currency);
            if ($out !== false) {
                return $out;
            }
        }
        $symbol = ['IDR' => 'Rp', 'USD' => '$', 'EUR' => '€', 'JPY' => '¥', 'GBP' => '£'][$currency] ?? $currency;

        return $symbol."\u{00A0}".self::number($amount, $cents, $locale);
    }

    /** 1.2 MB, 340 KB: with the language's decimal mark. */
    public static function bytes(int|float|null $bytes, ?string $locale = null): string
    {
        $bytes = max(0, (float) $bytes);
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $i = 0;
        while ($bytes >= 1024 && $i < count($units) - 1) {
            $bytes /= 1024;
            $i++;
        }

        return self::number($bytes, $i === 0 || $bytes >= 10 ? 0 : 1, $locale).' '.$units[$i];
    }

    /** The date in the reader's language: "27 Dec 2026" / "27 Des 2026"; with $time also the hour. */
    public static function date(mixed $date, bool $time = false, ?string $locale = null): string
    {
        $d = self::carbon($date);

        return $d ? $d->locale(self::carbonLocale($locale))->isoFormat($time ? 'lll' : 'll') : '';
    }

    /** "3 days ago" / "3 hari yang lalu", "in 2 hours". */
    public static function ago(mixed $date, ?string $locale = null): string
    {
        $d = self::carbon($date);

        return $d ? $d->locale(self::carbonLocale($locale))->diffForHumans() : '';
    }

    public static function carbon(mixed $date): ?CarbonInterface
    {
        if ($date === null || $date === '') {
            return null;
        }
        try {
            return $date instanceof CarbonInterface ? $date->copy() : Carbon::parse($date);
        } catch (\Throwable) {
            return null;
        }
    }

    private static function icu(string $locale): string
    {
        return str_replace('-', '_', $locale);
    }

    private static function carbonLocale(?string $locale): string
    {
        return str_replace('-', '_', self::locale($locale));
    }
}

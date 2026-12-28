<?php

namespace App\Support;

use Carbon\CarbonInterface;

/** A date and time for people, in their language: "January 4, 2027 9:30 AM UTC". */
final class LocalDate
{
    public static function format(CarbonInterface $at, ?string $locale = null): string
    {
        return $at->copy()->utc()->locale(str_replace('-', '_', $locale ?? app()->getLocale()))->isoFormat('LLL').' UTC';
    }

    /** The day alone: "January 4, 2027". */
    public static function day(CarbonInterface $at, ?string $locale = null): string
    {
        return $at->copy()->locale(str_replace('-', '_', $locale ?? app()->getLocale()))->isoFormat('LL');
    }
}

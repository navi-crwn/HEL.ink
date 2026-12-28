<?php

namespace App\Support;

use App\Models\User;
use Carbon\CarbonInterface;

/** A date and time for people, in their language: "January 4, 2027 9:30 AM UTC". */
final class LocalDate
{
    public static function format(CarbonInterface $at, ?string $locale = null): string
    {
        return $at->copy()->utc()->locale(str_replace('-', '_', $locale ?? app()->getLocale()))->isoFormat('LLL').' UTC';
    }

    /** The person's timezone, or the hub's when none or an unknown one is saved. */
    public static function zone(User $user): string
    {
        try {
            return (new \DateTimeZone((string) $user->timezone))->getName();
        } catch (\Throwable) {
            return (string) config('app.timezone');
        }
    }

    /** The day alone: "January 4, 2027". */
    public static function day(CarbonInterface $at, ?string $locale = null): string
    {
        return $at->copy()->locale(str_replace('-', '_', $locale ?? app()->getLocale()))->isoFormat('LL');
    }
}

<?php

namespace App\Support;

use Carbon\CarbonInterval;

/** How long somebody has to wait, in words and in their language: "3 hours", "12 menit". Rounded up to the next minute. */
final class Wait
{
    public static function words(int $seconds): string
    {
        $minutes = max(1, (int) ceil($seconds / 60));
        // Past an hour the minutes no longer matter; round up, so the wait is never longer than what was said.
        $interval = $minutes > 60 ? CarbonInterval::hours((int) ceil($minutes / 60)) : CarbonInterval::minutes($minutes);

        return $interval->locale(str_replace('-', '_', app()->getLocale()))->forHumans();
    }
}

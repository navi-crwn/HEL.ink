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
        return self::knownZone((string) $user->timezone) ?? (string) config('app.timezone');
    }

    /** The moment on the clock of whoever reads the page: a member's own zone, the hub's for a guest. */
    public static function here(?CarbonInterface $at): ?CarbonInterface
    {
        $reader = auth()->user();

        return $at?->copy()->setTimezone($reader ? self::zone($reader) : (string) config('app.timezone'));
    }

    /** Older names that browsers still send, and that PHP on Ubuntu and Debian does not know without the package tzdata-legacy. */
    private const RENAMED_ZONES = [
        'africa/asmera' => 'Africa/Asmara', 'america/buenos_aires' => 'America/Argentina/Buenos_Aires',
        'america/catamarca' => 'America/Argentina/Catamarca', 'america/coral_harbour' => 'America/Atikokan',
        'america/cordoba' => 'America/Argentina/Cordoba', 'america/godthab' => 'America/Nuuk',
        'america/indianapolis' => 'America/Indiana/Indianapolis', 'america/jujuy' => 'America/Argentina/Jujuy',
        'america/louisville' => 'America/Kentucky/Louisville', 'america/mendoza' => 'America/Argentina/Mendoza',
        'asia/calcutta' => 'Asia/Kolkata', 'asia/katmandu' => 'Asia/Kathmandu', 'asia/rangoon' => 'Asia/Yangon',
        'asia/saigon' => 'Asia/Ho_Chi_Minh', 'atlantic/faeroe' => 'Atlantic/Faroe', 'europe/kiev' => 'Europe/Kyiv',
        'pacific/enderbury' => 'Pacific/Kanton', 'pacific/ponape' => 'Pacific/Pohnpei', 'pacific/truk' => 'Pacific/Chuuk',
    ];

    /** The name of a zone as the list of zones writes it, today's name for an older one (Asia/Calcutta), or null. */
    public static function knownZone(string $name): ?string
    {
        $name = self::RENAMED_ZONES[strtolower($name)] ?? $name;
        foreach (\DateTimeZone::listIdentifiers(\DateTimeZone::ALL_WITH_BC) as $zone) {
            if (strcasecmp($zone, $name) === 0) {
                return $zone;
            }
        }

        return null;
    }

    /** Keep the zone of the person's browser, as long as the account has none. A zone the person chose stays. */
    public static function rememberZone(User $user, ?string $zone): void
    {
        if ($zone !== null && self::knownZone((string) $user->timezone) === null) {
            $user->forceFill(['timezone' => $zone])->save();
        }
    }

    /**
     * The zones to choose from, with their distance to UTC today: "Asia/Jakarta (UTC+07:00)".
     *
     * @return array<string, string>
     */
    public static function zones(string $current): array
    {
        $names = \DateTimeZone::listIdentifiers();
        if (! in_array($current, $names, true)) {
            $names[] = $current;
            sort($names);
        }

        return array_combine($names, array_map(fn (string $name) => str_replace('_', ' ', $name).' ('.self::offset($name).')', $names));
    }

    /** "UTC+07:00": how far a zone is from UTC now. */
    public static function offset(string $zone): string
    {
        return 'UTC'.now($zone)->format('P');
    }

    /** The day alone: "January 4, 2027". */
    public static function day(CarbonInterface $at, ?string $locale = null): string
    {
        return $at->copy()->locale(str_replace('-', '_', $locale ?? app()->getLocale()))->isoFormat('LL');
    }
}

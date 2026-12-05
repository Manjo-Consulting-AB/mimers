<?php

namespace App\Actions\Field;

use App\Models\User;
use Carbon\Carbon;
use Throwable;

/**
 * Tolkar en tidpunkt för ett serievärde, se [[ADR-0115 Seriefält]] § 4 och
 * issue 618.
 *
 * **Med tidszon eller `Z` gäller tidpunkten som den står.** Utan tidszon
 * tolkas den i användarens tidszon — samma regel som datum för transaktioner
 * ([[ADR-0114 Format för tal och datum]] § 8). Bara ett datum
 * (`2026-09-30`) blir dagens början, `00:00:00`, i användarens tidszon.
 *
 * **Tidpunkten lagras i UTC med sekunder.** Bråkdelar av en sekund avrundas
 * bort, aldrig uppåt — `recorded_at` bär hela sekunder.
 *
 * Utelämnad `at` ger nu. En oläsbar sträng ger `null`; requesten har redan
 * avvisat den, och den som läser en lista ska inte falla på en trasig
 * markör.
 */
final class FieldPointTime
{
    /**
     * `recorded_at` är en `TIMESTAMP`: på MariaDB går den från
     * `1970-01-01 00:00:01` till `2038-01-19 03:14:07` UTC, och ett värde
     * utanför kastar ett databasfel. sqlite (testsviten) märker inget, så
     * prövningen görs här i stället för att lita på kolumnen.
     */
    public const MIN_TIMESTAMP = 1;

    public const MAX_TIMESTAMP = 2147483647;

    public static function parse(?string $at, User $user): ?Carbon
    {
        if ($at === null || trim($at) === '') {
            return now()->utc()->startOfSecond();
        }

        $raw = trim($at);

        // Ett datum utan tid och utan tidszon är användarens midnatt. En
        // tidszon i strängen — `Z` eller ett teckenförsett offset — gäller
        // som den står.
        $hasTimezone = preg_match('/(Z|[+-]\d{2}:?\d{2})$/i', $raw) === 1;

        try {
            $time = $hasTimezone
                ? Carbon::parse($raw)
                : Carbon::parse($raw, $user->preferredTimezone());
        } catch (Throwable) {
            return null;
        }

        return $time->utc()->startOfSecond();
    }

    /**
     * Samma tolkning för ett filtervärde, eller `null` när inget gavs.
     */
    public static function parseFilter(mixed $at, User $user): ?Carbon
    {
        if (! is_string($at) || trim($at) === '') {
            return null;
        }

        return self::parse($at, $user);
    }

    /**
     * Ryms tidpunkten i `recorded_at`? Framtiden inom intervallet är tillåten
     * — en mätning kan vara inrapporterad i förväg — men årtal utanför
     * kolumnens spann avvisas som ett valideringsfel innan databasen ser dem.
     */
    public static function withinColumnRange(Carbon $time): bool
    {
        $timestamp = $time->utc()->getTimestamp();

        return $timestamp >= self::MIN_TIMESTAMP && $timestamp <= self::MAX_TIMESTAMP;
    }
}

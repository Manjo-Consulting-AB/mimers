<?php

namespace App\Support\Transaction;

use App\Models\User;
use Illuminate\Support\Carbon;

/**
 * Periodens gränser för Finances, båda sidorna — M182 · [[ADR-0131 Finances
 * en valuta och en period]] § En period för hela sidan.
 *
 * `resolve()` gör parametern `range` till `{range, from, to}`. Dagen är
 * användarens (`User::preferredTimezone()`), inte serverns. Finns `from` eller
 * `to` är perioden `custom` och gränserna gäller som de är — en utelämnad
 * gräns är öppen, och datumen vinner över en samtidig `range`. Utan
 * parametrar gäller `12m`. Perioderna slutar i dag.
 */
final class ReportRange
{
    public const MONTH = 'month';

    public const YEAR = 'year';

    public const LAST_12_MONTHS = '12m';

    public const ALL = 'all';

    public const CUSTOM = 'custom';

    /** De värden `range` får ha i en fråga. */
    public const VALUES = [self::MONTH, self::YEAR, self::LAST_12_MONTHS, self::ALL];

    /**
     * @param  array<string, mixed>  $filter  de validerade parametrarna
     * @return array{range: string, from: ?string, to: ?string}
     */
    public static function resolve(array $filter, User $user): array
    {
        $from = self::date($filter['from'] ?? null);
        $to = self::date($filter['to'] ?? null);

        if ($from !== null || $to !== null) {
            return ['range' => self::CUSTOM, 'from' => $from, 'to' => $to];
        }

        $range = $filter['range'] ?? null;
        $range = is_string($range) && in_array($range, self::VALUES, true) ? $range : self::LAST_12_MONTHS;

        $today = Carbon::now($user->preferredTimezone());
        $end = $today->toDateString();

        return match ($range) {
            self::MONTH => ['range' => $range, 'from' => $today->copy()->startOfMonth()->toDateString(), 'to' => $end],
            self::YEAR => ['range' => $range, 'from' => $today->copy()->startOfYear()->toDateString(), 'to' => $end],
            self::ALL => ['range' => $range, 'from' => null, 'to' => null],
            default => ['range' => $range, 'from' => $today->copy()->startOfMonth()->subMonths(11)->toDateString(), 'to' => $end],
        };
    }

    private static function date(mixed $value): ?string
    {
        return is_string($value) && $value !== '' ? $value : null;
    }
}

<?php

namespace App\Support\Plan;

use DateTimeZone;

/**
 * Det enda stället som vet vilka valutor som finns och vilket land de hör till
 * ([[ADR-0141 Priser i kronor och dollar]]). Euro gäller alla länder utan egen
 * rad i `COUNTRIES`.
 */
final class PriceCurrency
{
    public const CURRENCIES = ['EUR', 'SEK', 'USD'];

    public const DEFAULT = 'EUR';

    public const COUNTRIES = ['SEK' => 'SE', 'USD' => 'US'];

    /**
     * Äldre zonnamn som webbläsare kan svara med men som PHP inte listar
     * under landet.
     */
    private const ALIASES = [
        'USD' => ['America/Indianapolis', 'America/Louisville', 'America/Fort_Wayne'],
    ];

    /**
     * Tidszonerna per valuta utom euro.
     *
     * @return array<string, list<string>>
     */
    public static function zones(): array
    {
        $zones = [];

        foreach (self::COUNTRIES as $currency => $country) {
            $zones[$currency] = [
                ...DateTimeZone::listIdentifiers(DateTimeZone::PER_COUNTRY, $country),
                ...(self::ALIASES[$currency] ?? []),
            ];
        }

        return $zones;
    }
}

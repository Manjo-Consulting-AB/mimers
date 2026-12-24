<?php

namespace App\Support\Plan;

use App\Models\Account;
use App\Support\Paddle\PaddleConfig;

/**
 * Får kontot grundarpriset vid köpet? [[ADR-0086 Pro, Pro+ och grundarpris]]
 * § 2 och [[ADR-0139 Betalningen genom Paddle]] § Köpet. Servern avgör, aldrig
 * webbläsaren.
 *
 * Grundarpriset ges när `PADDLE_FOUNDER_UNTIL` är tomt eller inte har passerat
 * (hela slutdagen räknas), eller när kontots `founder_price_until` ligger
 * framåt — de tre månaderna efter ett avslutat grundarabonnemang.
 * `PRICING_SHOW_FOUNDER` styr bara de öppna sidorna och läses inte här.
 */
final class FounderPrice
{
    public static function appliesTo(Account $account): bool
    {
        $until = PaddleConfig::founderUntil();

        if ($until === null || ! now()->greaterThan($until)) {
            return true;
        }

        return $account->founder_price_until !== null && $account->founder_price_until->isFuture();
    }
}

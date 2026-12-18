<?php

namespace App\Support\Versioning;

use App\Models\Account;
use App\Models\Container;

/**
 * Hur många versioner som gäller för ett item just nu — den ENDA
 * formuleringen av regeln ([[ADR-0088 Versionshistorik för items]]
 * Riktning 1 och Tillägg 2026-12-17, issue 411 och 777).
 *
 * Kontot sätter taket, containern kan sänka det eller stänga av det, och
 * planen sätter det högsta taket. Ingenting kopieras: frågan ställs vid
 * varje skrivning mot raderna som de ser ut då. Höjs kontots tak följer
 * containrar utan eget värde med; en container med ett lägre eget värde
 * behåller det; sänks kontot under containerns värde gäller kontots värde
 * utan att containerraden ändras.
 *
 * Planens tak gäller containerns ÄGARKONTO, eftersom ägaren betalar
 * (ADR-0088 Riktning 1). Ett planbyte skriver aldrig om kontots sparade
 * värde: går ett Pro+-konto med 20 ner till Pro gäller 10 direkt, värdet 20
 * ligger kvar och gäller igen om kontot går upp.
 *
 * - `container.versioning_max_versions = NULL` följer kontot.
 * - `0` på endera nivån stänger av: svaret är 0.
 * - Annars gäller det lägsta av kontots värde, planens tak och containerns
 *   värde.
 */
final class VersionLimit
{
    public static function for(Container $container): int
    {
        $account = $container->account;
        $accountLimit = (int) $account->versioning_max_versions;
        $planLimit = self::planCeiling($account);

        if ($accountLimit === 0 || $planLimit === 0) {
            return 0;
        }

        $own = $container->versioning_max_versions;

        if ($own === null) {
            return min($accountLimit, $planLimit);
        }

        $own = (int) $own;

        if ($own === 0) {
            return 0;
        }

        return min($accountLimit, $planLimit, $own);
    }

    /**
     * Planens tak för versionshistoriken på kontot, högst den tekniska
     * gränsen i config. Planens tak är aldrig högre än config, men `min()`
     * här gör garantin en enda formulering för alla som läser taket.
     */
    public static function planCeiling(Account $account): int
    {
        $planLimit = (int) $account->planLimit('versioning_max_versions');

        return min($planLimit, (int) config('konton.versioning.max_versions_limit'));
    }
}

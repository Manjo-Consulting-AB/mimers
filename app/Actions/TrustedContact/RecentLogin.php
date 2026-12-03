<?php

namespace App\Actions\TrustedContact;

use App\Models\SecurityLog;
use App\Models\User;

/**
 * "Nyligen bekräftad inloggning" för säkerhetssidans känsliga ändringar, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Frågan ställs mot säkerhetsloggen och inte mot sessionen.** Varje
 * genomförd inloggning skriver en rad — `auth.login` för lösenord, passkey
 * och API-token, `auth.magic_link` för länken — och raden är redan den enda
 * källan till "när loggade personen in". En tidstämpel i sessionen hade varit
 * en andra sanning om samma händelse, och den hade inte överlevt ett
 * sessionsbyte på samma sätt.
 *
 * **Fönstret är femton minuter.** Det är kort nog att en kapad session inte
 * kan utse en kontakt i tysthet långt efteråt, och långt nog att en användare
 * som loggar in och går rakt till säkerhetssidan inte möts av ett nej. Valet
 * står i PR:ens frågor; ADR:en säger "nyligen" utan att sätta en siffra.
 *
 * Klassen rör ingenting och skriver ingenting — den svarar bara ja eller nej.
 */
final class RecentLogin
{
    /** Hur länge en inloggning räknas som nyligen genomförd, i minuter. */
    public const WINDOW_MINUTES = 15;

    public function confirmed(User $user): bool
    {
        return SecurityLog::query()
            ->where('user_id', $user->getKey())
            ->whereIn('action', [SecurityLog::ACTION_LOGIN, SecurityLog::ACTION_MAGIC_LINK])
            ->where('created_at', '>=', now()->subMinutes(self::WINDOW_MINUTES))
            ->exists();
    }
}

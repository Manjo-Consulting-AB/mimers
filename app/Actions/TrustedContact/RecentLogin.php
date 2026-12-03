<?php

namespace App\Actions\TrustedContact;

use Illuminate\Http\Request;

/**
 * "Nyligen bekräftad inloggning" för säkerhetssidans känsliga ändringar, se
 * [[ADR-0112 Konto efter dödsfall]] § 2 (issue 588).
 *
 * **Frågan ställs mot sessionen och inte mot säkerhetsloggen.** Varje
 * genomförd webbinloggning skriver en stämpel i sessionen genom
 * App\Listeners\RecordSessionLogin, och det är den session som gör ändringen
 * som måste bära beviset. En rad i `security_log` säger att *någon* loggade in
 * med kontot — också en annan enhet — och duger därför inte som svar på
 * frågan som skyddar mot "en kapad session som utser en kontakt" (§ 10).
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
    /** Sessionsnyckeln som App\Listeners\RecordSessionLogin skriver. */
    public const SESSION_KEY = 'auth.login_at';

    /** Hur länge en inloggning räknas som nyligen genomförd, i minuter. */
    public const WINDOW_MINUTES = 15;

    public function confirmed(Request $request): bool
    {
        $stamp = $request->session()->get(self::SESSION_KEY);

        if (! is_numeric($stamp)) {
            return false;
        }

        return (int) $stamp >= now()->subMinutes(self::WINDOW_MINUTES)->getTimestamp();
    }
}

<?php

namespace App\Listeners;

use App\Actions\TrustedContact\RecentLogin;
use Illuminate\Auth\Events\Login;
use Illuminate\Support\Facades\Auth;

/**
 * Stämplar sessionen vid en genomförd webbinloggning, se [[ADR-0112 Konto
 * efter dödsfall]] § 2 (issue 588).
 *
 * **Stämpeln hör till sessionen, inte till kontot.** Den skrivs här och läses
 * av App\Actions\TrustedContact\RecentLogin när säkerhetssidan tar emot en
 * känslig ändring. Det är samma session som apterar kontakten som måste bära
 * beviset för inloggningen — en rad i `security_log` från en annan enhet
 * duger inte.
 *
 * **Alla tre webbinloggningarna går genom `Auth::guard('web')->login()** —
 * lösenord (inklusive TOTP-steget), passkey och magisk länk — så de får
 * stämpeln utan att någon kontroll ändras. Sessionsnyttjandet bevaras av
 * `session()->regenerate()` som inloggningen gör efteråt.
 *
 * **Remember-me räknas inte.** En session som återuppstått ur en
 * remember-me-kaka bevisar ingenting i den här begäran: ingen har skrivit
 * lösenord, kod eller passkey. API-token och Sanctum går inte via
 * web-guarden och öppnar därför aldrig fönstret.
 */
final class RecordSessionLogin
{
    public function handle(Login $event): void
    {
        if ($event->guard !== 'web') {
            return;
        }

        if (Auth::guard('web')->viaRemember()) {
            return;
        }

        session()->put(RecentLogin::SESSION_KEY, now()->getTimestamp());
    }
}

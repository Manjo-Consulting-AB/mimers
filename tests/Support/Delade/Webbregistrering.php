<?php

// rott-pa-basen: ny delad hjälpare utan testfall (M190, #2780), inget att pröva mot basen.

use App\Models\PendingRegistration;
use Illuminate\Support\Facades\Hash;

use function Pest\Laravel\post;

/*
 * Webbens registrering skapar ingen användare förrän adressen är bekräftad
 * ([[ADR-0137 Vägen in]] § 2). Prov som registrerar genom webben och vill ha en
 * användare bekräftar med den här hjälparen.
 */

/**
 * Bekräftar sessionens senaste rad med koden. Koden ligger bara hashad i raden,
 * så hjälparen byter hashen mot en känd kod först; flödet efter det är det
 * riktiga. `$loggaUt` släpper den nya inloggningen, så att nästa begäran i
 * provet är en gästs.
 */
function bekraftaWebbregistrering(bool $loggaUt = true): void
{
    $rad = PendingRegistration::query()->latest('id')->firstOrFail();
    $rad->forceFill(['code_hash' => Hash::make('123456')])->save();

    post('/register/confirm', ['code' => '123456'])->assertRedirect();

    if ($loggaUt) {
        auth()->guard('web')->logout();
    }
}

<?php

namespace App\Http\Controllers;

use App\Actions\Usage\CountFeatureUse;
use App\Models\DismissedTip;
use App\Support\Tips;
use App\Support\Usage\Features;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Kortets kryss och vägen tillbaka — M130 · issue #2124,
 * [[ADR-0118 Kom igång-centret]] § 9, som ersätter informationsytan från
 * issue 128.
 *
 * **Två skrivningar och ingen sida.** `store()` döljer kortet på dashboarden
 * (`POST /tips/{key}/dismiss`) och `destroy()` visar det igen
 * (`DELETE /tips/{key}/dismiss`). Sidan `/getting-started` har en knapp för
 * vartdera hållet, och dashboarden ritar kortet ur samma rad. En egen sida
 * för ett kort hade varit en andra väg till samma skrivning.
 *
 * **Nyckeln prövas mot listan, och en okänd ger 404.** `App\Support\Tips` är
 * den enda som vet vilka nycklar som finns, så grinden är `Tips::knows()` och
 * ingenting annat — ingen FormRequest, ingen validering mot en tabell. En
 * nyckel utanför listan ska inte bli en rad i `dismissed_tip`: en sådan rad
 * hade varit ett svar på ett kort som inte finns.
 *
 * **Skrivningen är idempotent.** Att dölja kortet två gånger ger ingen andra
 * rad — det unika paret `(user_id, tip_key)` är garanten — och det är inte ett
 * fel. Ett dubbelklick möter indexet i stället för att svara 500. Att visa
 * kortet igen när det redan syns tar bort noll rader och är av samma skäl
 * inget fel. Samma form och samma skäl som App\Http\Controllers\
 * FavoriteController.
 *
 * **Användaren är den inloggade och aldrig kroppen.** `user_id` kommer ur
 * sessionen och `tip_key` ur ruttens nyckel eller ur `Tips` — båda sätts
 * explicit, aldrig via massildelning (`DismissedTip` har dem utanför
 * `#[Fillable]`).
 *
 * **Kortets två riktningar räknas anonymt** ([[ADR-0118 Kom
 * igång-centret]] § 10): döljningen och återvisningen, bara för
 * `getting_started`. Mätningen är en bisak som aldrig får fälla skrivningen.
 *
 * **Ingen flash-kod.** Kortet är sitt eget kvitto: det försvinner, eller
 * kommer tillbaka, och en ruta som sade *kortet är dolt* hade varit en andra
 * bekräftelse på samma sak. Rutterna ligger bakom `auth`, som resten av
 * webben — en utloggad besökare når dem aldrig.
 */
class DismissedTipController extends Controller
{
    /**
     * POST /tips/{key}/dismiss — dölj kortet, 302 tillbaka till sidan
     * krysset står på.
     *
     * `back()` och inte en omdirigering till en fast rutt: krysset står på
     * dashboarden och knappen *Hide from the dashboard* på
     * `/getting-started`, och en fast adress hade skickat den ena ytan till
     * den andra.
     */
    public function store(Request $request, string $key): RedirectResponse
    {
        abort_unless(app(Tips::class)->knows($key), 404);

        $tip = new DismissedTip;
        $tip->tip_key = $key;

        try {
            $request->user()->dismissedTips()->save($tip);
        } catch (UniqueConstraintViolationException) {
            // Redan dold — ingen andra rad, och inget fel att visa.
        }

        // Bara kom igång-kortet har en mätpunkt (§ 10 i [[ADR-0118
        // Kom igång-centret]]); en annan nyckel räknar ingenting.
        if ($key === 'getting_started') {
            app(CountFeatureUse::class)->handle(Features::GETTING_STARTED_DISMISS, $request->user());
        }

        return back();
    }

    /**
     * DELETE /tips/{key}/dismiss — visa kortet igen, 302 tillbaka.
     *
     * Raden tas bort och ingenting annat: nästa besök räknar om läget ur
     * datan, så kortet står där det ska utan en sparad flagga.
     */
    public function destroy(Request $request, string $key): RedirectResponse
    {
        abort_unless(app(Tips::class)->knows($key), 404);

        $request->user()->dismissedTips()->where('tip_key', $key)->delete();

        if ($key === 'getting_started') {
            app(CountFeatureUse::class)->handle(Features::GETTING_STARTED_REOPEN, $request->user());
        }

        return back();
    }
}

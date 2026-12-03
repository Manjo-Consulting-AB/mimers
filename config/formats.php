<?php

/*
 * Formaten för tal och datum, se [[ADR-0114 Format för tal och datum]] § 3
 * och [[Konton och åtkomst]] § user (`format_locale`).
 *
 * **Ordningen är betydelsefull.** Webben tar det första formatet med samma
 * språk när webbläsaren bara ger ett språk (`sv` blir `sv-SE`, `en` blir
 * `en-US`) — se ADR:en § 2. Lägg därför inte till eller flytta ett format
 * utan att räkna på vad en webbläsare med bara språkdelen får.
 *
 * Ett värde i `user.format_locale` är en BCP 47-tagg med region ur den här
 * listan. `NULL` betyder "följ webbläsaren" och valideras i
 * App\Http\Requests\Settings\UpdateProfileRequest.
 */
return [
    'locales' => [
        'en-US',
        'en-GB',
        'sv-SE',
        'nb-NO',
        'da-DK',
        'fi-FI',
        'de-DE',
        'nl-NL',
        'fr-FR',
        'es-ES',
    ],
];

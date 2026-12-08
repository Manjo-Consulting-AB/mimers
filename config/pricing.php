<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Grundarpriset
    |--------------------------------------------------------------------------
    |
    | True visar grundarpriset bredvid listpriset på `/pricing` och startsidan,
    | ur raderna `pro_founder` och `pro_plus_founder` i tabellen `plan`. False
    | visar bara listpriserna. Se [[ADR-0119 Startsidan och prissidan]] § 8 och
    | [[ADR-0086 Pro, Pro+ och grundarpris]] § 2.
    |
    | Sätts i shared/.env. Förvalet är true: grundarpriset gäller till och med
    | de första tolv månaderna efter att betalningen öppnat.
    |
    */

    'show_founder_price' => env('PRICING_SHOW_FOUNDER', true),

    /*
    |--------------------------------------------------------------------------
    | Startsidan och prissidan bakom en flagga
    |--------------------------------------------------------------------------
    |
    | True visar startsidan på `/` och prissidan på `/pricing`. False låter `/`
    | bete sig som före M131 — en gäst skickas till `/login`, en inloggad till
    | dashboarden — och `/pricing` svarar 404. Se [[ADR-0119 Startsidan och
    | prissidan]] § 11.
    |
    | Sätts i shared/.env. Förvalet är false, så en miljö som glömmer nyckeln
    | visar inte sidorna. Staging sätter den till true medan produktionen
    | lämnas orörd tills designen är klar.
    |
    */

    'landing_enabled' => env('LANDING_ENABLED', false),

];

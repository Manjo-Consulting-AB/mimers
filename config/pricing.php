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
    | Sätts i shared/.env. Förvalet är true: grundarpriset gäller under open
    | beta enligt [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2027-01-01.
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

    /*
    |--------------------------------------------------------------------------
    | Startsidan och prissidan på svenska
    |--------------------------------------------------------------------------
    |
    | True visar `/sv` och `/sv/pricing`, länken mellan språken och svenska för
    | en gäst som valt den. Kräver att `landing_enabled` också är true. False
    | gör de två adresserna till 404. Se [[ADR-0133 Svenska som andra språk]]
    | § Tillägg 2026-12-26.
    |
    | Sätts i shared/.env. Förvalet är false; produktionen slår på den först när
    | Paddle har granskat domänen.
    |
    */

    'landing_swedish' => env('LANDING_SWEDISH', false),

];

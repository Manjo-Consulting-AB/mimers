<?php

// rott-pa-basen: issue 2970, provet är flyttat oförändrat ur RabattprisTest.php och är grönt på basen.

/*
 * Issue #2959 (M195) · Provet mot [[ADR-0141 Priser i kronor och dollar]].
 * Ligger för sig: en ren dokumentationsändring kör varje fil som läser valvet,
 * utan `npm ci`, och RabattprisTest.php har prov som startar node.
 */

it('har tillägget om plansidans valuta i ADR-0141, ordagrant', function () {
    $adr = (string) file_get_contents(base_path('docs/ADR/ADR-0141 Priser i kronor och dollar.md'));

    expect($adr)->toContain(implode("\n\n", [
        '## Tillägg 2026-12-30, valutan på plansidan',
        'Tony 2026-12-30: valutan går inte att välja på plansidan. Besökaren skulle leta efter det lägsta priset, och Paddle bestämmer ändå valutan vid köpet.',
        'Plansidan frågar därför Paddle (`Paddle.PricePreview`) vilken valuta som gäller, och visar bara den. Paddle utgår från IP-adressen, som alltså skickas dit när någon som kan köpa öppnar plansidan. Det står i integritetspolicyn. Svarar inte Paddle används tidszonen.',
        'Tillägget ersätter punkt 4 och 5 under *Utformat av Claude* för plansidan. Startsidan och prissidan följer dem som förut: där går valutan att byta, och ingen IP-adress skickas.',
    ]));
});

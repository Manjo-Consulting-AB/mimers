<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2203 · Notispanelen överst på sidan, se den rapporterade buggen
 * 2026-12-08.
 *
 * **Felet.** `NotificationPanel` är `absolute z-10`, och kartans nodlager i
 * `ItemMap` är `relative z-10`. Sidhuvudet i `AppLayout` skapade inget eget
 * staplingslager, så panelen och kartan låg i samma lager — och kartan, som
 * kommer senare i DOM:en, vann. Panelen hamnade under innehållet och dess text
 * doldes. Samma fel kunde drabba de andra popoverna i sidhuvudet, som
 * lagringspanelen och sökfältets förslag, mot `z-10`-element i innehållet.
 *
 * **Rättelsen.** Sidhuvudet — både skrivbordets och mobilens — bär
 * `relative z-30` först i klasslistan och blir därmed ett eget staplingslager
 * över innehållet. `z-30` ligger under det som redan är `z-50`: kartans
 * fullskärmsläge, förhandsvisningen och dialogerna, som fortfarande ska ligga
 * över sidhuvudet. Ingenting ändras i popoverkomponenterna själva; felet rättas
 * en gång, i sidhuvudet.
 *
 * **Det här är ett källkodsprov.** Skalet ritas i klienten, och en svarskropp i
 * en testsvit bär bara rotvyn — att panelen faktiskt hamnar över kartan i en
 * webbläsare är handprovat med Playwright och redovisas i PR:en. Provet här
 * bevisar formen på källkoden: att båda `<header>` börjar med `relative z-30`
 * och att klasserna i övrigt står kvar oförändrade och i samma ordning.
 * Ordningen är inte kosmetisk: `MobilskalTest` letar efter delsträngen
 * `bg-shell text-white md:hidden`, och den ska fortsätta stå orörd.
 *
 * Kommentarer rensas bort före kontrollen, som i MobilskalTest och de andra
 * källkodsproven: en regel som letar efter `relative z-30` ska inte kunna nöjas
 * av en mening i ett docblock.
 *
 * Hjälparna har prefixet `sidhuvud` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * En fil under resources/js, med kommentarer borta. Samma tre slag som
 * GenomgangTest, MobilskalTest och SidopanelTest rensar.
 */
function sidhuvudKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));

    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: båda `<header>` i `AppLayout.vue` börjar med `relative z-30` och
 * har i övrigt samma klasser som i dag.
 *
 * Provet läser varje `<header>`-tagg ur källan och prövar klasslistans början
 * och hela listan. En header som tappar lagret faller, och en som får lagret
 * på fel plats — efter `hidden`, alltså — faller också: `MobilskalTest` letar
 * efter mobilens klasssträng som en delsträng, och den ska stå kvar orörd.
 */
it('lägger båda sidhuvudena i ett eget staplingslager över innehållet', function () {
    $layout = sidhuvudKod('layouts/AppLayout.vue');

    preg_match_all('#<header\b[^>]*>#s', $layout, $huvuden);

    expect($huvuden[0])->toHaveCount(2);

    foreach ($huvuden[0] as $huvud) {
        preg_match('#\bclass="([^"]*)"#', $huvud, $klass);

        $klasser = $klass[1] ?? '';

        expect($klasser)->toMatch('/^relative z-30 /');
    }

    // Skrivbordets rad och mobilens, med resten av klasserna oförändrade och i
    // samma ordning som före rättelsen.
    expect($huvuden[0][0])->toContain('class="relative z-30 hidden border-b border-slate-200 bg-white md:block print:hidden"')
        ->and($huvuden[0][1])->toContain('class="relative z-30 bg-shell text-white md:hidden"');
});

/*
 * Klart när: lagret ligger under det som redan är `z-50` — kartans
 * fullskärmsläge, förhandsvisningen och dialogerna ska fortfarande ligga över
 * sidhuvudet.
 *
 * Provet prövar taket i båda ändarna: skalet bär `z-30` och inget högre, och de
 * tre ytor som ska ligga över sidhuvudet bär fortfarande `z-50`. Ett sidhuvud
 * som höjs till `z-50` eller mer hade lagt sig över helskärmen och dialogen,
 * vilket är precis vad beslutet förbjuder.
 */
it('håller sidhuvudets lager under fullskärmen, förhandsvisningen och dialogerna', function () {
    expect(sidhuvudKod('layouts/AppLayout.vue'))->toContain('relative z-30');

    // Ingen yta i skalet bär ett lager på eller över `z-50`.
    expect(sidhuvudKod('layouts/AppLayout.vue'))->not->toMatch('/\bz-(?:[5-9]\d|[1-9]\d{2,})\b/');

    // Taket: ytorna som ska ligga över sidhuvudet har kvar sitt lager.
    foreach (['components/ItemMapFullscreen.vue', 'components/ItemPreview.vue', 'components/ItemPreviewSheet.vue'] as $sokvag) {
        expect(sidhuvudKod($sokvag))->toContain('z-50');
    }
});

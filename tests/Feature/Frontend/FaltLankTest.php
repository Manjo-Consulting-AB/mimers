<?php

/*
 * M96 · Länkar i fälten, se [[ADR-0089 Egna fält på items]] § Tillägg
 * 2026-11-26. Ren funktion i node mot fieldPresentation.js, resten som källkod.
 * Hjälparna har prefixet `faltLank`.
 */

function faltLankNode(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/fields/fieldPresentation.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

it('delar texten i text och länkar', function () {
    $ut = faltLankNode("console.log(JSON.stringify(m.linkSegments('se https://a.se och www.b.se.')));");

    expect(json_decode($ut, true))->toBe([
        ['text' => 'se '],
        ['text' => 'https://a.se', 'href' => 'https://a.se'],
        ['text' => ' och '],
        ['text' => 'www.b.se', 'href' => 'https://www.b.se'],
        ['text' => '.'],
    ]);
});

it('behåller ) bara när adressen har en (', function () {
    $ut = faltLankNode("console.log(JSON.stringify([m.linkSegments('(https://a.se)'), m.linkSegments('https://a.se/x_(y)')]));");

    expect(json_decode($ut, true))->toBe([
        [['text' => '('], ['text' => 'https://a.se', 'href' => 'https://a.se'], ['text' => ')']],
        [['text' => 'https://a.se/x_(y)', 'href' => 'https://a.se/x_(y)']],
    ]);
});

it('gör aldrig javascript:, data: eller ftp: till länkar', function () {
    $ut = faltLankNode("console.log(JSON.stringify(['javascript:alert(1)', 'data:text/html,x', 'ftp://a.se'].map((v) => m.linkSegments(v))));");

    foreach (json_decode($ut, true) as $segment) {
        expect($segment)->toHaveCount(1);
        expect($segment[0])->not->toHaveKey('href');
    }
});

/*
 * Klart när: ett eget textfält har ingen karta än (issue 649). En klistrad
 * adress på appens egen värd som pekar på ett item var klickbar före M134 och
 * ska förbli det — användaren ser ingen ändring.
 */
it('håller en klistrad itemadress klickbar utan karta', function () {
    $adress = 'https://mimers.test/containers/01JABCDEFGHJKLMNPQRSTUVWX0/items/01JABCDEFGHJKLMNPQRSTUVWXY';

    $ut = faltLankNode(
        'globalThis.location = { origin: "https://mimers.test" };'
        .'console.log(JSON.stringify(m.linkSegments('.json_encode($adress).')));',
    );

    expect(json_decode($ut, true))->toBe([
        ['text' => $adress, 'href' => $adress],
    ]);
});

/*
 * En itemlänks LÄNKTEXT är inte en klistrad adress. Utan kartan blir
 * `[www.exempel.se](item:…)` ett `missing`-segment, men det ska bara bli
 * länktexten — annars ritades den som en extern länk till www.exempel.se.
 */
it('skiljer en itemlänks länktext från en klistrad adress', function () {
    $ut = faltLankNode(
        "console.log(JSON.stringify(['[www.exempel.se](item:01JABCDEFGHJKLMNPQRSTUVWXY)', '[https://exempel.se](item:01JABCDEFGHJKLMNPQRSTUVWXY)'].map((v) => m.linkSegments(v))));",
    );

    expect(json_decode($ut, true))->toBe([
        [['text' => 'www.exempel.se']],
        [['text' => 'https://exempel.se']],
    ]);
});

/*
 * Ett ord som börjar med `/containers/` utan att vara ett items sökväg får inte
 * förbrukas helt: adressen inuti det länkades före M134.
 */
// vakt: beteendet fanns före M134 och ska stå kvar.
it('länkar en adress inuti ett ord som börjar med /containers/', function () {
    $ut = faltLankNode("console.log(JSON.stringify(['/containers/x:https://a.se', '/containers/x,www.a.se'].map((v) => m.linkSegments(v))));");

    expect(json_decode($ut, true))->toBe([
        [['text' => '/containers/x:'], ['text' => 'https://a.se', 'href' => 'https://a.se']],
        [['text' => '/containers/x,'], ['text' => 'www.a.se', 'href' => 'https://www.a.se']],
    ]);
});

it('ger länkar bara för textfält', function () {
    $item = json_encode(['fields' => [
        ['id' => 'a', 'label' => 'Url', 'type' => 'text', 'value' => 'https://a.se'],
        ['id' => 'z', 'label' => 'T', 'type' => 'text', 'value' => 'ingen adress'],
        ['id' => 'b', 'label' => 'N', 'type' => 'number', 'value' => '5'],
        ['id' => 'c', 'label' => 'D', 'type' => 'date', 'value' => '2026-01-02'],
    ]]);
    $ut = faltLankNode('console.log(JSON.stringify(m.customFieldRows('.$item.", 'en').map((r) => 'segments' in r)));");

    expect(json_decode($ut, true))->toBe([true, false, false, false]);
});

/*
 * Rutnätet ritar länken med `LinkedText.vue` sedan issue 648: adresser i ny
 * flik, itemlänkar i samma flik och en otillgänglig itemlänk struken — utan
 * `v-html`. Komponenten äger formen; rutnätet säger bara till.
 */
it('ritar länken i rutnätet med LinkedText utan v-html', function () {
    $koda = function (string $fil): string {
        $kod = (string) file_get_contents(resource_path("js/components/{$fil}"));
        $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);

        return (string) preg_replace('#<!--.*?-->#s', '', $kod);
    };

    $vy = $koda('ItemFieldGrid.vue');
    $lankad = $koda('LinkedText.vue');

    expect($vy)->toContain("import LinkedText from './LinkedText.vue'")
        ->and($vy)->toContain('<LinkedText')
        ->and($vy)->toContain(':text="field.value"')
        ->and($vy)->toContain(':links="field.links"')
        ->and($vy)->not->toContain('v-html')
        ->and($lankad)->toContain('target="_blank"')
        ->and($lankad)->toContain('rel="noopener noreferrer nofollow"')
        ->and($lankad)->not->toContain('v-html');
});

/*
 * Klart när: adresser beter sig som i dag, med accentfärg och understrykning,
 * och en lång adress bryts ([[ADR-0089 Egna fält på items]] § Tillägg
 * 2026-11-26). Rutnätet ritade förut `<a class="field-link">`; sedan issue 648
 * ritar `LinkedText.vue` länken, och stilen sätts därför på komponentens
 * `<a>`-element — både i itemets vy och i förhandsvisningen.
 */
it('ger fältets länkar synlig länkstil i vyn och förhandsvisningen', function () {
    $koda = function (string $fil): string {
        $kod = (string) file_get_contents(resource_path("js/components/{$fil}"));
        $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);

        return (string) preg_replace('#<!--.*?-->#s', '', $kod);
    };

    foreach (['ItemFieldGrid.vue', 'ItemPreview.vue'] as $fil) {
        $yta = $koda($fil);

        expect($yta)->toContain('[&_a]:text-accent')
            ->and($yta)->toContain('[&_a]:underline')
            ->and($yta)->toContain('[&_a]:[overflow-wrap:anywhere]')
            ->and($yta)->toContain('[&_a]:break-all');
    }
});

/*
 * Klart när: rutan inte stjäl Tab från noderna utanför det interaktiva läget
 * ([[ADR-0110 Kartans förhandsvisning]] § 13). Ett textfälts länkar ritas av
 * `LinkedText.vue`, som inte tar en `tabindex`-prop, så `ItemPreview.vue`
 * sätter den på fältlänkarna efter varje ritning.
 */
it('håller fältlänkarna utanför tabbordningen när rutan inte är interaktiv', function () {
    $forhandsvisning = (string) file_get_contents(resource_path('js/components/ItemPreview.vue'));
    $forhandsvisning = (string) preg_replace('#/\*.*?\*/#s', '', $forhandsvisning);

    expect($forhandsvisning)->toContain('[data-item-preview-fields] a')
        ->and($forhandsvisning)->toContain("setAttribute('tabindex', '-1')")
        ->and($forhandsvisning)->toContain("removeAttribute('tabindex')")
        ->and($forhandsvisning)->toContain('syncFieldLinkTabindex')
        ->and($forhandsvisning)->toContain('props.interactive');
});

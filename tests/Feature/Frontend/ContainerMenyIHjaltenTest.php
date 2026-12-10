<?php

use Illuminate\Support\Facades\File;

/*
 * M142 · issue #2243 · containerns meny i hjälten, se
 * [[ADR-0050 Desktopdesignen]] § Uppföljning 2026-12-09,
 * resources/js/components/ContainerHeroNav.vue,
 * resources/js/components/activeTab.js,
 * resources/js/components/ContainerHero.vue,
 * resources/js/layouts/ContainerLayout.vue och
 * resources/js/pages/Containers/Items/Schedules/Create.vue.
 *
 * **Källkodsprov som grannfilerna.** Menyn ritas i webbläsaren och går inte att
 * rendera här; det som går att pröva på serversidan är formen — att regeln för
 * den aktiva fliken bor i ett ställe, att menyn är en `<nav>` med länkar och
 * `aria-current` i stället för en tablist, att förstoringsglaset står sist med
 * namnet ur `lang/`, att hjälten ritar menyn efter lagringskortet, att
 * flikraden döljs över `md:` och att sidan för nytt schema får den låga
 * hjälten.
 *
 * Kommentarer rensas bort före varje kontroll, som i grannfilerna: docblocken
 * är svenska med flit (AGENTS.md § Språk i koden), och en regel som letar
 * efter `role="tab"` ska inte kunna nöjas av en mening i en kommentar.
 *
 * Hjälparna har prefixet `containermeny` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta. Samma tre slag som GenomgangTest rensar.
 */
function containermenyUtanKommentarer(string $kod): string
{
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** En fil under resources/js, med kommentarer borta. */
function containermenyKod(string $sokvag): string
{
    return containermenyUtanKommentarer(File::get(resource_path("js/{$sokvag}")));
}

/** Mallen i en .vue-fil, med kommentarer borta. */
function containermenyMall(string $kod): string
{
    preg_match('#<template>(.*)</template>#s', $kod, $träffar);

    return $träffar[1] ?? '';
}

/**
 * Varje öppningstag av en sort, som rå markup — samma form som i FlikradTest
 * och ContainerhjalteTest. Attributvärdena matchas med citattecken runt om, så
 * ett `>` eller en apostrof inuti ett värde inte avslutar taggen i förtid.
 *
 * @return array<int, string>
 */
function containermenyTaggar(string $kod, string $tag): array
{
    preg_match_all(
        '/<'.$tag.'\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)>/s',
        $kod,
        $träffar,
    );

    return $träffar[0];
}

/*
 * Klart när: regeln för den aktiva fliken finns på ett ställe.
 *
 * `activeTab.js` exporterar `activeTabKey(tabs, url)`, och både flikraden och
 * hjältens meny importerar den. `UiTabs` har ingen egen kopia — `split('?')`
 * och `URLSearchParams` flyttade med regeln.
 */
it('läser den aktiva fliken ur activeTab.js i både flikraden och hjältens meny', function () {
    $regel = containermenyKod('components/activeTab.js');

    expect($regel)->toContain('export function activeTabKey')
        ->and($regel)->toContain("split('?')")
        ->and($regel)->toContain('URLSearchParams');

    $flikrad = containermenyKod('components/UiTabs.vue');

    expect($flikrad)->toContain("import { activeTabKey } from './activeTab.js'")
        ->and($flikrad)->toContain('activeTabKey(props.tabs, page.url)')
        ->and($flikrad)->not->toContain("split('?')");

    $meny = containermenyKod('components/ContainerHeroNav.vue');

    expect($meny)->toContain("import { activeTabKey } from './activeTab.js'")
        ->and($meny)->toMatch(
            '/const activeKey = computed\(\(\) => activeTabKey\(props\.tabs, page\.url\)\)/',
        );
});

/*
 * Klart när: menyen är en `<nav>` med en `<Link>` och en `<UiIcon>` per flik,
 * och den aktiva bär `aria-current="page"`.
 *
 * Den är navigering och inte flikar: ingen `tablist`, ingen `role="tab"`, ingen
 * `aria-selected` och ingen piltangentnavigering — `Tab` går genom länkarna i
 * ordning.
 */
it('ritar hjältens meny som en nav med länkar och aria-current', function () {
    $meny = containermenyKod('components/ContainerHeroNav.vue');
    $mall = containermenyMall($meny);

    expect($mall)->toMatch('#<nav\b[^>]*:aria-label="label"#s')
        ->and($mall)->toContain(":aria-current=\"isActive(tab) ? 'page' : null\"")
        ->and($mall)->toMatch('#<Link\b[^>]*>\s*<UiIcon\b[^>]*:name="tab\.icon"#s')
        ->and($mall)->toContain('{{ tab.label }}');

    expect($meny)->not->toContain('role="tab"')
        ->and($meny)->not->toContain('tablist')
        ->and($meny)->not->toContain('aria-selected');

    // Den aktiva markeringen och `aria-current` frågar samma sak.
    expect($meny)->toMatch('/const isActive = \(tab\) =>/');
});

/*
 * Klart när: förstoringsglaset står sist, med `UiIcon name="search"`, namnet
 * ur `container.search_in_container` och utan `aria-current`.
 *
 * Det ersätter länken *Search in this container*, har ingen synlig text och
 * förhämtas inte: `/search` är en tung sida och ett mål vid sidan av
 * containern.
 */
it('ställer förstoringsglaset sist, med namnet ur lang och utan aria-current', function () {
    $mall = containermenyMall(containermenyKod('components/ContainerHeroNav.vue'));

    preg_match_all('#<li\b.*?</li>#s', $mall, $träffar);

    $sista = end($träffar[0]) ?: '';

    expect($sista)->toContain(':href="searchHref"')
        ->and($sista)->toMatch('#<UiIcon\b[^>]*name="search"#s')
        ->and($sista)->toContain('min-h-11')
        ->and($sista)->toContain(":aria-label=\"t('container.search_in_container')\"")
        ->and($sista)->toContain(":title=\"t('container.search_in_container')\"")
        ->and($sista)->not->toContain('aria-current')
        ->and($sista)->not->toContain('prefetch');

    $en = require lang_path('en/ui.php');

    expect($en['container']['search_in_container'] ?? null)->toBe('Search in this container');
});

/*
 * Klart när: hjälten ritar menyn efter lagringskortet i samma rad.
 *
 * Raden ritas när `counts` **eller** `tabs` finns — menyen hör till hjälten
 * även utan tal — och menyn står sist, efter `HeroStorage`. Textspalten har
 * ingen sök-länk längre; den ersattes av förstoringsglaset.
 */
it('ritar hjältens meny efter lagringskortet i samma rad', function () {
    $hjalte = containermenyKod('components/ContainerHero.vue');

    expect($hjalte)->toMatch('#<div\b[^>]*v-if="counts \|\| tabs"[^>]*>#s');

    expect(strpos($hjalte, '<HeroStorage'))->not->toBeFalse()
        ->and(strpos($hjalte, '<ContainerHeroNav'))->not->toBeFalse();

    expect(strpos($hjalte, '<HeroStorage'))->toBeLessThan(strpos($hjalte, '<ContainerHeroNav'));

    $tagg = containermenyTaggar($hjalte, 'ContainerHeroNav')[0] ?? '';

    expect($tagg)->toContain('v-if="tabs"')
        ->and($tagg)->toContain(':tabs="tabs"')
        ->and($tagg)->toContain(':label="container.name"')
        ->and($tagg)->toContain(':search-href="`/search?container[]=${container.ulid}`"');

    // Ingen sök-länk kvar i textspalten.
    expect($hjalte)->not->toContain("t('container.search_in_container')");

    // Menyn får flikarna som en valfri propp.
    expect($hjalte)->toContain('tabs: { type: Array, default: null }');
});

/*
 * Klart när: skalet skickar flikar med ikoner, döljer flikraden över `md:` och
 * lämnar inställningsraden direkt efter den.
 *
 * `UiTabs` bryr sig inte om ikonfältet; det läses bara av hjältens meny.
 * Flikraden står kvar under `md:`, där ingen hjälte ritas, och raden
 * *Inställningar* står kvar direkt efter den.
 */
it('skickar flikarna, ikonerna och den dolda flikraden till hjälten', function () {
    $skal = containermenyKod('layouts/ContainerLayout.vue');

    $hjalte = containermenyTaggar($skal, 'ContainerHero')[0] ?? '';

    expect($hjalte)->toContain(':tabs="tabs"')
        ->and($skal)->toContain('icon: TAB_ICONS[tab.key]');

    foreach ([
        'overview' => 'overview',
        'items' => 'item',
        'documents' => 'documents',
        'tasks' => 'tasks',
        'costs' => 'cost',
        'history' => 'history',
        'settings' => 'settings',
    ] as $nyckel => $ikon) {
        expect($skal)->toContain("{$nyckel}: '{$ikon}'");
    }

    $flikrad = containermenyTaggar($skal, 'UiTabs')[0] ?? '';

    expect($flikrad)->toContain(":class=\"hero ? 'md:hidden' : null\"")
        ->and($flikrad)->toContain('prefetch-on-mount');

    // Inställningsraden ligger direkt efter flikraden, utanför den.
    expect($skal)->toMatch('#<UiTabs\b[^>]*/>\s*<Link\b#s');
});

/*
 * Klart när: sidan för nytt schema får den låga hjälten, som sidan där ett
 * schema ändras redan har (ADR-0050 § Uppföljning 2026-12-09 § 5).
 */
it('ger sidan för nytt schema samma låga hjälte som redigeringen', function () {
    foreach ([
        'pages/Containers/Items/Schedules/Create.vue',
        'pages/Containers/Items/Schedules/Edit.vue',
    ] as $sida) {
        expect(containermenyKod($sida))
            ->toContain("[ContainerLayout, { hero: 'compact', container: props.container }]");
    }
});

/*
 * Klart när: `<nav>` bär `flex`, `<ul>` bär `min-w-0`, `flex-1` och
 * `overflow-x-auto`, och varje `<li>` bär `flex`.
 *
 * Radens `items-stretch` i `ContainerHero.vue` sträcker `<nav>`, men ett block
 * sträcker inte sina barn. Med `<nav>` som flexbehållare sträcks `<ul>`, varje
 * `<li>` och varje länk med, så länkarna fyller glasets höjd. `min-w-0` på
 * `<ul>` gör att `overflow-x-auto` fortfarande kan verka när menyn inte får
 * plats.
 */
it('låter menyn fylla glasets höjd genom att göra nav till en flexbehållare', function () {
    $mall = containermenyMall(containermenyKod('components/ContainerHeroNav.vue'));

    $nav = containermenyTaggar($mall, 'nav')[0] ?? '';

    expect($nav)->toMatch('/\bclass="flex\b/');

    $ul = containermenyTaggar($mall, 'ul')[0] ?? '';

    expect($ul)->toContain('min-w-0')
        ->and($ul)->toContain('flex-1')
        ->and($ul)->toContain('overflow-x-auto');

    $li = containermenyTaggar($mall, 'li');

    expect($li)->not->toBeEmpty();

    foreach ($li as $tagg) {
        expect($tagg)->toContain('flex');
    }

    expect($mall)->not->toContain('h-full');
});

/*
 * Klart när: varje `<Link>` i menyn, förstoringsglaset inräknat, bär
 * `flex-1`, `min-w-24`, `min-h-11` och `rounded-control`, och ingen bär
 * `h-full`, `min-w-16` eller `rounded-md`.
 *
 * `min-w-24` gör länkarna lika breda och `flex-1` fyller `<li>`; pillen byter
 * då inte storlek när man byter flik. `min-h-11` är 44 px träffyta (issue 68a
 * § Beslut 3).
 */
it('ger varje länk samma mått, förstoringsglaset inräknat', function () {
    $meny = containermenyKod('components/ContainerHeroNav.vue');
    $mall = containermenyMall($meny);

    $lankar = containermenyTaggar($mall, 'Link');

    // Fliklänkarna och förstoringsglaset.
    expect($lankar)->toHaveCount(2);

    foreach ($lankar as $tagg) {
        expect($tagg)->toContain('flex-1')
            ->and($tagg)->toContain('min-w-24')
            ->and($tagg)->toContain('min-h-11')
            ->and($tagg)->toContain('rounded-control');
    }

    expect($meny)->not->toContain('h-full');
    expect($meny)->not->toContain('min-w-16');
    expect($meny)->not->toContain('rounded-md');
});

/*
 * Klart när: varje `UiIcon` i menyn har `:size="24"`, och filen innehåller
 * inte `:size="20"`.
 *
 * Ikonen är 24 px som i brickorna, så menyn har samma tyngd som korten
 * bredvid.
 */
it('ritar ikonerna i 24 px, som korten bredvid', function () {
    $meny = containermenyKod('components/ContainerHeroNav.vue');
    $mall = containermenyMall($meny);

    $ikoner = containermenyTaggar($mall, 'UiIcon');

    expect($ikoner)->not->toBeEmpty();

    foreach ($ikoner as $tagg) {
        expect($tagg)->toContain(':size="24"');
    }

    expect($meny)->not->toContain(':size="20"');
});

/*
 * Klart när: flikarnas länkar bär `text-body` och `gap-2`, och filen
 * innehåller inte `text-meta`.
 *
 * Etiketten är 14 px i stället för 12 px, och avståndet mellan ikon och
 * etikett är `gap-2`.
 */
it('ger etiketten text-body och gap-2 mellan ikon och etikett', function () {
    $meny = containermenyKod('components/ContainerHeroNav.vue');
    $mall = containermenyMall($meny);

    $flikar = array_values(array_filter(
        containermenyTaggar($mall, 'Link'),
        static fn (string $tagg): bool => str_contains($tagg, ':href="tab.href"'),
    ));

    expect($flikar)->toHaveCount(1);
    expect($flikar[0])->toContain('text-body')
        ->and($flikar[0])->toContain('gap-2');

    expect($meny)->not->toContain('text-meta');
});

/*
 * Klart när: glaset bär `p-2` och fortfarande `border-glass-border bg-glass
 * rounded-card`.
 *
 * Den inre luften blir 8 px i stället för 4 px; tonen är orörd
 * ([[ADR-0057 Ikoner och typsnitt]] § 6).
 */
it('ger glaset p-2 och behåller tonen', function () {
    $mall = containermenyMall(containermenyKod('components/ContainerHeroNav.vue'));

    $nav = containermenyTaggar($mall, 'nav')[0] ?? '';

    expect($nav)->toContain('p-2')
        ->and($nav)->toContain('border-glass-border')
        ->and($nav)->toContain('bg-glass')
        ->and($nav)->toContain('rounded-card');
});

/*
 * Klart när: den aktiva länkens klasser innehåller `bg-surface text-accent
 * shadow-card`.
 *
 * Radien och skuggan är projektets tokens i stället för `rounded-md`; de
 * inaktiva länkarna bär samma `rounded-control`, så hovringsytan har samma
 * form.
 */
it('markerar den aktiva länken med projektets radie och skugga', function () {
    $meny = containermenyKod('components/ContainerHeroNav.vue');

    expect($meny)->toContain("'bg-surface text-accent shadow-card'");
});

/*
 * Klart när: `container.search_in_container` och `container.nav.*` har samma
 * värden som före ändringen. Servern och `lang/` rörs inte av issuen — menyn
 * läser bara de nycklar som redan finns.
 */
it('lämnar containerns meny- och sökord orörda i lang', function () {
    $en = require lang_path('en/ui.php');

    expect($en['container']['search_in_container'] ?? null)->toBe('Search in this container');

    foreach ([
        'overview' => 'Overview',
        'items' => 'Items',
        'documents' => 'Documents',
        'tasks' => 'Tasks',
        'costs' => 'Finances',
        'history' => 'History',
        'settings' => 'Settings',
    ] as $nyckel => $varde) {
        expect($en['container']['nav'][$nyckel] ?? null)->toBe($varde);
    }
});

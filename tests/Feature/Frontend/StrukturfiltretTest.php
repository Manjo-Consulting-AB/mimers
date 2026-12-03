<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * M120 · issue 593 · Filterfältet i strukturpanelen, se
 * resources/js/support/structureTree.js,
 * resources/js/components/ItemStructurePanel.vue,
 * resources/js/components/ItemStructureTree.vue och
 * [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-02.
 *
 * **Det som prövas är formen och räkningen, inte webbläsaren.** Sviten har
 * ingen browser, så hjälparen körs i node — samma teknik som
 * StrukturvaxelnTest och ContainerkartaTest använder — och panelen och trädet
 * läses som källkod med kommentarerna borta. Att fältet filtrerar i en riktig
 * webbläsare, att grenarna fälls ut och att Escape tömmer det står i
 * PR-kroppens handprov.
 *
 * Hjälparna har prefixet `strukturfilter` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta.
 */
function strukturfilterKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Kör ett uttryck mot resources/js/support/structureTree.js i node och
 * returnerar resultatet som JSON. Modulen importerar varken Vue eller
 * webbläsaren.
 */
function strukturfilterKor(string $anrop): mixed
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/support/structureTree.js'), JSON_UNESCAPED_SLASHES).').href);',
        "process.stdout.write(JSON.stringify({$anrop}));",
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return json_decode(implode("\n", $rader), true);
}

/**
 * Trädet som proven filtrerar: två grenar och ett löv på rotnivå.
 *
 * `Båt` bär två barn som inte matchar `bat`, så ett träffat förälderled ska
 * tappa dem — det är skillnaden mellan "alla förfäder till en träff" och
 * "hela grenen som råkade innehålla en träff".
 *
 * @return list<array<string, mixed>>
 */
function strukturfilterTrad(): array
{
    return [
        ['ulid' => 'a', 'name' => 'Alpha', 'children' => [
            ['ulid' => 'b', 'name' => 'Båt', 'children' => [
                ['ulid' => 'c', 'name' => 'Segel', 'children' => []],
                ['ulid' => 'd', 'name' => 'Motor', 'children' => []],
            ]],
        ]],
        ['ulid' => 'e', 'name' => 'Echo', 'children' => [
            ['ulid' => 'f', 'name' => 'Foto', 'children' => []],
        ]],
        ['ulid' => 'g', 'name' => 'Golf', 'children' => []],
    ];
}

/*
 * Klart när: `filterTree` behåller träffarna och deras förfäder, tar bort
 * allt annat och behåller ordningen inom varje nivå. Ett träffat led tar bara
 * med sig de barn som själva träffar eller har en träff under sig.
 */
it('behåller träffarna med sina förfäder och tar bort resten', function () {
    $träd = strukturfilterTrad();

    expect(strukturfilterKor(
        'm.filterTree('.json_encode($träd, JSON_THROW_ON_ERROR).", 'motor')"
    ))->toBe([
        ['ulid' => 'a', 'name' => 'Alpha', 'children' => [
            ['ulid' => 'b', 'name' => 'Båt', 'children' => [
                ['ulid' => 'd', 'name' => 'Motor', 'children' => []],
            ]],
        ]],
    ]);

    // Träffen på rotnivå tar med sig bara sitt eget löv — `Echo` föll bort,
    // och `Båt`s båda barn föll bort eftersom ingen av dem matchar.
    expect(strukturfilterKor(
        'm.filterTree('.json_encode($träd, JSON_THROW_ON_ERROR).", 'golf')"
    ))->toBe([
        ['ulid' => 'g', 'name' => 'Golf', 'children' => []],
    ]);
});

/*
 * Klart när: ordningen inom en nivå är densamma som i indata, och indata
 * muteras inte. Ett tomt `query` (efter trimning) returnerar `nodes`
 * oförändrat — samma array, inte en kopia.
 */
it('behåller ordningen, muterar inte indata och lämnar tomt query orört', function () {
    $träd = [
        ['ulid' => 'a', 'name' => 'Motor', 'children' => []],
        ['ulid' => 'b', 'name' => 'Mast', 'children' => []],
        ['ulid' => 'c', 'name' => 'Segel', 'children' => []],
    ];

    expect(strukturfilterKor(
        'm.filterTree('.json_encode($träd, JSON_THROW_ON_ERROR).", 'm').map(function (node) { return node.name; })"
    ))->toBe(['Motor', 'Mast']);

    $json = json_encode($träd, JSON_THROW_ON_ERROR);

    expect(strukturfilterKor(
        '(function (tree) {'
        .' var copy = JSON.stringify(tree);'
        ." m.filterTree(tree, 'motor');"
        .' return JSON.stringify(tree) === copy;'
        ."})({$json})"
    ))->toBeTrue();

    expect(strukturfilterKor(
        "(function (tree) { return m.filterTree(tree, '   ') === tree; })({$json})"
    ))->toBeTrue();
});

/*
 * Klart när: jämförelsen ser igenom skiftläge och diakritiska tecken, och
 * `matchRange` ger index på ORIGINALSTRÄNGEN — `Båt` med `bat` ger [0, 3], så
 * att `å` markeras och inte en förskjuten bit.
 */
it('hittar Båt med bat och båt och ger index på originalnamnet', function () {
    $träd = strukturfilterTrad();

    $förälder = ['ulid' => 'a', 'name' => 'Alpha', 'children' => [
        ['ulid' => 'b', 'name' => 'Båt', 'children' => []],
    ]];

    expect(strukturfilterKor(
        'm.filterTree('.json_encode($träd, JSON_THROW_ON_ERROR).", 'bat')"
    ))->toBe([$förälder]);

    expect(strukturfilterKor(
        'm.filterTree('.json_encode($träd, JSON_THROW_ON_ERROR).", 'BÅT')"
    ))->toBe([$förälder]);

    expect(strukturfilterKor("m.matchRange('Båt', 'bat')"))->toBe([0, 3])
        ->and(strukturfilterKor("m.matchRange('båt', 'båt')"))->toBe([0, 3])
        ->and(strukturfilterKor("m.matchRange('xBåt', 'bat')"))->toBe([1, 4])
        ->and(strukturfilterKor("m.matchRange('Örn', 'orn')"))->toBe([0, 3])
        ->and(strukturfilterKor("m.matchRange('Motor', 'xyz')"))->toBeNull();
});

/*
 * Klart när: fältet finns i båda skepnaderna. Under `lg:` står det inuti
 * `<details>`, före trädet; från `lg:` står det överst i kortet, också före
 * trädet. Escape tömmer fältet, och filtret sparas inte.
 */
it('ritar fältet i båda skepnaderna och tömmer det med Escape', function () {
    $panelen = strukturfilterKod('components/ItemStructurePanel.vue');

    expect(substr_count($panelen, 'type="search"'))->toBe(2)
        ->and(substr_count($panelen, ":aria-label=\"t('item.structure.filter')\""))->toBe(2)
        ->and(substr_count($panelen, ":placeholder=\"t('item.structure.filter')\""))->toBe(2)
        ->and(substr_count($panelen, '@keydown="clearFilterOnEscape"'))->toBe(2);

    // Under `lg:`: inside den utfällbara ytan och före trädet.
    $mobil = substr($panelen, (int) strpos($panelen, '<UiCard class="lg:hidden">'));
    $detaljer = (int) strpos($mobil, '<details>');
    $falt = (int) strpos($mobil, 'type="search"');
    $trad = (int) strpos($mobil, '<ItemStructureTree');

    expect($detaljer)->toBeLessThan($falt)
        ->and($falt)->toBeLessThan($trad);

    // Från `lg:`: överst i kortet och före trädet.
    $skrivbord = substr($panelen, (int) strpos($panelen, '<div class="hidden lg:block">'));

    expect((int) strpos($skrivbord, 'type="search"'))->toBeLessThan((int) strpos($skrivbord, '<ItemStructureTree'));

    // Escape handlar om tangenten, inte om `@keydown.esc` — GenomgangTest
    // förbjuder modifieraren eftersom `<dialog>` äger fokusfällan.
    preg_match('/function clearFilterOnEscape\(event\) \{(.*?)\n\}/s', $panelen, $hanterare);

    expect($hanterare[1] ?? '')->toContain("event.key === 'Escape'")
        ->toContain("filterText.value = ''");

    // Filtret sparas inte: panelen rör ingen lagring.
    expect($panelen)->not->toContain('localStorage');
});

/*
 * Klart när: med text får båda trädanropen det filtrerade trädet,
 * `expand-all` sann och en egen nyckel som beror på frågan. Med tomt fält
 * faller uttrycken tillbaka på issue 592:s läge.
 */
it('skickar det filtrerade trädet med expand-all och en egen nyckel', function () {
    $panelen = strukturfilterKod('components/ItemStructurePanel.vue');

    expect(substr_count($panelen, ':nodes="visibleNodes"'))->toBe(2)
        ->and(substr_count($panelen, ':highlight="filterQuery"'))->toBe(2)
        ->and(substr_count($panelen, ':expand-all="filterActive ? true : expandAll"'))->toBe(2)
        ->and(substr_count($panelen, ":key=\"filterActive ? 'filter-' + filterQuery : (expandAll ? 'all' : 'trail')\""))->toBe(2)
        ->and($panelen)->toContain('filterTree(props.nodes, filterQuery.value)');

    // `visibleNodes` med tomt fält är `nodes` oförändrad, så issue 592:s läge
    // står kvar; bara `expandAll` och nyckeln byts när fältet har text.
    expect(strukturfilterKod('support/structureTree.js'))
        ->toContain('if (needle === \'\') {')
        ->toContain('return nodes;');
});

/*
 * Klart när: ett tomt filterresultat ritar `item.structure.no_matches` i en
 * `<p>` med `role="status"`. Trädet själv har fortfarande ingen tom-text.
 */
it('ritar No items match med role status när filtret inte ger något', function () {
    $panelen = strukturfilterKod('components/ItemStructurePanel.vue');

    expect(substr_count($panelen, "t('item.structure.no_matches')"))->toBe(2)
        ->and(substr_count($panelen, 'role="status"'))->toBe(2)
        ->and($panelen)->toContain('filterActive.value && visibleNodes.value.length === 0');

    // Trädet säger fortfarande ingenting om tomhet — raden hör till panelen.
    expect(strukturfilterKod('components/ItemStructureTree.vue'))
        ->not->toContain('no_matches');
});

/*
 * Klart när: trädet markerar träffen med `<mark>` och tokenklasser, utan
 * `v-html`, och skickar `highlight` vidare i rekursionen.
 */
it('markerar träffen med mark och tokenklasser utan v-html', function () {
    $trädet = strukturfilterKod('components/ItemStructureTree.vue');

    expect($trädet)->toContain('highlight: { type: String, default: \'\' }')
        ->toContain("import { matchRange } from '../support/structureTree.js';")
        ->toContain('matchRange(node.name, props.highlight)')
        ->toContain('<mark v-if="part.match" class="bg-accent-soft text-accent">')
        ->toContain(':highlight="highlight"');

    // Ett eget `expect` och inte en fortsatt kedja: `->not` efter `toContain`
    // läses av phpstan som en propp på Expectation (samma fälla som
    // GenomgangTest beskriver).
    expect($trädet)->not->toContain('v-html');
});

/*
 * Klart när: orden finns i katalogen, som alla andra ord på ytan.
 */
it('hämtar filtrets strängar ur ui.php', function () {
    expect(Lang::has('ui.item.structure.filter'))->toBeTrue()
        ->and(Lang::get('ui.item.structure.filter', [], 'en'))->toBe('Filter items')
        ->and(Lang::has('ui.item.structure.no_matches'))->toBeTrue()
        ->and(Lang::get('ui.item.structure.no_matches', [], 'en'))->toBe('No items match.');
});

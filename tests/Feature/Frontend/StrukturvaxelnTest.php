<?php

use Illuminate\Support\Facades\File;

/*
 * M120 · issue 592 · Strukturpanelens träd, se
 * resources/js/support/structureTree.js,
 * resources/js/components/ItemStructurePanel.vue,
 * resources/js/components/ItemStructureTree.vue och
 * resources/js/pages/Containers/Items/Show.vue samt
 * [[ADR-0068 Itemets sida och skapandet]] § Tillägg 2026-12-02.
 *
 * **Det som prövas är formen och räkningen, inte webbläsaren.** Sviten har
 * ingen browser, så proven läser källkoden med kommentarerna borta — samma
 * sorts prov som TrepanelTest och ItemetsPanelerTest gör på samma filer — och
 * `countItems` körs i node, som `mapLayout.js` prövas i ContainerkartaTest.
 * Att växeln fäller ut och fäller ihop i en riktig webbläsare står i
 * PR-kroppens handprov.
 *
 * Hjälparna har prefixet `strukturvaxel` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta.
 */
function strukturvaxelKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Kör ett uttryck mot resources/js/support/structureTree.js i node och
 * returnerar resultatet som JSON — samma teknik som kartuppstallning() i
 * ContainerkartaTest.php. Modulen importerar varken Vue eller webbläsaren.
 */
function strukturvaxelKor(string $anrop): mixed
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

/*
 * Klart när: `countItems` räknar olika ULID:n rekursivt, och ett item under
 * två föräldrar räknas en gång.
 *
 * Trädet är noder (förekomster), men växelns förval räknar det användaren ser:
 * antalet olika saker i containern. `c` står därför under både `a` och `e` och
 * bidrar med ett, inte två.
 */
it('räknar olika ULID:n rekursivt och en gång per item', function () {
    $träd = [
        ['ulid' => 'a', 'name' => 'A', 'children' => [
            ['ulid' => 'b', 'name' => 'B', 'children' => [
                ['ulid' => 'c', 'name' => 'C', 'children' => []],
            ]],
            ['ulid' => 'd', 'name' => 'D', 'children' => []],
        ]],
        ['ulid' => 'e', 'name' => 'E', 'children' => [
            ['ulid' => 'c', 'name' => 'C', 'children' => []],
        ]],
        ['ulid' => 'f', 'name' => 'F', 'children' => []],
    ];

    expect(strukturvaxelKor('m.countItems('.json_encode($träd, JSON_THROW_ON_ERROR).')'))->toBe(6)
        ->and(strukturvaxelKor('m.countItems([])'))->toBe(0);
});

/*
 * Klart när: `ItemStructureTree.vue` har proppen `expandAll` med förval
 * `false` och skickar den vidare i rekursionen.
 */
it('har expandAll med förval false och skickar den vidare i rekursionen', function () {
    $trädet = strukturvaxelKod('components/ItemStructureTree.vue');

    expect($trädet)->toContain('expandAll: { type: Boolean, default: false }')
        ->toContain(':expand-all="expandAll"');
});

/*
 * Klart när: en orörd nod är öppen när `expandAll` är sann, eller när nodens
 * led är ett ÄKTA prefix av `activeTrail` — alltså förfäderna, inte det
 * aktuella itemet självt. Användarens eget klick läses först, så att ett
 * klick som stängde grenen inte skrivs över av växeln.
 */
it('öppnar en orörd nod med expandAll eller ett äkta prefix av activeTrail', function () {
    $trädet = strukturvaxelKod('components/ItemStructureTree.vue');

    preg_match('/function isOpen\(node\) \{(.*?)\n\}/s', $trädet, $isOpen);

    expect($isOpen[1] ?? '')->toContain('key in open.value')
        ->toContain('props.expandAll')
        ->toContain('trail.length < props.activeTrail.length')
        ->toContain('trail.every');
});

/*
 * Klart när: båda trädanropen i panelen har `collapsible`, `:expand-all` och
 * en `:key` som beror på `expandAll`. Nyckeln ritar om trädet när växeln byts,
 * så användarens egna fällningar nollställs mot det nya utgångsläget.
 *
 * Sedan issue 593 bär båda anropen också filtrets läge: så länge fältet har
 * text är `expand-all` sann och nyckeln innehåller frågan, så grenarna med
 * träffar är utfällda och användarens fällningar från före filtret inte står
 * kvar. Med tomt fält är uttrycken issue 592:s.
 */
it('ger båda trädanropen collapsible, expand-all och en nyckel per läge', function () {
    $panelen = strukturvaxelKod('components/ItemStructurePanel.vue');

    expect(substr_count($panelen, '<ItemStructureTree'))->toBe(2)
        ->and(substr_count($panelen, 'collapsible'))->toBe(2)
        ->and(substr_count($panelen, ':expand-all="filterActive ? true : expandAll"'))->toBe(2)
        ->and(substr_count($panelen, ":key=\"filterActive ? 'filter-' + filterQuery : (expandAll ? 'all' : 'trail')\""))->toBe(2);
});

/*
 * Klart när: växeln finns i båda skepnaderna med `aria-pressed`, ordet ur
 * `lang/` och ikonen `expand-all`. Under `lg:` står den i kortets `#action`
 * och utanför `<details>`; från `lg:` står den före knappen som fäller ihop
 * panelen — samma plats och samma träffyta som den knappen.
 */
it('ritar växeln i båda skepnaderna med aria-pressed och ikonen expand-all', function () {
    $panelen = strukturvaxelKod('components/ItemStructurePanel.vue');

    expect(substr_count($panelen, '@click="$emit(\'toggle-expand-all\')"'))->toBe(2)
        ->and(substr_count($panelen, ':aria-pressed="expandAll ? \'true\' : \'false\'"'))->toBe(2)
        ->and(substr_count($panelen, 'name="expand-all"'))->toBe(2)
        ->and(substr_count($panelen, "t('item.structure.expand_all')"))->toBe(4)
        ->and(substr_count($panelen, 'min-h-11 min-w-11'))->toBe(3);

    // Under `lg:` står växeln före `<details>`, alltså utanför den utfällbara
    // ytan.
    $mobil = substr($panelen, (int) strpos($panelen, '<UiCard class="lg:hidden">'));

    expect((int) strpos($mobil, "@click=\"\$emit('toggle-expand-all')\""))
        ->toBeLessThan((int) strpos($mobil, '<details>'));

    // Från `lg:` står den i rubrikraden före knappen som fäller ihop panelen.
    // Hopfällningsknappen är den SISTA `toggle`-knappen i blocket: listen som
    // fäller ut panelen igen står först och bär samma event.
    $desktop = substr($panelen, (int) strpos($panelen, '<div class="hidden lg:block">'));

    expect((int) strpos($desktop, "@click=\"\$emit('toggle-expand-all')\""))
        ->toBeLessThan((int) strrpos($desktop, "@click=\"\$emit('toggle')\""));
});

/*
 * Klart när: `Show.vue` läser och skriver
 * `mimers.item.structure_expand_all.<containerUlid>` i `try/catch`, och
 * förvalet utan sparat värde är `countItems(structure) <= 50`.
 *
 * Sidan äger valet, som panelernas hopfällning; panelen rör ingen lagring.
 */
it('läser och skriver växelns läge per container med förvalet ur antalet items', function () {
    $vy = strukturvaxelKod('pages/Containers/Items/Show.vue');

    expect($vy)->toContain("import { countItems } from '../../../support/structureTree.js';")
        ->toContain('const STRUCTURE_EXPAND_ALL_THRESHOLD = 50;')
        ->toContain('`mimers.item.structure_expand_all.${props.container.ulid}`')
        ->toContain('window.localStorage.getItem(structureExpandAllKey())')
        ->toContain("window.localStorage.setItem(structureExpandAllKey(), expandAll ? 'on' : 'off')")
        ->toContain('countItems(props.structure) <= STRUCTURE_EXPAND_ALL_THRESHOLD')
        ->toContain(':expand-all="structureExpandAll"')
        ->toContain('@toggle-expand-all="toggleStructureExpandAll"');

    // Läsningen och skrivningen ligger var för sig i `try/catch`, så en
    // lagring som saknas eller kastar ger förvalet i stället för ett fel.
    preg_match('/function readExpandAll\(\) \{(.*?)\n\}/s', $vy, $las);
    preg_match('/function writeExpandAll\(expandAll\) \{(.*?)\n\}/s', $vy, $skriv);

    expect($las[1] ?? '')->toContain('try {')->toContain('} catch {')
        ->and($skriv[1] ?? '')->toContain('try {')->toContain('} catch {');

    // Båda värdena läses, så ett sparat `off` vinner över förvalet.
    expect($las[1] ?? '')->toContain("=== 'on'")->toContain("=== 'off'");
});

/*
 * Klart när: panelen läser och skriver ingen lagring själv — valet bor på
 * sidan, och panelen får det färdigt i `expandAll`.
 */
it('låter sidan äga valet och panelen bara rita det', function () {
    expect(strukturvaxelKod('components/ItemStructurePanel.vue'))->not->toContain('localStorage');
});

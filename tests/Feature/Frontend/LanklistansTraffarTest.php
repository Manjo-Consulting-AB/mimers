<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * M141 · issue 673 — `[[`-listans träffar: fetstilen, uppmaningen och
 * parametrarna till `/items/lookup`, se resources/js/components/
 * itemLinkHighlight.js, resources/js/components/ItemLinkSuggestions.vue och
 * resources/js/composables/useItemLinkInput.js samt
 * [[ADR-0122 Relevans i sökningen]] § 5.
 *
 * **Formen prövas som källkod**, som AnteckningslankTest gör: repot kör inte
 * webbläsaren i sviten, och det som kräver en sådan står i PR-kroppen. Den
 * rena funktionen `highlightSegments()` körs dessutom i node, samma grepp som
 * LankadTextTest använder mot itemLinks.js.
 *
 * Hjälparna har prefixet `lanklistan` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Källkoden med kommentarer borta — samma tre slag som GenomgangTest rensar.
 * Docblocken nämner `v-html` när de förklarar varför den inte används.
 */
function lanklistanKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Kör ett skript mot itemLinkHighlight.js i node, som LankadTextTest.
 */
function lanklistanNode(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/itemLinkHighlight.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * Klart när: composablen skickar `item` och `container` ur sidans props när
 * de finns, med `encodeURIComponent`, och sidor utan dem skickar inget.
 */
it('skickar sidans item och container med frågan när de finns', function () {
    $kod = lanklistanKod('composables/useItemLinkInput.js');

    expect($kod)->toContain("import { usePage } from '@inertiajs/vue3'")
        ->and($kod)->toContain('const page = usePage()')
        ->and($kod)->toContain('page.props?.item?.ulid')
        ->and($kod)->toContain('page.props?.container?.ulid')
        ->and($kod)->toContain('encodeURIComponent(itemUlid)')
        ->and($kod)->toContain('encodeURIComponent(containerUlid)');

    // Sökordet exponeras för listan, som ritar fetstilen ur det.
    expect($kod)->toContain("const term = computed(() => linkRange.value?.term ?? '')")
        ->and($kod)->toContain('term,');
});

/*
 * Klart när: itemLinkHighlight.js exporterar highlightSegments, och exemplet
 * med Röd cykel och Altan står i funktionens kommentar.
 */
it('exporterar highlightSegments med exemplen i kommentaren', function () {
    $fil = File::get(resource_path('js/components/itemLinkHighlight.js'));

    expect($fil)->toContain('export function highlightSegments(name, term)')
        ->and($fil)->toContain("highlightSegments('Röd cykel', 'cyk röd')")
        ->and($fil)->toContain("highlightSegments('Altan', 'bil')");
});

/*
 * Klart när: ItemLinkSuggestions ritar namnet genom highlightSegments med
 * <strong> och innehåller inte v-html.
 */
it('ritar namnet genom highlightSegments med strong och utan v-html', function () {
    $komponent = lanklistanKod('components/ItemLinkSuggestions.vue');

    expect($komponent)->toContain("import { highlightSegments } from './itemLinkHighlight.js'")
        ->and($komponent)->toContain('highlightSegments(item.name, props.term)')
        ->and($komponent)->toContain('<strong v-if="segment.match" class="font-semibold">');

    expect($komponent)->not->toContain('v-html');
});

/*
 * Klart när: UiInput, UiTextarea och ItemNotes skickar sökordet vidare till
 * listan.
 */
it('skickar sökordet till listan från fälten och anteckningen', function () {
    foreach ([
        'components/UiInput.vue',
        'components/UiTextarea.vue',
        'components/ItemNotes.vue',
    ] as $sokvag) {
        expect(lanklistanKod($sokvag))->toContain(':term="term"');
    }
});

/*
 * Klart när: den tomma listan visar item.notes.link.hint när sökordet är
 * tomt och item.notes.link.empty annars.
 */
it('väljer uppmaning efter om sökordet är tomt', function () {
    $komponent = lanklistanKod('components/ItemLinkSuggestions.vue');

    expect($komponent)->toContain(
        "props.term.trim() === '' ? t('item.notes.link.hint') : t('item.notes.link.empty')",
    );

    expect(Lang::get('ui.item.notes.link.hint', [], 'en'))->toBe('Type to search your items');
});

/*
 * Klart när: den första förekomsten av varje ord markeras, skiftlägesokänsligt,
 * och ett ord som inte finns i namnet lämnar namnet utan fetstil.
 */
it('markerar träffarna i namnet och lämnar namn utan träff orörda', function () {
    $ut = lanklistanNode('console.log(JSON.stringify(['
        ."m.highlightSegments('Röd cykel', 'cyk röd'),"
        ."m.highlightSegments('Altan', 'bil'),"
        ."m.highlightSegments('Bilbatteri', 'bil batteri'),"
        ."m.highlightSegments('Bil', 'bil BIL')"
        .']));');

    expect(json_decode($ut, true))->toBe([
        // Röd och cyk markeras; mellanrummet och 'el' är vanlig text.
        [
            ['text' => 'Röd', 'match' => true],
            ['text' => ' ', 'match' => false],
            ['text' => 'cyk', 'match' => true],
            ['text' => 'el', 'match' => false],
        ],
        // Ordet finns inte i namnet.
        [
            ['text' => 'Altan', 'match' => false],
        ],
        // Två ord som gränsar till varandra, i namnordningen.
        [
            ['text' => 'Bil', 'match' => true],
            ['text' => 'batteri', 'match' => true],
        ],
        // Dubbletter i sökordet ger en markering.
        [
            ['text' => 'Bil', 'match' => true],
        ],
    ]);
});

<?php

use Illuminate\Support\Facades\File;

/*
 * M134 · issue 2188 — `LinkedText` och delningen i segment, se
 * resources/js/components/itemLinks.js, resources/js/components/LinkedText.vue
 * och [[ADR-0120 Länkar mellan items i fler fält]] § 2–5.
 *
 * Delningen är en ren funktion och körs i node, samma grepp som
 * tests/Feature/Frontend/FaltLankTest.php använder mot fieldPresentation.js.
 * Komponentens form — att den ritar segmenten utan `v-html` — prövas som
 * källkod, som GenomgangTest gör.
 *
 * Hjälparna har prefixet `lankadText` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

function lankadTextNode(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/itemLinks.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

const LANKAD_TEXT_ITEM = '01JABCDEFGHJKLMNPQRSTUVWXY';
const LANKAD_TEXT_SAKNAD = '01JABCDEFGHJKLMNPQRSTUVWXZ';
const LANKAD_TEXT_CONTAINER = '01JABCDEFGHJKLMNPQRSTUVWX0';

/*
 * Klart när: `itemLinks.js` delar texten i de fyra segmentslagen — vanlig
 * text, en adress, en länk till ett item i kartan och en som saknas.
 */
it('delar texten i text, adress, itemlänk och saknad itemlänk', function () {
    $item = LANKAD_TEXT_ITEM;
    $saknad = LANKAD_TEXT_SAKNAD;
    $container = LANKAD_TEXT_CONTAINER;
    $karta = json_encode([$item => "/containers/{$container}/items/{$item}"]);
    $text = json_encode("Se [Motorn](item:{$item}), https://a.se och [Saknad](item:{$saknad}).");

    $ut = lankadTextNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {$karta}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'item', 'text' => 'Motorn', 'href' => "/containers/{$container}/items/{$item}"],
        ['kind' => 'text', 'text' => ', '],
        ['kind' => 'address', 'text' => 'https://a.se', 'href' => 'https://a.se'],
        ['kind' => 'text', 'text' => ' och '],
        ['kind' => 'missing', 'text' => 'Saknad'],
        ['kind' => 'text', 'text' => '.'],
    ]);
});

/*
 * Klart när: en klistrad adress `/containers/{container}/items/{item}`,
 * relativ eller på appens värd, räknas som en itemlänk — och en adress på en
 * främmande värd gör det inte (ADR-0117 § 1).
 */
it('känner igen en klistrad itemadress men inte en främmande värd', function () {
    $item = LANKAD_TEXT_ITEM;
    $saknad = LANKAD_TEXT_SAKNAD;
    $container = LANKAD_TEXT_CONTAINER;
    $sökväg = "/containers/{$container}/items";
    $karta = json_encode([$item => "{$sökväg}/{$item}"]);
    $text = json_encode(
        "Se https://mimers.test{$sökväg}/{$item} och {$sökväg}/{$saknad} samt https://nagonannanstans.test{$sökväg}/{$item}",
    );

    $ut = lankadTextNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {$karta}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'item', 'text' => "https://mimers.test{$sökväg}/{$item}", 'href' => "{$sökväg}/{$item}"],
        ['kind' => 'text', 'text' => ' och '],
        ['kind' => 'missing', 'text' => "{$sökväg}/{$saknad}", 'pasted' => true],
        ['kind' => 'text', 'text' => ' samt '],
        ['kind' => 'address', 'text' => "https://nagonannanstans.test{$sökväg}/{$item}", 'href' => "https://nagonannanstans.test{$sökväg}/{$item}"],
    ]);
});

/*
 * Klart när: appens egen värd jämförs på värdnamnet, som servern gör med
 * `PHP_URL_HOST` — inte på `host`, som tar med porten. En adress med port
 * hade annars ritats som en extern adress trots att servern har den i kartan.
 */
it('jämför värdnamnet utan port, som servern', function () {
    $item = LANKAD_TEXT_ITEM;
    $container = LANKAD_TEXT_CONTAINER;
    $sökväg = "/containers/{$container}/items/{$item}";
    $karta = json_encode([$item => $sökväg]);
    $text = json_encode("Se https://mimers.test:8443{$sökväg}");

    $ut = lankadTextNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {$karta}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Se '],
        ['kind' => 'item', 'text' => "https://mimers.test:8443{$sökväg}", 'href' => $sökväg],
    ]);
});

/*
 * Klart när: `plainItemLinkText()` ger samma svar som
 * `App\Support\ItemLinkText::plain()` — bara länktexten, inget annat ändrat.
 */
it('ger bara länktexten ur en itemlänk', function () {
    $item = LANKAD_TEXT_ITEM;

    $ut = lankadTextNode('console.log(JSON.stringify(['
        .'m.plainItemLinkText('.json_encode("Se [Motorn](item:{$item}) nu").'), '
        .'m.plainItemLinkText('.json_encode('**fet** och [A \[x\]](item:'.$item.')').'), '
        .'m.plainItemLinkText('.json_encode('Ingen länk alls').'), '
        .'m.plainItemLinkText(null)'.
        ']));');

    expect(json_decode($ut, true))->toBe([
        'Se Motorn nu',
        '**fet** och A [x]',
        'Ingen länk alls',
        null,
    ]);
});

/*
 * Klart när: länktexten avkodas — `\[` och `\]` blir `[` och `]`, också i
 * segmenten, och bara inuti länktexten. Utanför står texten som den skrevs.
 */
it('avkodar escapade hakparenteser bara i länktexten', function () {
    $item = LANKAD_TEXT_ITEM;
    $karta = json_encode([$item => '/containers/'.LANKAD_TEXT_CONTAINER."/items/{$item}"]);
    $text = json_encode("Pump [styrbord] och [A \\[x\\]](item:{$item})");

    $ut = lankadTextNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {$karta}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Pump [styrbord] och '],
        ['kind' => 'item', 'text' => 'A [x]', 'href' => '/containers/'.LANKAD_TEXT_CONTAINER."/items/{$item}"],
    ]);
});

/*
 * Klart när: en lös `[` tidigare i texten sväljs inte in i länktexten. Bara
 * länkens egen hakparentes börjar länken, och texten före den står kvar
 * orörd — både i segmenten och i `plainItemLinkText()`.
 */
it('låter en lös hakparentes stå kvar före länken', function () {
    $item = LANKAD_TEXT_ITEM;
    $container = LANKAD_TEXT_CONTAINER;
    $karta = json_encode([$item => "/containers/{$container}/items/{$item}"]);
    $text = json_encode("Pris [okänt, se [Motorn](item:{$item})");

    $ut = lankadTextNode('console.log(JSON.stringify(m.splitLinkedText('
        ."{$text}, {$karta}, 'https://mimers.test')));");

    expect(json_decode($ut, true))->toBe([
        ['kind' => 'text', 'text' => 'Pris [okänt, se '],
        ['kind' => 'item', 'text' => 'Motorn', 'href' => "/containers/{$container}/items/{$item}"],
    ]);

    $utanSegment = lankadTextNode('console.log(JSON.stringify(m.plainItemLinkText('
        .json_encode("Pris [okänt, se [Motorn](item:{$item})").')));');

    expect(json_decode($utanSegment, true))->toBe('Pris [okänt, se Motorn');
});

/*
 * Klart när: en relativ itemadress är ett HELT ord, som serverns ord i
 * `ResolveItemLinks::ulids()`. Ett ord som bara liknar en itemadress — efter
 * ett värdnamn, inne i `**`, eller med en svans — blir vanlig text, aldrig en
 * struken itemlänk.
 */
it('räknar bara ett helt ord som en relativ itemadress', function () {
    $item = LANKAD_TEXT_ITEM;
    $container = LANKAD_TEXT_CONTAINER;
    $sökväg = "/containers/{$container}/items/{$item}";
    $karta = json_encode([$item => $sökväg]);
    $fall = [
        "example.com{$sökväg}",
        "//evil.test{$sökväg}",
        "{$sökväg}/edit",
        "**{$sökväg}**",
    ];

    $ut = lankadTextNode('console.log(JSON.stringify('
        .json_encode($fall).'.map((text) => m.splitLinkedText(text, '.$karta.", 'https://mimers.test'))));");

    // Hela ordet står kvar som text, stycke för stycke.
    expect(json_decode($ut, true))->toBe(array_map(
        static fn (string $text): array => [['kind' => 'text', 'text' => $text]],
        $fall,
    ));
});

/*
 * Klart när: `UiInput` och `UiTextarea` kan bära `[[`-listan, och anroparens
 * attribut hamnar på fältet också när omslaget är rotelement.
 */
it('bär listan i både UiInput och UiTextarea med attributen på fältet', function () {
    foreach (['components/UiInput.vue', 'components/UiTextarea.vue'] as $sökväg) {
        $kod = lankadTextKod($sökväg);

        expect($kod)->toContain('useItemLinkInput(')
            ->and($kod)->toContain('<ItemLinkSuggestions')
            ->and($kod)->toContain('inheritAttrs: false')
            ->and($kod)->toContain('relative flex flex-col')
            ->and(substr_count($kod, 'v-bind="$attrs"'))->toBe(2);
    }
});

/**
 * Källkoden med kommentarer borta — samma tre slag som GenomgangTest rensar.
 * Docblocken nämner `v-html` när de förklarar varför den inte används.
 */
function lankadTextKod(string $sökväg): string
{
    $kod = (string) File::get(resource_path("js/{$sökväg}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: `LinkedText.vue` ritar segmenten utan `v-html` — en adress i en
 * ny flik med rätt `rel`, en itemlänk i samma flik och en saknad som `<del>`.
 */
it('ritar segmenten utan v-html med rätt mål per slag', function () {
    $vy = lankadTextKod('components/LinkedText.vue');

    expect($vy)->not->toContain('v-html')
        ->and($vy)->toContain("segment.kind === 'address'")
        ->and($vy)->toContain("segment.kind === 'item'")
        ->and($vy)->toContain("segment.kind === 'missing'")
        ->and($vy)->toContain('<del')
        ->and($vy)->toContain('target="_blank"')
        ->and($vy)->toContain('rel="noopener noreferrer nofollow"');

    // Bara adressen öppnas i en ny flik. Itemlänken ritas i samma flik, utan
    // `target`.
    expect(substr_count($vy, 'target="_blank"'))->toBe(1);

    preg_match('/<a\s+v-else-if="segment\.kind === \'item\'"[^>]*>/s', $vy, $itemlank);
    expect($itemlank[0] ?? '')->not->toContain('target=');
});

<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 573 · M114 Bilagor på transaktioner — ytorna. Se [[ADR-0109 Bilagor
 * på transaktioner]] § Riktning 12.
 *
 * Källkodsprov, som grannarna i den här katalogen: länkarna, visaren och
 * ikonerna ritas i webbläsaren, och det som går att avgöra ur källan prövas
 * här. Serverns del — radformen, papperskorgen och frågeantalet — ligger i
 * tests/Feature/Kostnad/TransaktionskopplingensVyTest.php.
 *
 * Hjälparna har prefixet `tkbil` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

function tkbilKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/*
 * Klart när: på containerns sida och på `/finances` öppnar filnamnet
 * `/files/{attachment}` i en ny flik, och en transaktion utan bilagor ritar
 * ingenting.
 */
it('ritar bilagorna under beskrivningen som länkar till filen i en ny flik', function () {
    $tabell = tkbilKod('components/TransactionTable.vue');

    expect($tabell)
        ->toContain('v-if="(row.attachments ?? []).length > 0"')
        ->toContain('v-for="attachment in row.attachments"')
        ->toContain('fileUrl(attachment)')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"')
        ->toContain('attachmentKindIcon(attachment.kind)')
        // Raden är beskrivningens andra rad, i metans storlek.
        ->toContain('text-meta');

    // Filnamnen står UNDER beskrivningen, inte i en egen kolumn.
    // Beskrivningen ritas med LinkedText sedan issue 651.
    expect(strpos($tabell, ':text="row.description"'))
        ->toBeLessThan(strpos($tabell, 'v-if="(row.attachments ?? []).length > 0"'));

    // Tabellen öppnar aldrig visaren: den hör till itemets egen flik.
    expect($tabell)->not->toContain('AttachmentViewer');
});

/*
 * Klart när: på itemets flik öppnar filnamnet visaren, och en fil visaren
 * inte kan visa öppnas genom filens vanliga adress.
 */
it('öppnar bilagan i visaren på itemets flik och länkar filen annars', function () {
    $sektion = tkbilKod('components/ItemCostSection.vue');

    expect($sektion)
        ->toContain("import AttachmentViewer from './AttachmentViewer.vue'")
        ->toContain('attachmentViewable(attachment)')
        ->toContain('openAttachmentViewer(attachment, $event)')
        ->toContain('attachmentPreview(full, attachmentVariants.value, inlineEnabled.value)')
        ->toContain('fileUrl(attachment)')
        ->toContain('<AttachmentViewer')
        ->toContain(':container-ulid="containerUlid"')
        ->toContain(':item-ulid="itemUlid"');

    // Bilagorna står under beskrivningen. Beskrivningen ritas med LinkedText
    // sedan issue 651.
    expect(strpos($sektion, ':text="cost.description"'))
        ->toBeLessThan(strpos($sektion, 'v-if="(cost.attachments ?? []).length > 0"'));
});

/*
 * Klart när: bilagefliken och visaren visar bilagans transaktioner med
 * beskrivning, datum och belopp, och raden leder till itemets flik
 * *Finances*.
 */
it('visar bilagans transaktioner i bilagefliken och i visaren', function () {
    $sektion = tkbilKod('components/ItemAttachmentSection.vue');
    $visare = tkbilKod('components/AttachmentViewer.vue');
    $modul = tkbilKod('components/attachmentPresentation.js');

    // Adressen och ikonrollen bor i presentationsmodulen — en avskrift per
    // vy hade kunnat ge samma fil två ikoner eller två adresser.
    expect($modul)
        ->toContain('export function financesTabUrl')
        ->toContain('?tab=costs')
        ->toContain('export function attachmentKindIcon');

    foreach ([$sektion, $visare] as $kod) {
        expect($kod)
            ->toContain('attachment.transactions')
            ->toContain("t('item.attachment.transactions_heading')")
            ->toContain('formatSignedAmount')
            ->toContain('formatDateOnly');
    }

    expect($sektion)
        ->toContain('transactionsUrl(attachment)')
        ->toContain('financesTabUrl');

    expect($visare)
        ->toContain('transactionsHref')
        ->toContain('financesTabUrl');
});

/*
 * Klart när: på containerns *Documents* får en kopplad bilaga samma rad i
 * både listan och rutnätet.
 */
it('visar bilagans transaktioner i både listan och rutnätet på Documents', function () {
    $dokument = tkbilKod('pages/Containers/Documents.vue');

    expect($dokument)
        ->toContain('row.transactions')
        ->toContain("t('item.attachment.transactions_heading')")
        ->toContain('transactionsUrl(row)')
        ->toContain('formatSignedAmount')
        ->toContain('formatDateOnly')
        ->toContain('financesTabUrl');

    expect(substr_count($dokument, 'v-for="transaction in row.transactions"'))->toBe(2);
});

/*
 * Klart när: texterna står i `lang/en/ui.php`, och SprakTest är grön.
 *
 * SprakTest läser Documents.vue och fäller en `t()`-nyckel som saknas i
 * katalogen. Här läses de fyra övriga filerna, så rubriken *Transactions*
 * inte kan glömmas i den ena ytan och finnas i den andra.
 */
it('hämtar de nya strängarna ur ui.php', function () {
    $filer = [
        'components/TransactionTable.vue',
        'components/ItemCostSection.vue',
        'components/ItemAttachmentSection.vue',
        'components/AttachmentViewer.vue',
        'pages/Containers/Documents.vue',
    ];

    foreach ($filer as $fil) {
        preg_match_all("/(?<![\w$.])t\('([a-z0-9_.]+)'/", tkbilKod($fil), $träffar);

        foreach (array_unique($träffar[1]) as $nyckel) {
            expect(Lang::get("ui.{$nyckel}", [], 'en'))->not->toBe("ui.{$nyckel}", "{$fil}: ui.{$nyckel} saknas");
        }
    }

    expect(Lang::get('ui.item.attachment.transactions_heading', [], 'en'))->toBe('Transactions');
});

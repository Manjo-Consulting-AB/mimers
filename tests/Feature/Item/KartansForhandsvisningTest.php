<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * M115 · issue 576 — förhandsvisningen på kartans tre nivåer, se
 * [[ADR-0110 Kartans förhandsvisning]] § 7–9, 12 och 13,
 * resources/js/components/ItemPreview.vue,
 * resources/js/composables/useItemPreview.js, ItemGraph.vue, ItemMap.vue och
 * ItemMapNode.vue.
 *
 * **Det som prövas här är formen.** Svaret från `GET …/items/{item}/preview`
 * prövas i ItemforhandsvisningTest (issue 574). Den här filen prövar att rutan
 * ritar svaret i de fyra delarna, att hämtningen har de två fördröjningarna,
 * avbrottet och cachen, att Escape stänger rutan och att live-regionen ligger i
 * kartan. Det som kräver en webbläsare — att rutan hålls inom fönstret, att
 * bryggan bär pekaren in i rutan och att skärmläsaren verkligen läser — står i
 * PR-kroppens handprov.
 *
 * Kommentarer rensas bort före varje källkodsprov, som i grannfilerna: filerna
 * är fulla av svensk prosa, och en regel som letar efter en markup ska inte
 * kunna nöjas av en mening i ett docblock.
 *
 * Hjälparna har prefixet `kartforhandsvisning` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

/** En fil under resources/js utan kommentarer. */
function kartforhandsvisningKod(string $fil): string
{
    $kod = File::get(resource_path("js/{$fil}"));
    $kod = (string) preg_replace('~/\*.*?\*/~s', '', $kod);
    $kod = (string) preg_replace('~<!--.*?-->~s', '', $kod);

    return (string) preg_replace('~^[ \t]*//.*$~m', '', $kod);
}

/** Mallen i en SFC, utan kommentarer. */
function kartforhandsvisningMall(string $fil): string
{
    preg_match('~<template>(.*)</template>~s', kartforhandsvisningKod($fil), $träff);

    return $träff[1] ?? '';
}

/*
 * Klart när: `ItemGraph.vue` och `ItemMap.vue` använder båda `ItemPreview` och
 * `useItemPreview` med en ruta per karta, och det finns ingen annan komponent
 * som ritar förhandsvisningen.
 *
 * Sedan issue 577 har varje karta också ett bottenark: samma `ItemPreview` i
 * `ItemPreviewSheet`, så kartan har fortfarande EN ruta och EN hämtning.
 */
it('äger en ruta per karta och ingen annan komponent ritar den', function () {
    $grafen = kartforhandsvisningKod('components/ItemGraph.vue');
    $kartan = kartforhandsvisningKod('components/ItemMap.vue');
    $rutan = kartforhandsvisningKod('components/ItemPreview.vue');

    foreach ([$grafen, $kartan] as $yta) {
        expect($yta)->toContain("import ItemPreview from './ItemPreview.vue'")
            ->toContain("import ItemPreviewSheet from './ItemPreviewSheet.vue'")
            ->toContain("import { useItemPreview } from '../composables/useItemPreview.js'")
            ->toContain('useItemPreview(props.containerUlid)');

        // En ruta och ett ark per karta, inte en per nod. `\b` håller
        // `ItemPreviewSheet` utanför räknaren.
        expect(preg_match_all('/<ItemPreview\b/', $yta))->toBe(1);
        expect(preg_match_all('/<ItemPreviewSheet\b/', $yta))->toBe(1);
    }

    // Rutan är HTML och bär sin egen markör.
    expect($rutan)->toContain('data-item-preview')
        ->toContain('<script setup>');

    // Kortet meddelar bara; det ritar ingen ruta själv (ADR-0110 § 8).
    $noden = kartforhandsvisningKod('components/ItemMapNode.vue');

    expect($noden)->not->toContain('ItemPreview');
    expect($noden)->not->toContain('data-item-preview');
    expect($noden)->toContain("'preview-enter'")
        ->toContain("'preview-focus'");

    // Ingen tredje komponent ritar förhandsvisningen. Arket är den enda
    // andra, och den ritar samma `ItemPreview`.
    foreach (File::allFiles(resource_path('js/components')) as $fil) {
        if (in_array($fil->getFilename(), ['ItemGraph.vue', 'ItemMap.vue', 'ItemPreview.vue', 'ItemPreviewSheet.vue'], true)) {
            continue;
        }

        expect($fil->getContents())->not->toContain('<ItemPreview', "{$fil->getFilename()} ritar en andra ruta");
    }
});

/*
 * Klart när: etiketten med namn och status ovanför den aktiva noden i
 * `ItemGraph.vue` är borta. Namnen under noderna står kvar.
 */
it('har tagit bort etiketten ovanför den aktiva noden men behåller namnen under', function () {
    $grafen = kartforhandsvisningKod('components/ItemGraph.vue');

    expect($grafen)->not->toContain('activeNode');
    expect($grafen)->not->toContain('HOVER_NAME_PX');
    expect($grafen)->not->toContain('HOVER_STATUS_PX');
    expect($grafen)->not->toContain('active = node.ulid');
    expect($grafen)->toContain('>{{ node.short }}</text>');
});

/*
 * Klart när: musens fördröjning är 150 ms och stängningens 250 ms. Ett nytt
 * anrop avbryter det förra med `AbortController`, och cachen töms vid
 * navigering.
 */
it('väntar 150 ms med musen, stänger efter 250 ms, avbryter och cachar per sida', function () {
    $komposabel = kartforhandsvisningKod('composables/useItemPreview.js');

    expect($komposabel)->toContain('const HOVER_DELAY = 150;')
        ->toContain('const CLOSE_DELAY = 250;')
        ->toContain('setTimeout(() => activate(node, anchor), HOVER_DELAY)')
        ->toContain('setTimeout(close, CLOSE_DELAY)')
        ->toContain('new AbortController()')
        ->toContain('controller?.abort()')
        // Ett sent svar för en nod man lämnat ritas aldrig.
        ->toContain('active.value?.ulid !== ulid')
        // Cachen töms vid varje Inertia-navigering.
        ->toContain("router.on('navigate', () => cache.clear())");
});

/*
 * Klart när: rutan ritar inte en del utan innehåll — inga fält ger ingen
 * fältdel, och inga transaktioner ger inga summor.
 */
it('ritar bara de delar som har innehåll', function () {
    $rutan = kartforhandsvisningMall('components/ItemPreview.vue');

    expect($rutan)->toContain('v-if="fieldRows.length > 0"')
        ->toContain('v-if="attachments > 0"')
        ->toContain('v-if="financeCount > 0"')
        ->toContain("t('item.preview.no_tasks')")
        // Fälten är text, och ett textvärde med en länk ritas av LinkedText
        // (M134 · issue 648 · [[ADR-0120 Länkar mellan items i fler fält]]
        // § 4) — ingen Inertia-länk och ingen `v-html`.
        ->toContain('data-item-preview-fields');

    // Fältdelen har ingen navigationslänk; en itemlänk i värdet ritas av
    // LinkedText, som inte är `<Link`.
    preg_match('~<section v-if="fieldRows\.length > 0".*?</section>~s', $rutan, $träff);
    $faltdelen = $träff[0] ?? '';

    expect($faltdelen)->not->toBe('')
        ->and($faltdelen)->not->toMatch('/<Link\b/')
        ->and($faltdelen)->not->toContain('v-html')
        ->and($faltdelen)->toContain('<LinkedText')
        ->and($faltdelen)->toContain('truncate');
});

/*
 * Klart när: summorna står per valuta och läggs aldrig ihop.
 *
 * Servern skickar `totals` som en post per valuta (issue 574), och rutan
 * ritar varje post för sig — den summerar aldrig över listan.
 */
it('ritar summorna per valuta och lägger aldrig ihop dem', function () {
    $rutan = kartforhandsvisningKod('components/ItemPreview.vue');

    expect($rutan)->toContain('v-for="total in financeTotals"')
        ->toContain('formatAmount(total.expenses, total.currency)')
        ->toContain('formatAmount(total.income, total.currency)')
        ->and($rutan)->not->toContain('reduce(');
});

/*
 * Klart när: utan uppgifter står *No scheduled tasks*, och ingen text säger att
 * itemet är skött.
 */
it('säger No scheduled tasks utan uppgifter och aldrig att itemet är skött', function () {
    $rutan = kartforhandsvisningKod('components/ItemPreview.vue');

    expect(Lang::get('ui.item.preview.no_tasks', [], 'en'))->toBe('No scheduled tasks');

    expect($rutan)->toContain("t('item.preview.no_tasks')");
    // Ingen *On track* och ingen annan påstådd status i rutan.
    expect($rutan)->not->toContain('On track');
    expect($rutan)->not->toContain('on_track');
});

/*
 * Klart när: länkarna leder till itemets sida och till `?tab=schedules`,
 * `?tab=attachments`, `?tab=costs` och `?tab=history`. Reservdatumet är ingen
 * länk.
 */
it('länkar till itemets sida och dess flikar men inte till reservdatumet', function () {
    $rutan = kartforhandsvisningKod('components/ItemPreview.vue');

    expect($rutan)->toContain(':href="itemHref"')
        ->toContain('?tab=schedules')
        ->toContain('?tab=attachments')
        ->toContain('?tab=costs')
        ->toContain('?tab=history');

    // Utan en händelse står *Updated* i en span, utanför varje länk.
    expect($rutan)->toContain('t(\'item.preview.updated\'')
        ->toContain('<span v-else class="text-ink-muted">{{ updatedText }}</span>');

    // Aktivitetslänken ritas bara när det finns en händelse.
    expect($rutan)->toContain('v-if="activity !== null"');
});

/*
 * Klart när: live-regionen ligger i kartans komponent och skriver en mening när
 * rutan laddats för noden med fokus, men inte för en nod som har lämnats.
 */
it('har live-regionen i kartan och skriver bara för noden som har fokus', function () {
    foreach (['components/ItemGraph.vue', 'components/ItemMap.vue'] as $yta) {
        $kod = kartforhandsvisningKod($yta);

        expect($kod)->toContain('aria-live="polite"')
            ->toContain('data-item-preview-live')
            ->toContain('{{ previewAnnouncement }}');
    }

    $komposabel = kartforhandsvisningKod('composables/useItemPreview.js');

    expect($komposabel)->toContain('const LOADING_ANNOUNCE_DELAY = 1000;')
        ->toContain('focusedUlid.value !== ulid')
        ->toContain('announcedFor.value === ulid')
        ->toContain("t('item.preview.summary_none')")
        ->toContain("t('item.preview.summary'")
        ->toContain("t('item.preview.loading')")
        ->toContain("t('item.preview.error')");
});

/*
 * Klart när: rutan har `aria-busy` medan den hämtar, och skelettraderna är
 * `aria-hidden`.
 */
it('bär aria-busy medan den hämtar och gömmer skelettraderna för skärmläsaren', function () {
    $rutan = kartforhandsvisningMall('components/ItemPreview.vue');

    expect($rutan)->toContain(':aria-busy="loading ? \'true\' : \'false\'"')
        ->toContain('v-else-if="loading"')
        ->toContain('data-item-preview-skeleton')
        ->toContain('aria-hidden="true"');
});

/*
 * Klart när: Escape stänger en öppen ruta och stoppar händelsen. Med en stängd
 * ruta går händelsen vidare.
 */
it('stänger rutan med Escape även när fokus står utanför kartan', function () {
    $komposabel = kartforhandsvisningKod('composables/useItemPreview.js');

    /*
     * Tangenten fångas på fönstret i fångstfasen. Vid ren mushovring ligger
     * fokus utanför kartan, och en `@keydown` på kartans rot ser den aldrig —
     * så lyssnaren får inte längre sitta där. Den ska bara vara registrerad
     * medan en ruta är öppen.
     */
    expect($komposabel)->toContain("window.addEventListener('keydown', onEscape, true)")
        ->toContain("window.removeEventListener('keydown', onEscape, true)")
        ->toContain('watch(active')
        ->toContain("if (event.key !== 'Escape' || active.value === null)")
        ->toContain("event.target?.closest?.('dialog[open]')")
        ->toContain('event.preventDefault()')
        ->toContain('event.stopPropagation()')
        ->toContain('close()');

    // Ingen av kartorna fångar tangenten på sin rot.
    foreach (['components/ItemGraph.vue', 'components/ItemMap.vue'] as $yta) {
        expect(kartforhandsvisningKod($yta))->not->toContain('onPreviewKeydown');
    }
});

/*
 * Klart när: texterna står i `lang/en/ui.php`, och `SprakTest` är grön.
 */
it('hämtar rutans ord ur ui.php', function () {
    $nycklar = [
        'no_tasks',
        'tasks_scope',
        'attachments',
        'attachments_one',
        'transactions',
        'transactions_one',
        'updated',
        'error',
        'loading',
        'summary_group',
        'summary',
        'summary_none',
    ];

    foreach ($nycklar as $nyckel) {
        $mening = Lang::get("ui.item.preview.{$nyckel}", [], 'en');

        expect($mening)->not->toBe("ui.item.preview.{$nyckel}", "ui.item.preview.{$nyckel} saknas");
        expect(trim((string) $mening))->not->toBe('');
    }

    expect(Lang::get('ui.item.preview.error', [], 'en'))->toBe('Preview could not be loaded')
        ->and(Lang::get('ui.item.preview.loading', [], 'en'))->toBe('Loading preview…')
        ->and(Lang::get('ui.item.preview.summary_none', [], 'en'))->toBe('No scheduled tasks.');

    // Gruppnamnen är uppgiftslistans egna ord, inte en andra uppsättning.
    $rutan = kartforhandsvisningKod('components/ItemPreview.vue');

    expect($rutan)->toContain('t(`todo.group.${group}`)');
});

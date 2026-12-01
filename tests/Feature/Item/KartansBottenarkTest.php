<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * M115 · issue 577 — bottenarket och rutans tangentbordsläge, se
 * [[ADR-0110 Kartans förhandsvisning]] § 10–13 och [[ADR-0111 Kartan i
 * helskärm]] § 6 och 7, resources/js/components/ItemPreviewSheet.vue,
 * ItemPreview.vue, ItemGraph.vue, ItemMap.vue, ItemMapNode.vue och
 * resources/js/composables/useItemPreview.js.
 *
 * **Det som prövas här är formen.** Att ett tryck med en touchpekare
 * verkligen öppnar arket, att fokusfällan håller, och att skärmläsaren inte
 * läser sammanfattningen igen kräver en webbläsare och står i PR-kroppens
 * handprov. Det som går att avgöra på serversidan är att pekartypen — och
 * bara den — avgör, att musens väg är orörd, att Escape-ordningen står i
 * källkoden och att texterna finns i ui.php.
 *
 * Kommentarer rensas bort före varje källkodsprov, som i grannfilerna.
 *
 * Hjälparna har prefixet `bottenark` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/** En fil under resources/js utan kommentarer. */
function bottenarkKod(string $fil): string
{
    $kod = File::get(resource_path("js/{$fil}"));
    $kod = (string) preg_replace('~/\*.*?\*/~s', '', $kod);
    $kod = (string) preg_replace('~<!--.*?-->~s', '', $kod);

    return (string) preg_replace('~^[ \t]*//.*$~m', '', $kod);
}

/** Mallen i en SFC, utan kommentarer. */
function bottenarkMall(string $fil): string
{
    preg_match('~<template>(.*)</template>~s', bottenarkKod($fil), $träff);

    return $träff[1] ?? '';
}

/** Kroppen av en namngiven funktion, till nästa rad som börjar med `}`. */
function bottenarkFunktion(string $fil, string $namn): string
{
    $kod = bottenarkKod($fil);
    $start = strpos($kod, "function {$namn}(");

    expect($start)->not->toBeFalse("{$fil} har ingen {$namn}");

    preg_match('~^\}~m', substr($kod, (int) $start), $slut, PREG_OFFSET_CAPTURE);

    return substr($kod, (int) $start, ($slut[0][1] ?? 0) + 1);
}

/*
 * Klart när: ett tryck med `pointerType` `touch` eller `pen` på en nod eller
 * ett kort öppnar `ItemPreviewSheet` och följer inte länken.
 */
it('öppnar arket på en touchpekare och hindrar länken', function () {
    // Grafen: pekartypen sparas på pointerdown och läses i `go`.
    $grafen = bottenarkKod('components/ItemGraph.vue');

    expect($grafen)->toContain("pointerType = event.pointerType || 'mouse';")
        ->toContain("pointerType === 'touch' || pointerType === 'pen'")
        ->toContain('previewOpenSheet(node, event.currentTarget);')
        ->toContain('event.preventDefault();');

    // Kortet: en fångstlyssnare på raden hinner före Inertias länkhanterare,
    // och bara ett klick inuti kortets länk räknas — inte ögat eller plusmenyn.
    $noden = bottenarkKod('components/ItemMapNode.vue');

    expect($noden)->toContain("pointerType = event.pointerType || 'mouse';")
        ->toContain("(type !== 'touch' && type !== 'pen')")
        ->toContain("root.value?.addEventListener('click', onCapturedClick, true)")
        ->toContain('event.stopPropagation();')
        ->toContain("emit('preview-tap', { node: previewPayload.value, element: card });")
        ->toContain("closest?.('a[data-map-node]')");

    // Kartan äger det enda arket och kopplar ihop händelsen.
    $kartan = bottenarkKod('components/ItemMap.vue');

    expect($kartan)->toContain("'preview-tap': onPreviewTap,")
        ->toContain('previewOpenSheet(node, element);')
        ->toContain('<ItemPreviewSheet')
        ->toContain(':centre-href="previewNode.href ?? null"')
        ->toContain('@close="previewCloseSheet"');
});

/*
 * Klart när: ett musklick gör samma sak som före issuen, och en panorering som
 * slutar på en nod öppnar inget ark.
 */
it('lämnar musen och panoreringen som förut', function () {
    $gå = bottenarkFunktion('components/ItemGraph.vue', 'go');

    // Dragspärren ligger före pekarvalet: en panorering som slutar på en nod
    // returnerar innan arket kan öppnas.
    $drag = strpos($gå, 'if (dragged)');
    $touch = strpos($gå, "pointerType === 'touch'");

    expect($drag)->not->toBeFalse()
        ->and($touch)->not->toBeFalse()
        ->and((int) $drag)->toBeLessThan((int) $touch);

    // Musens väg är kvar: navigeringen sker när pekaren inte är touch/pen.
    expect($gå)->toContain('router.visit(href);');

    // Klicket från tangentbordet (detail 0) är ingen touch och nollställer
    // bara dragflaggan.
    expect($gå)->toContain('if (event.detail === 0)');
});

/*
 * Klart när: noder och kort bär `aria-keyshortcuts="Shift+F10"`, och
 * Shift+F10 och `ContextMenu` öppnar läget. Shift+Enter och Ctrl+Enter
 * lämnas åt webbläsaren.
 */
it('öppnar läget med Shift+F10 och Menu-tangenten', function () {
    $grafen = bottenarkKod('components/ItemGraph.vue');

    expect($grafen)->toContain('aria-keyshortcuts="Shift+F10"')
        ->toContain('@keydown="onNodeKeydown($event, node)"');

    $grafensTangent = bottenarkFunktion('components/ItemGraph.vue', 'onNodeKeydown');

    expect($grafensTangent)->toContain("event.key !== 'ContextMenu'")
        ->toContain("event.key === 'F10' && event.shiftKey")
        ->toContain('event.preventDefault();')
        ->toContain('previewOpenInteractive(node, event.currentTarget);');

    $noden = bottenarkKod('components/ItemMapNode.vue');

    expect($noden)->toContain(":aria-keyshortcuts=\"href ? 'Shift+F10' : undefined\"")
        ->toContain('@keydown="onCardKeydown"');

    $kortetsTangent = bottenarkFunktion('components/ItemMapNode.vue', 'onCardKeydown');

    expect($kortetsTangent)->toContain("event.key !== 'ContextMenu'")
        ->toContain("event.key === 'F10' && event.shiftKey")
        ->toContain('event.preventDefault();')
        ->toContain("emit('preview-interactive', { node: previewPayload.value, element: event.currentTarget });");

    // Enter, Shift+Enter och Ctrl+Enter hanteras inte av kartan.
    foreach ([$grafensTangent, $kortetsTangent] as $hanterare) {
        expect($hanterare)->not->toContain("'Enter'");
    }

    // Klicket med Shift eller Ctrl lämnas orört: inget preventDefault före
    // vakten, så webbläsaren får öppna den nya fliken/fönstret.
    expect(bottenarkFunktion('components/ItemGraph.vue', 'go'))
        ->toContain('event.metaKey || event.ctrlKey || event.shiftKey || event.altKey');

    $kartan = bottenarkKod('components/ItemMap.vue');

    expect($kartan)->toContain("'preview-interactive': onPreviewInteractive,")
        ->toContain('previewOpenInteractive(node, element);');
});

/*
 * Klart när: läget är `role="dialog"` med `aria-labelledby` och utan
 * `aria-modal` och `aria-describedby`. Fokus flyttas till den första åtgärden,
 * och Tab stannar i rutan.
 */
it('gör läget till en icke-modal dialog med fokusfällning', function () {
    $rutan = bottenarkKod('components/ItemPreview.vue');
    $mallen = bottenarkMall('components/ItemPreview.vue');

    expect($rutan)->toContain(":role=\"interactive ? 'dialog' : null\"")
        ->toContain(':aria-labelledby="interactive ? nameId : null"')
        ->toContain('const nameId = `item-preview-name-${useId()}`;')
        ->toContain('@keydown="onKeydown"')
        ->toContain('data-item-preview-actions')
        ->toContain("t('item.preview.open_item')")
        ->toContain("t('item.preview.centre_here')");

    // Namnet är dialogens namn, och sammanfattningen upprepas inte.
    expect($mallen)->toContain(':id="nameId"')
        ->and($rutan)->not->toContain('aria-modal')
        ->and($rutan)->not->toContain('aria-describedby');

    // Fokus till den första åtgärden.
    expect($rutan)->toContain('function focusFirstAction()')
        ->toContain('nextTick(focusFirstAction)')
        ->toContain('[data-item-preview-actions] a');

    // Tab och Shift+Tab hålls kvar i rutan.
    $tangent = bottenarkFunktion('components/ItemPreview.vue', 'onKeydown');

    expect($tangent)->toContain("event.key !== 'Tab'")
        ->toContain('event.shiftKey && (current === first')
        ->toContain('last.focus();')
        ->toContain('first.focus();')
        ->toContain('event.preventDefault();');
});

/*
 * Klart när: Escape stänger i ordningen läget, arket, rutan och helskärmen,
 * ett lager per tryck, och fokus återställs efter varje steg.
 */
it('stänger ett lager i taget och lämnar tillbaka fokus till noden', function () {
    $komposabel = bottenarkKod('composables/useItemPreview.js');

    $avvisa = bottenarkFunktion('composables/useItemPreview.js', 'dismissTopLayer');

    $interaktivt = strpos($avvisa, "mode.value === 'interactive'");
    $arket = strpos($avvisa, "mode.value === 'sheet'");
    $rutan = strpos($avvisa, 'if (active.value !== null)');

    expect($interaktivt)->not->toBeFalse()
        ->and($arket)->not->toBeFalse()
        ->and($rutan)->not->toBeFalse()
        ->and((int) $interaktivt)->toBeLessThan((int) $arket)
        ->and((int) $arket)->toBeLessThan((int) $rutan);

    // Fokus tillbaka till noden varje steg, och händelsen stoppas.
    expect($avvisa)->toContain('focusAnchor();')
        ->toContain('return true;');

    $escape = bottenarkFunktion('composables/useItemPreview.js', 'onEscape');

    expect($escape)->toContain('if (! dismissTopLayer())')
        ->toContain('event.preventDefault();')
        ->toContain('event.stopPropagation();');

    // Arket stänger sig självt och lämnar fokus till noden.
    expect($komposabel)->toContain('function closeSheet()')
        ->toContain('focusAnchor();');

    // Helskärmen ligger under allt: den ser bara Escape när inget av de tre
    // lagren är öppet, eftersom `useItemPreview` stoppar händelsen.
    $fullskarm = bottenarkKod('components/ItemMapFullscreen.vue');

    expect($fullskarm)->toContain("emit('close')")
        ->toContain('event.defaultPrevented');
});

/*
 * Klart när: live-regionen töms när läget öppnas och får ingen ny
 * sammanfattning medan läget är öppet. *Preview loaded* skrivs en gång när
 * läget öppnats före svaret.
 */
it('tystar sammanfattningen medan läget är öppet och säger Preview loaded en gång', function () {
    $komposabel = bottenarkKod('composables/useItemPreview.js');

    // Öppningen tömmer regionen.
    expect(bottenarkFunktion('composables/useItemPreview.js', 'openSheet'))
        ->toContain("announcement.value = '';");

    expect(bottenarkFunktion('composables/useItemPreview.js', 'openInteractive'))
        ->toContain("announcement.value = '';");

    // Sammanfattningen skrivs bara i hovringsläget.
    expect(bottenarkFunktion('composables/useItemPreview.js', 'maybeAnnounce'))
        ->toContain("if (mode.value !== 'hover')");

    // Det interaktiva läget öppnat före svaret: en mening, en gång.
    expect($komposabel)->toContain('let loadedAnnounced = false;')
        ->toContain('loadedAnnounced = true;')
        ->toContain("t('item.preview.loaded')")
        ->toContain("if (mode.value === 'interactive')")
        ->toContain('if (! loadedAnnounced)');

    // *Loading preview…* och felet hör till hovringsrutan, inte läget.
    expect($komposabel)->toContain("mode.value === 'hover' && focusedUlid.value === ulid");

    // Dialogen bär `aria-busy` medan den hämtar.
    expect(bottenarkMall('components/ItemPreview.vue'))
        ->toContain(':aria-busy="loading ? \'true\' : \'false\'"');
});

/*
 * Klart när: arket ritar samma `ItemPreview`, med *Open item* som
 * huvudåtgärd och *Centre here* som andra, och stängs av Close, ett tryck
 * utanför och ett drag nedåt.
 */
it('ritar samma ruta i arket med de två åtgärderna och de fyra vägarna ut', function () {
    $arket = bottenarkKod('components/ItemPreviewSheet.vue');
    $mallen = bottenarkMall('components/ItemPreviewSheet.vue');

    expect($arket)->toContain("import ItemPreview from './ItemPreview.vue'")
        ->toContain('embedded')
        ->toContain('data-item-preview-sheet')
        ->toContain('role="dialog"')
        ->toContain("t('item.preview.sheet')")
        ->toContain("t('item.preview.close')")
        ->toContain("t('item.preview.open_item')")
        ->toContain("t('item.preview.centre_here')");

    // *Open item* är itemets sida och *Centre here* nodens adress.
    expect($mallen)->toContain(':href="itemHref"')
        ->toContain(':href="centreHref"');

    // Close och ett tryck utanför säger `close`; Escape ägs av komposabeln.
    expect(substr_count($mallen, "@click=\"emit('close')\""))->toBe(2);

    // Draget nedåt stänger över tröskeln.
    expect($arket)->toContain('const CLOSE_DRAG = 80;')
        ->toContain('@pointerdown="dragStart"')
        ->toContain('@pointermove="dragMove"')
        ->toContain('@pointerup="dragEnd"')
        ->toContain('dragOffset.value >= CLOSE_DRAG')
        ->toContain("emit('close');");
});

/*
 * Klart när: texterna står i `lang/en/ui.php`, och `SprakTest` är grön.
 */
it('hämtar arkets och lägets ord ur ui.php', function () {
    expect(Lang::get('ui.item.preview.open_item', [], 'en'))->toBe('Open item')
        ->and(Lang::get('ui.item.preview.centre_here', [], 'en'))->toBe('Centre here')
        ->and(Lang::get('ui.item.preview.close', [], 'en'))->toBe('Close')
        ->and(Lang::get('ui.item.preview.sheet', [], 'en'))->toBe('Item preview')
        ->and(Lang::get('ui.item.preview.loaded', [], 'en'))->toBe('Preview loaded');
});

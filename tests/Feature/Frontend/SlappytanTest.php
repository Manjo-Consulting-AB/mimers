<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 1999 · [[M118 Släppytan som alltid syns]] · itemets Documents-flik.
 * Se [[ADR-0074 Registrering i vyn]] § Tillägg 2026-12-01: släppytan på
 * Documents.
 *
 * **Källkodsprov, som resten av ytans prov.** Släpp, markeringen och
 * tangentbordsfokus sker i webbläsaren, och sviten har ingen. Provet läser
 * därför källan och prövar formen: att hela ytan är filväljarens `<label>`,
 * att fältet är dolt men kvar, att `dragging` sätts och nollställs med en
 * räknare, att `autoStart` startar kön utan knapp, och att fliken fokuserar
 * ytan när plusknappen, plusmenyn eller `N` landar där med `create=1`.
 *
 * Det som kräver en webbläsare — att ett klick var som helst öppnar väljaren,
 * att fokusringen syns, och att släppet startar en riktig uppladdning — står
 * i PR-kroppen.
 *
 * Hjälparna har prefixet `slapp` — Pest lägger alla testfiler i samma
 * namnrum när hela sviten körs.
 */

function slappKod(string $sokvag): string
{
    return File::get(resource_path("js/components/{$sokvag}"));
}

it('gör hela släppytan till en label för filfältet med fältet sr-only', function () {
    $kod = slappKod('AttachmentUploadQueue.vue');

    // Ytan är etiketten, och `for` binder den till fältet (GenomgangTest
    // kräver `for` på varje label).
    expect($kod)->toMatch('/<label\b[^>]*\bfor="attachment-file"/s');

    // Fältet är kvar med samma id, name, multiple och @change — den väg som
    // alltid fungerar (issue 60 Beslut 3) — men är visuellt dolt.
    expect($kod)->toContain('id="attachment-file"')
        ->toContain('name="file"')
        ->toContain('multiple')
        ->toContain('@change="onSelect"')
        ->toContain('class="sr-only"');

    // Hela ytan är klickbar och minst 44 px, och fokusringen syns på ytan
    // när det dolda fältet har fokus.
    expect($kod)->toContain('cursor-pointer')
        ->toContain('min-h-11')
        ->toContain('focus-within:ring-2');
});

it('sätter dragging på dragenter och nollställer på dragleave och drop', function () {
    $kod = slappKod('AttachmentUploadQueue.vue');

    expect($kod)->toContain('const dragging = ref(false)')
        ->toContain('@dragenter.prevent="onDragEnter"')
        ->toContain('@dragleave.prevent="onDragLeave"')
        ->toContain('@drop.prevent="onDrop"')
        ->toContain('dragging.value = true')
        ->toContain('dragging.value = false');

    // Räknaren: ytans barn släcker inte markeringen, för `dragenter` räknar in
    // och `dragleave` räknar ut till noll.
    expect($kod)->toContain('dragDepth += 1')
        ->toContain('dragDepth - 1');

    // Klasserna byter till accentens roller medan `dragging` är sann.
    expect($kod)->toContain("dragging ? 'border-accent bg-accent-soft'");
});

it('startar kön direkt med autoStart och ritar då ingen Upload-knapp', function () {
    $kod = slappKod('AttachmentUploadQueue.vue');

    expect($kod)->toContain('autoStart: { type: Boolean, default: false }');

    // Ett släpp eller ett val hamnar i `enqueue()`, och med `autoStart`
    // startar kön där — utan att användaren trycker på något mer. Vakten mot
    // `running` hindrar en andra kedja medan en POST är i luften: Inertia
    // avbryter det pågående besöket när ett nytt startar, och den väntande
    // filen plockas i stället upp av den pågående kedjans `next()`. Ett stopp
    // nollställer `running` i `stop()`, så nästa släpp återupptar kön.
    expect($kod)->toContain('if (props.autoStart && !running.value) {')
        ->toContain('submit();')
        ->toContain('running.value = false;');

    // Knappen ritas bara när `autoStart` är falsk. Utan propen beter sig kön
    // som i dag.
    expect($kod)->toContain('<UiButton v-if="!autoStart"');

    // Transaktionens dialog och containerns Documents-flik skickar inte
    // propen och behåller därför *Upload*.
    expect(File::get(resource_path('js/components/TransactionDocuments.vue')))->not->toContain('auto-start')
        ->and(File::get(resource_path('js/pages/Containers/Documents.vue')))->not->toContain('auto-start');
});

it('ritar kön direkt före listan bakom can.create och med auto-start', function () {
    $kod = slappKod('ItemAttachmentSection.vue');
    $mall = substr($kod, strpos($kod, '<template>'));

    expect($mall)->not->toContain('<InlineCreate');

    $ko = strpos($mall, '<AttachmentUploadQueue');
    $lista = strpos($mall, '<ul v-else');

    expect($ko)->not->toBeFalse();
    expect($lista)->not->toBeFalse();
    expect($ko)->toBeLessThan($lista);

    expect($mall)->toMatch('/<AttachmentUploadQueue\s+v-if="can\.create"/')
        ->and($mall)->toContain('auto-start')
        ->and($mall)->toContain('ref="queue"');
});

it('fokuserar filfältet och rullar fram ytan när fliken öppnas med create=1', function () {
    $sektion = slappKod('ItemAttachmentSection.vue');

    // `startOpen` (adressen create=1, plusmenyn och snabbknapparna), `N` via
    // menyn och tomt lägets *Add document* går alla genom `focusForm`.
    expect($sektion)->toMatch('/function focusForm\(\) \{\s*nextTick\(\(\) => queue\.value\?\.focus\(\)\);\s*\}/')
        ->and($sektion)->toMatch('/watch\(\s*\(\) => props\.startOpen,.*?focusForm\(\);.*?immediate: true/s')
        ->and($sektion)->not->toContain('createOpen');

    // Fokus hamnar i fältet, och ytan rullas fram bara när den inte redan
    // syns (`block: 'nearest'`).
    $ko = slappKod('AttachmentUploadQueue.vue');

    expect($ko)->toContain('defineExpose({ focus })')
        ->toContain('fileInput.value?.focus()')
        ->toContain("scrollIntoView({ block: 'nearest' })");
});

it('säger att hela ytan går att klicka på', function () {
    expect(Lang::get('ui.item.attachment.dropzone', [], 'en'))
        ->toBe('Drag files here, or click to choose.');
});

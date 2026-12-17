<?php

declare(strict_types=1);

/*
 * M167 · issue 2484 · [[ADR-0127 Anteckningens verktyg]] § 3. Läser
 * källfilerna och slår fast formen på helskärmsläget.
 */

function helskarmKalla(string $fil): string
{
    return file_get_contents(base_path($fil));
}

it('har en helskärmsknapp i anteckningens åtgärdsslot', function () {
    $kort = helskarmKalla('resources/js/components/ItemNotes.vue');

    expect($kort)->toContain('<template #action>')
        ->and($kort)->not->toContain('<template v-if="status !== null" #action>')
        ->and($kort)->toContain('name="fullscreen"')
        ->and($kort)->toContain("t('item.notes.fullscreen')")
        ->and($kort)->toContain('<NotesFullscreen');
});

it('flyttar innehållet med Teleport och släpper inert i alla vägar ut', function () {
    $lager = helskarmKalla('resources/js/components/NotesFullscreen.vue');

    expect($lager)->toContain('<Teleport to="body" :disabled="! fullscreen">')
        ->and($lager)->toContain(":role=\"fullscreen ? 'region' : null\"")
        ->and($lager)->toContain("setAttribute('inert', '')")
        ->and($lager)->toContain("removeAttribute('inert')")
        ->and($lager)->toContain('onBeforeUnmount(() => lock(false))')
        ->and($lager)->toContain("style.overflow = on ? 'hidden' : ''")
        ->and($lager)->not->toContain('role="dialog"')
        ->and($lager)->not->toContain('aria-modal')
        ->and($lager)->not->toMatch('/\bmd:/');
});

it('frågar efter [[-listan före helskärmen när Esc trycks', function () {
    $kort = helskarmKalla('resources/js/components/ItemNotes.vue');

    $lista = strpos($kort, 'onLinkKeydown(event)');
    $helskarm = strpos($kort, 'if (fullscreen.value) {', (int) $lista);

    expect($lista)->not->toBeFalse()
        ->and($helskarm)->toBeGreaterThan($lista);

    expect(helskarmKalla('resources/js/components/NotesFullscreen.vue'))
        ->toContain('event.defaultPrevented');
});

it('har texterna', function () {
    foreach (['fullscreen', 'exit_fullscreen', 'fullscreen_region'] as $nyckel) {
        expect(__("ui.item.notes.{$nyckel}", [], 'en'))->not->toBe("ui.item.notes.{$nyckel}");
    }
});

it('lämnar inte redigeringsläget när fokus går till helskärmsknappen eller stängknappen', function () {
    $kort = helskarmKalla('resources/js/components/ItemNotes.vue');

    expect($kort)->toContain('target === openButton.value')
        ->and($kort)->toContain("closest?.('[data-notes-fullscreen-bar]')")
        ->and(helskarmKalla('resources/js/components/NotesFullscreen.vue'))->toContain('data-notes-fullscreen-bar');
});

it('låter fältet fylla höjden i helskärm utan taket på 50 rader', function () {
    $kort = helskarmKalla('resources/js/components/ItemNotes.vue');

    expect($kort)->toContain("fullscreen ? 'min-h-0 flex-1' : 'max-h-[calc(50lh+1rem+2px)]");
});

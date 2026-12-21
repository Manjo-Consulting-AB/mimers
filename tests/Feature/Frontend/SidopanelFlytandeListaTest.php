<?php

use Illuminate\Support\Facades\File;

/*
 * M180 · Den flytande listan i den ihopfällda sidopanelen, se
 * resources/js/components/ShellFlyout.vue och
 * [[ADR-0130 Sidopanelen fälls ihop]] § Utformat av Claude.
 *
 * Provet läser KÄLLAN: komponenten ritas i webbläsaren.
 */

function flytandeKalla(string $sokvag): string
{
    return File::get(base_path($sokvag));
}

it('ritar knappen och ytan enligt beslutet', function () {
    $kod = flytandeKalla('resources/js/components/ShellFlyout.vue');

    expect($kod)
        ->toContain('aria-expanded')
        ->toContain('aria-controls')
        ->toContain('useId()')
        ->toContain('class="sr-only"')
        ->toContain(':aria-label="label"')
        ->toContain('v-if="open"')
        ->toContain('fixed inset-y-0 left-16 z-40 w-64 overflow-y-auto')
        ->toContain('bg-shell-active text-white')
        ->not->toContain('role="menu"')
        ->not->toContain('@keydown.esc');
});

it('stänger med Escape och klick utanför', function () {
    $kod = flytandeKalla('resources/js/components/ShellFlyout.vue');

    expect($kod)
        ->toContain('@keydown="onKeydown"')
        ->toContain("event.key !== 'Escape'")
        ->toContain("emit('close')")
        ->toContain('button.value?.focus()')
        ->toContain("document.addEventListener('click', onDocumentClick)")
        ->toContain("document.removeEventListener('click', onDocumentClick)");
});

it('låter layouten äga en öppen yta och stänga den vid navigering', function () {
    $kod = flytandeKalla('resources/js/layouts/AppLayout.vue');

    expect($kod)
        ->toContain('const openFlyout = ref(null)')
        ->toContain('watch(() => page.url')
        ->toContain('icon="container"')
        ->toContain('icon="favorite"')
        ->toContain('v-else-if="hasFavorites"')
        ->toContain(":load=\"openFlyout === 'containers'\"")
        ->toContain('<Link href="/containers"');
});

it('hoppar över raden Containers i ihopfällt läge', function () {
    $kod = flytandeKalla('resources/js/components/ShellSections.vue');

    expect($kod)->toContain("props.compact && section.key === 'containers'");
});

it('lägger sidopanelen över toppraden så att den flytande ytan syns', function () {
    $kod = flytandeKalla('resources/js/layouts/AppLayout.vue');

    expect(preg_match('/<aside\s+class="([^"]*)"/', $kod, $m))->toBe(1);

    $klasser = preg_split('/\s+/', $m[1]);

    expect($klasser)
        ->toContain('md:sticky')
        ->toContain('md:z-40');
});

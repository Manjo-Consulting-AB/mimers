<?php

use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Fristående ändring · beställd av Tony 2026-12-10 — växeln *In progress* på
 * en uppgiftsrad säger vad ett tryck gör när den är av, se
 * resources/js/components/TodoRow.vue och [[ADR-0052 Uppgifternas listor och
 * uppgifter utan datum]] § 1.
 *
 * Filen är ett källkodsprov och inte ett sidprov: texten, `aria-pressed` och
 * klasserna går att avgöra ur markupen, samma grepp som UppgiftsradTest och
 * ListaIWebbenTest. Raden är EN komponent som ritas på alla ytor — containerns
 * översikt och uppgiftsflik, `/tasks`, översiktspanelen och inboxen — och en
 * ändring i `TodoRow.vue` gäller därför alla ställena med flit.
 */

/*
 * Klart när: växeln visar `todo.mark_in_progress` när `inProgress` är falsk
 * och `todo.in_progress` när den är sann.
 */
it('växelns text följer tillståndet', function () {
    $rad = File::get(resource_path('js/components/TodoRow.vue'));

    expect($rad)->toMatch(
        '/inProgress\s*\?\s*t\(\'todo\.in_progress\'\)\s*:\s*t\(\'todo\.mark_in_progress\'\)/',
        'Växeln ska visa todo.in_progress när den är på och todo.mark_in_progress när den är av.',
    );
});

/*
 * Klart när: `aria-pressed="inProgress"`, klasserna och `toggleProgress` är
 * oförändrade. Skärmläsaren säger *Mark in progress, not pressed* respektive
 * *In progress, pressed*, och båda namnen innehåller den synliga texten
 * (WCAG 2.5.3).
 */
it('behåller aria-pressed, klasserna och toggleProgress', function () {
    $rad = File::get(resource_path('js/components/TodoRow.vue'));

    expect($rad)->toContain(':aria-pressed="inProgress"')
        ->toContain('@click="toggleProgress"')
        ->toContain('border-accent bg-accent-soft text-accent')
        ->toContain('border-border text-ink-muted')
        ->toContain('function toggleProgress()');
});

/*
 * Klart när: `lang/en/ui.php` har `todo.mark_in_progress` = *Mark in
 * progress*, och `todo.in_progress` är fortfarande *In progress* — den binds
 * av ListaIWebbenTest och får inte ändras.
 */
it('har mark_in_progress i katalogen och behåller in_progress', function () {
    expect(Lang::get('ui.todo.mark_in_progress', [], 'en'))->toBe('Mark in progress')
        ->and(Lang::get('ui.todo.in_progress', [], 'en'))->toBe('In progress');
});

/*
 * Kommentaren ovanför växeln säger att texten växlar och hänvisar hit, så att
 * nästa läsare ser varför knappen har två ord.
 */
it('kommentaren ovanför växeln hänvisar till issue 2281', function () {
    $rad = File::get(resource_path('js/components/TodoRow.vue'));

    expect($rad)->toContain('issue 2281');
});

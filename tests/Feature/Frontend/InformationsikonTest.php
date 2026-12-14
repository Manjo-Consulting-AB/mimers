<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2397 · M160 — hjälptexten bakom ett i ([[ADR-0124 Taggar på
 * transaktioner]] § Tillägg 2026-12-14). Beteendet bor i vyn och går bara att
 * avgöra ur källkoden. Prefixet är `ifi`.
 */

function ifiKälla(string $fil): string
{
    return File::get(resource_path("js/components/{$fil}"));
}

/* Mallen utan script-blocket och dess kommentarer. */
function ifiMall(): string
{
    preg_match('/<template>.*<\/template>/s', ifiKälla('InfoHint.vue'), $mall);

    return $mall[0] ?? '';
}

it('filterraden ritar ikonen bredvid rubriken i stället för en egen rad', function () {
    $filter = ifiKälla('TransactionFilterBar.vue');
    preg_match('/<div class="flex items-center gap-1">\s*<label for="cost-filter-tags".*?<\/label>\s*<InfoHint\b.*?\/>\s*<\/div>/s', $filter, $rad);

    expect($filter)->not->toContain('<p id="cost-filter-tags-help"');
    expect($rad[0] ?? '')->toContain(
        'id="cost-filter-tags-help"',
        ':label="t(\'container.costs.filter_tags_help_label\')"',
        ':text="t(\'container.costs.filter_tags_help\')"',
    );
});

it('väljaren beskrivs fortfarande av hjälptexten', function () {
    preg_match('/<TaxonomyPicker\b.*?\/>/s', ifiKälla('TransactionFilterBar.vue'), $picker);

    expect($picker[0] ?? '')->toContain('described-by="cost-filter-tags-help"');
});

it('ritar en namngiven knapp med ikonen info och minst 44 px tryckyta', function () {
    preg_match('/<button\b.*?<\/button>/s', ifiMall(), $knapp);

    expect($knapp[0] ?? '')->toContain(
        'type="button"',
        ':aria-label="label"',
        ':aria-expanded="visible"',
        ':aria-controls="id"',
        'before:absolute before:-inset-3.5',
        '<UiIcon name="info" :size="16" />',
    );
});

it('har alltid hjälptexten i DOM:en och döljer den med en klass', function () {
    expect(ifiMall())->toContain(':id="id"', 'role="tooltip"', ':class="{ hidden: ! visible }"', '{{ text }}');
    expect(ifiMall())->not->toContain('v-if');
    expect(ifiMall())->not->toContain('v-show');
});

it('hovrar bara för en mus', function () {
    expect(ifiKälla('InfoHint.vue'))->toContain("if (event.pointerType === 'mouse') {");
    expect(ifiMall())->toContain('@pointerenter="hover($event, true)"', '@pointerleave="hover($event, false)"');
});

it('växlar vid klick och stänger vid klick utanför och Escape', function () {
    $hint = ifiKälla('InfoHint.vue');

    expect(ifiMall())->toContain('@click="toggle"');
    expect($hint)->toContain(
        'pinned.value = true;',
        '! root.value.contains(event.target)',
        "if (event.key === 'Escape') {",
    );
});

it('tar bort lyssnarna på document före avmonteringen', function () {
    preg_match('/onBeforeUnmount\(\(\) => \{.*?\n\}\);/s', ifiKälla('InfoHint.vue'), $städning);

    expect($städning[0] ?? '')->toContain(
        "document.removeEventListener('click', onDocumentClick);",
        "document.removeEventListener('keydown', onDocumentKeydown);",
    );
});

it('har inga egna strängar för användaren', function () {
    $text = preg_replace(['/<!--.*?-->/s', '/\{\{.*?\}\}/s', '/<[^<>]*(?:"[^"]*"[^<>]*)*>/s'], '', ifiMall());

    expect(trim($text))->toBe('');
    expect(ifiMall())->not->toMatch('/\s(aria-label|title|alt|placeholder)="/');
    expect(ifiKälla('InfoHint.vue'))->not->toContain('useTranslations');
});

it('knappens namn finns på engelska', function () {
    expect(trans('ui.container.costs.filter_tags_help_label', [], 'en'))->toBe('How tag filtering works');
});

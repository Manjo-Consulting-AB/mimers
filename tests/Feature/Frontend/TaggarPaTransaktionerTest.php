<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2368 · M155 — fältet *Tags* i transaktionsformulären och taggarna på
 * raderna ([[ADR-0124 Taggar på transaktioner]] § 9). Det här går bara att
 * avgöra ur källkoden; propen prövas i
 * tests/Feature/Kostnad/TaggarITransaktionsformuletTest.php. Prefixet är `tpt`.
 */

function tptKälla(string $fil): string
{
    return File::get(resource_path("js/{$fil}"));
}

it('formuläret väljer taggar utan att kunna skapa dem', function () {
    $form = tptKälla('components/TransactionForm.vue');
    preg_match('/<TaxonomyPicker\b.*?\/>/s', $form, $picker);

    expect($picker[0] ?? '')->toContain('mode="multiple"', ':options="transactionTags"', 'v-model="form.tags"');
    expect($picker[0] ?? '')->not->toContain('can-create');
    expect($picker[0] ?? '')->not->toContain('@create');
    expect($form)->toContain("name.startsWith('tags.')");
});

it('formuläret ritar inget fält och skickar ingen lista utan taggar', function () {
    $form = tptKälla('components/TransactionForm.vue');
    preg_match('/<FormField\b[^<]*?id="cost-tags"/', $form, $field);

    expect($field[0] ?? '')->toContain('v-if="hasTags"');
    expect($form)->toContain('const hasTags = computed(() => props.transactionTags.length > 0);');
    expect($form)->toMatch('/if \(! hasTags\.value\) \{\s*delete body\.tags;\s*\}/');
});

it('redigeringen förväljer transaktionens taggar och skickar listan', function () {
    $section = tptKälla('components/ItemCostSection.vue');
    preg_match('/<TaxonomyPicker\b.*?\/>/s', $section, $picker);

    expect($section)->toContain('editForm.tags = (cost.tags ?? []).map((tag) => tag.ulid);');
    expect($picker[0] ?? '')->toContain(
        'id="cost-edit-tags"',
        'mode="multiple"',
        ':options="transactionTags"',
        'v-model="editForm.tags"',
    );
    expect($picker[0] ?? '')->not->toContain('can-create');
    expect($picker[0] ?? '')->not->toContain('@create');
});

it('redigeringen ritar inget fält och skickar ingen lista utan taggar', function () {
    $section = tptKälla('components/ItemCostSection.vue');
    preg_match('/<FormField\b[^<]*?id="cost-edit-tags"/', $section, $field);

    expect($field[0] ?? '')->toContain('v-if="transactionTags.length > 0"');
    expect($section)->toMatch('/if \(transactionTags\.value\.length > 0\) \{\s*body\.tags = \[\.\.\.editForm\.tags\];\s*\}/');
});

it('båda formulären får alternativen', function () {
    expect(tptKälla('components/ItemCostSection.vue'))->toContain(':transaction-tags="transactionTags"');
    expect(tptKälla('pages/Containers/Costs.vue'))->toContain(':transaction-tags="transactionTags"');
});

it('raderna ritar transaktionens egna taggar', function () {
    expect(tptKälla('components/ItemCostSection.vue'))->toContain('<ItemTagList :tags="cost.tags ?? []"');
    expect(tptKälla('components/TransactionTable.vue'))->toContain('<ItemTagList :tags="row.tags ?? []"');
});

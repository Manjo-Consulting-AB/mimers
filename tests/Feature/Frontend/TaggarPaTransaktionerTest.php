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

it('formuläret väljer taggar utan att kunna skapa dem och utelämnar nyckeln utan taggar', function () {
    $form = tptKälla('components/TransactionForm.vue');
    preg_match('/<TaxonomyPicker\b.*?\/>/s', $form, $picker);

    expect($picker[0] ?? '')->toContain('mode="multiple"', ':options="transactionTags"');
    expect($picker[0] ?? '')->not->toContain('can-create', '@create');
    expect($form)->toContain('delete body.tags;', "name.startsWith('tags.')");
});

it('redigeringen förväljer transaktionens taggar och skickar listan', function () {
    $section = tptKälla('components/ItemCostSection.vue');

    expect($section)->toContain(
        'editForm.tags = (cost.tags ?? []).map((tag) => tag.ulid);',
        'body.tags = [...editForm.tags];',
        'id="cost-edit-tags"',
    );
});

it('båda formulären får alternativen', function () {
    expect(tptKälla('components/ItemCostSection.vue'))->toContain(':transaction-tags="transactionTags"');
    expect(tptKälla('pages/Containers/Costs.vue'))->toContain(':transaction-tags="transactionTags"');
});

it('raderna ritar transaktionens egna taggar', function () {
    expect(tptKälla('components/ItemCostSection.vue'))->toContain('<ItemTagList :tags="cost.tags ?? []"');
    expect(tptKälla('components/TransactionTable.vue'))->toContain('<ItemTagList :tags="row.tags ?? []"');
});

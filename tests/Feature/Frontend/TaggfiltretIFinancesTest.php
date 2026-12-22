<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2369 · M155 — taggfiltret i *Finances* ([[ADR-0124 Taggar på
 * transaktioner]] § 9). Beteendet bor i vyerna och går bara att avgöra ur
 * källkoden; serverns filtrering prövas i
 * tests/Feature/Kostnad/TaggfilterTransaktionTest.php. Prefixet är `tfi`.
 */

function tfiKälla(string $fil): string
{
    return File::get(resource_path("js/{$fil}"));
}

it('filterraden väljer taggar ur propen och skickar dem som tags', function () {
    $filter = tfiKälla('components/TransactionFilterBar.vue');
    preg_match('/<TaxonomyPicker\b.*?\/>/s', $filter, $picker);

    expect($picker[0] ?? '')->toContain('id="cost-filter-tags"', 'v-model="tags"', ':options="tagChoices"', 'mode="multiple"');
    expect($picker[0] ?? '')->not->toContain('can-create');
    expect($filter)->toContain('<div v-if="showTags"')
        ->toContain('const tagChoices = computed(() => props.options.tags ?? []);')
        ->toContain('tagChoices.value.length > 0 && tagsApply.value')
        ->toContain('tags: tagsApply.value ? tags.value : []');
});

it('en laddad sida visar taggarna ur filtret som valda', function () {
    expect(tfiKälla('components/TransactionFilterBar.vue'))->toContain('tags.value = [...(filter.tags ?? [])];');
});

it('rensningen tömmer taggarna', function () {
    preg_match('/function clear\(\) \{.*?\n\}/s', tfiKälla('components/TransactionFilterBar.vue'), $clear);

    expect($clear[0] ?? '')->toContain('tags.value = [];');
});

it('sidlänkarna på containerns Finances bär taggarna', function () {
    expect(tfiKälla('pages/Containers/Costs.vue'))->toContain("params.append('tags[]', tag);");
});

it('på /finances gäller taggarna bara med högst en och orörd container', function () {
    $filter = tfiKälla('components/TransactionFilterBar.vue');

    expect($filter)->toContain('containers.value.length <= 1')
        ->toContain('props.containerUlid !== null || sameContainers.value')
        ->toContain('tagsApply.value ? tags.value : []');
    expect(tfiKälla('pages/Finances/Index.vue'))->toContain('tags: props.tagOptions,');
});

it('ett klick på en tagg lägger till den, och en redan vald ändrar ingenting', function () {
    $filter = tfiKälla('components/TransactionFilterBar.vue');

    expect($filter)->toContain('(props.filter.tags ?? []).includes(ulid)')
        ->toContain('defineExpose({ addTag });');
    expect(tfiKälla('components/ItemTagList.vue'))->toContain("\$emit('select', tag.ulid)");
    expect(tfiKälla('components/TransactionTable.vue'))
        ->toContain(':clickable="tagsClickable"')
        ->toContain('@select="$emit(\'tag\', $event)"');
    expect(tfiKälla('pages/Containers/Costs.vue'))->toContain('filterBar.value?.addTag(ulid);');
    expect(tfiKälla('pages/Finances/Index.vue'))->toContain('@tag="filterBar?.addTag($event)"');
});

it('taggen är inte klickbar utan filter: flera containrar på /finances och itemets flik', function () {
    $sida = tfiKälla('pages/Finances/Index.vue');
    preg_match('/const clickableTags = computed\(.*?\n\)\);/s', $sida, $klickbara);

    expect($klickbara[0] ?? '')->toContain('props.report !== null', '(props.report.filter.container ?? []).length <= 1');
    expect($sida)->toContain(':tags-clickable="clickableTags"');
    expect(tfiKälla('components/ItemCostSection.vue'))->not->toContain('clickable');
});

it('på /finances är bara väljarens egna taggar klickbara', function () {
    expect(tfiKälla('pages/Finances/Index.vue'))->toContain('props.tagOptions.map((tag) => tag.ulid)');
    expect(tfiKälla('components/ItemTagList.vue'))
        ->toContain('props.clickable.includes(ulid)')
        ->toContain('v-if="isClickable(tag.ulid)"');
    expect(tfiKälla('components/TransactionTable.vue'))->toContain('tagsClickable: { type: [Boolean, Array]');
});

it('utan rapporten visar klicket uppgraderingsytan och adressen står kvar', function () {
    $sida = tfiKälla('pages/Containers/Costs.vue');
    preg_match('/function selectTag\(ulid\) \{.*?\n\}/s', $sida, $klick);

    expect($klick[0] ?? '')->toMatch('/if \(! props\.canReport\) \{.*upgradeBox\.value\?\.focus.*return;\s*\}/s');
    expect($klick[0] ?? '')->not->toContain('router');
    expect($sida)->toContain('ref="upgradeBox"')->toContain('tags-clickable');
});

it('hjälptexten säger att både transaktionens och itemets taggar räknas', function () {
    expect(trans('ui.container.costs.filter_tags', [], 'en'))->toBe('Tags');
    expect(trans('ui.container.costs.filter_tags_help', [], 'en'))->toContain('transaction itself or its item');
    expect(tfiKälla('components/TransactionFilterBar.vue'))->toContain("t('container.costs.filter_tags_help')");
});

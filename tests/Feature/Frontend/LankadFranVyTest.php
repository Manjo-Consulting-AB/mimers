<?php

/*
 * M167 · issue 2486 · [[ADR-0127 Anteckningens verktyg]] § 5. Kortet ritas
 * bara när listan inte är tom, och ligger direkt efter anteckningens kort.
 */

it('ritar kortet bara när listan har rader', function () {
    $kort = file_get_contents(base_path('resources/js/components/ItemBacklinks.vue'));

    expect($kort)->toContain('<UiCard v-if="props.backlinks.items.length > 0">')
        ->and($kort)->toContain("t('item.backlinks.heading')")
        ->and($kort)->toContain('v-if="props.backlinks.more"');
});

it('står direkt efter anteckningens kort på itemets sida', function () {
    $sida = file_get_contents(base_path('resources/js/pages/Containers/Items/Show.vue'));

    $anteckning = strpos($sida, '<ItemNotes');
    $lankar = strpos($sida, '<ItemBacklinks');

    expect($anteckning)->not->toBeFalse()
        ->and($lankar)->toBeGreaterThan($anteckning);
});

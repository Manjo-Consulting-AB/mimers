<?php

/*
 * Anteckningens jämförelse i versionsdialogen, ADR-0127 § 6. Repot kör inga
 * JavaScript-tester, så provet läser källan.
 */

it('imports lineDiff and draws removed and added with a sign', function () {
    $vue = file_get_contents(base_path('resources/js/components/ItemVersionDialog.vue'));

    expect($vue)
        ->toContain('support/lineDiff.js')
        ->toContain("'removed'")
        ->toContain("'added'")
        ->toContain('−')
        ->toContain('+')
        ->toContain('bg-danger-soft')
        ->toContain('bg-success-soft');
});

it('adds no dependency and keeps the limit in lineDiff', function () {
    $package = json_decode(file_get_contents(base_path('package.json')), true);
    $diff = file_get_contents(base_path('resources/js/support/lineDiff.js'));

    expect($diff)->toContain('4000000');
    expect(array_keys($package['dependencies'] ?? []))->not->toContain('diff');
    expect(array_keys($package['devDependencies'] ?? []))->not->toContain('diff');
});

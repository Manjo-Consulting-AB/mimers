<?php

declare(strict_types=1);

// Märket: symbolen bredvid namnet (issue 537).

it('har symbolfilerna byte för byte lika med valvets', function () {
    foreach (['light', 'dark'] as $tone) {
        expect(file_get_contents(public_path("images/brand/mimers-symbol-{$tone}.svg")))
            ->toBe(file_get_contents(base_path("docs/Design/Logotyp/mimers-symbol-only-{$tone}.svg")));
    }
});

it('har en favicon som byter M:ets fyllning i mörkt läge', function () {
    $svg = file_get_contents(public_path('favicon.svg'));

    expect($svg)->toContain('viewBox="0 0 154 166"')
        ->toContain('prefers-color-scheme: dark')
        ->toContain('#368FD8');
    expect(file_get_contents(resource_path('views/app.blade.php')))
        ->toContain('<link rel="icon" href="/favicon.svg" type="image/svg+xml">');
});

it('ritar märket som dekorativ bild följd av namnet', function () {
    $vue = file_get_contents(resource_path('js/components/BrandMark.vue'));

    expect($vue)->toContain('alt=""')
        ->toContain('aria-hidden="true"')
        ->toContain('mimers-symbol-${props.tone}.svg')
        ->toContain("t('common.brand')");
});

it('använder BrandMark på de sex ställena', function () {
    $js = fn (string $p) => file_get_contents(resource_path("js/{$p}"));

    expect(substr_count($js('layouts/AppLayout.vue'), '<BrandMark tone="light" />'))->toBe(2);
    expect(substr_count($js('components/AuthSplitLayout.vue'), '<BrandMark tone="light" />'))->toBe(1);
    expect(substr_count($js('components/AuthSplitLayout.vue'), '<BrandMark />'))->toBe(1);
    expect($js('components/MobileMenu.vue'))->toContain('<BrandMark />');
    // Menyn ligger på hjältens mörka yta (issue #2654).
    expect($js('components/landing/PublicHeader.vue'))->toContain('<BrandMark tone="light" />');
});

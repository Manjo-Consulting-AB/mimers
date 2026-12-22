<?php

/*
 * M182 · Utskrift: menyraden täcker inte bladet och Finances skrivs ut med
 * färgade staplar och utan kontroller. Källkodsprov — en utskrift går inte
 * att köra i Pest, så provet läser klasserna som gör jobbet.
 */

function utskriftKalla(string $path): string
{
    return file_get_contents(base_path('resources/js/'.$path));
}

it('hides the tab bar, the side panel and the top bar when printing', function () {
    expect(utskriftKalla('components/MobileTabBar.vue'))
        ->toMatch('/<nav[^>]*class="[^"]*print:hidden/s');

    $layout = utskriftKalla('layouts/AppLayout.vue');

    expect($layout)
        ->toMatch('/<aside\s+class="[^"]*print:hidden/')
        ->toContain('<header class="relative z-30 hidden border-b border-slate-200 bg-white md:block print:hidden">');
});

it('hides the controls on both Finances pages when printing', function (string $page) {
    $source = utskriftKalla($page);

    expect($source)
        ->toContain('print:hidden sm:justify-end')
        ->toContain('<FinancePrintLine')
        ->toMatch('/<nav\s+v-if="rows\.last_page > 1"\s+class="[^"]*print:hidden/');
})->with(['pages/Finances/Index.vue', 'pages/Containers/Costs.vue']);

it('hides the filter bar, the create row and the show-all button when printing', function () {
    $bar = utskriftKalla('components/TransactionFilterBar.vue');

    expect(substr_count($bar, 'print:hidden'))->toBe(2);
    expect(utskriftKalla('pages/Containers/Costs.vue'))
        ->toContain('ref="createBox" class="mt-4 print:hidden"');
    expect(utskriftKalla('components/TransactionBars.vue'))
        ->toMatch('/<button[^>]*class="[^"]*print:hidden/s');
});

it('prints the period and the currency as a text line', function () {
    expect(utskriftKalla('components/FinancePrintLine.vue'))
        ->toContain('hidden text-body text-ink print:block')
        ->toContain('period_all')
        ->toContain('{{ period }} · {{ currency }}');
});

it('keeps the bar colours when printing', function () {
    expect(utskriftKalla('components/TransactionBars.vue'))->toContain('bg-accent [print-color-adjust:exact]');
    expect(utskriftKalla('components/TransactionCategoryBreakdown.vue'))->toContain('bg-accent [print-color-adjust:exact]');

    $chart = utskriftKalla('components/TransactionTimeChart.vue');

    expect($chart)
        ->toContain('bg-accent [print-color-adjust:exact]')
        ->toContain('bg-success [print-color-adjust:exact]');
});

it('keeps cards and table rows whole across pages', function () {
    expect(utskriftKalla('components/TransactionTable.vue'))->toContain('break-inside-avoid');
    expect(utskriftKalla('pages/Finances/Index.vue'))->toContain('break-inside-avoid');
    expect(utskriftKalla('pages/Containers/Costs.vue'))->toContain('break-inside-avoid');
});

it('leaves the hero alone', function () {
    expect(utskriftKalla('components/AppHero.vue'))->not->toContain('print:');
});

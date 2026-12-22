<?php

// rott-pa-basen: ny testfil för M184, läser bara källkod.

/*
 * M184 · issue 2697: objektets sida, Dokument och Ekonomi på 390 px. Proven
 * läser källfilerna, eftersom layouten inte går att mäta i Pest; bredden på
 * skärmen kontrolleras för hand och står i PR-texten.
 */
function smalaKalla(string $fil): string
{
    return file_get_contents(base_path('resources/js/'.$fil));
}

it('låter objektets rubrik och knappar byta rad efter kolumnens bredd', function () {
    $kod = smalaKalla('pages/Containers/Items/Show.vue');

    expect($kod)->toContain('@container')
        ->and($kod)->toContain('flex-col items-start gap-3 @xl:flex-row')
        ->and($kod)->toContain('<h1 class="text-2xl font-semibold [overflow-wrap:anywhere]">');
});

it('ritar filer och kostnader som rader under md, utan overflow-x och utan dubbla celler', function () {
    foreach ([
        'pages/Containers/Documents.vue',
        'pages/Documents/Index.vue',
        'components/TransactionTable.vue',
    ] as $fil) {
        $kod = smalaKalla($fil);

        expect($kod)->toContain('max-md:block')
            ->and($kod)->toContain('max-md:flex max-md:flex-wrap')
            ->and($kod)->toContain('max-md:sr-only')
            ->and($kod)->not->toContain('overflow-x-auto')
            ->and($kod)->not->toContain('overflow-x-scroll');
    }
});

it('sätter beloppet på första raden i kostnadsraden', function () {
    $kod = smalaKalla('components/TransactionTable.vue');

    expect($kod)->toContain('max-md:order-1 max-md:min-w-0 max-md:flex-1')
        ->and($kod)->toContain('text-ink max-md:order-2');
});

it('håller beloppet i sammanfattningen på en rad och diagrammet i kortet', function () {
    expect(smalaKalla('components/FinanceStats.vue'))->toContain('break-words')
        ->and(smalaKalla('components/FinanceStats.vue'))->toContain('max-sm:whitespace-nowrap')
        ->and(smalaKalla('components/TransactionTimeChart.vue'))->toContain('grid-cols-[auto_minmax(0,1fr)]');
});

it('lägger tiden under texten i en smal notisrad', function () {
    $kod = smalaKalla('components/NotificationRow.vue');

    expect($kod)->toContain('<li class="@container')
        ->and($kod)->toContain('col-start-2')
        ->and($kod)->toContain('@md:col-start-3 @md:row-start-1');
});

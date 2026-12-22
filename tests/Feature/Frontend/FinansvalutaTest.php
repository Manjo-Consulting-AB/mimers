<?php

use Illuminate\Support\Facades\File;

/*
 * M182 · issue 819 · Finances en valuta och en period, se [[ADR-0131
 * Finances en valuta och en period]].
 *
 * `chooseCurrency()` är en ren funktion och körs i node. Resten är
 * källkodsprov, som grannfilerna: sviten har ingen webbläsare, så 375 px och
 * fokus står i PR-kroppen. Hjälparna har prefixet `finansval`.
 */

function finansvalKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/** Kör `chooseCurrency(...)` i node och ger JSON-svaret. */
function finansvalNode(string $anrop): mixed
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/financeCurrency.js'), JSON_UNESCAPED_SLASHES).').href);',
        "console.log(JSON.stringify({$anrop}));",
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return json_decode(implode("\n", $rader), true);
}

it('väljer current, sedan preferred, sedan flest transaktioner, sedan bokstavsordning', function () {
    $under = "[{currency:'USD',count:5},{currency:'SEK',count:9,income_count:1},{currency:'EUR',count:10}]";

    expect(finansvalNode("m.chooseCurrency({$under}, 'EUR', 'USD')"))->toBe('USD')
        ->and(finansvalNode("m.chooseCurrency({$under}, 'EUR', 'NOK')"))->toBe('EUR')
        ->and(finansvalNode("m.chooseCurrency({$under}, 'NOK', null)"))->toBe('EUR')
        ->and(finansvalNode("m.chooseCurrency({$under}, null, null)"))->toBe('EUR');

    // Intäkternas antal räknas med, och lika antal ger första i bokstavsordning.
    expect(finansvalNode("m.chooseCurrency([{currency:'SEK',count:5,income_count:5},{currency:'EUR',count:9}], null, null)"))->toBe('SEK')
        ->and(finansvalNode("m.chooseCurrency([{currency:'SEK',count:4},{currency:'EUR',count:4},{currency:'DKK',count:4}], null, null)"))->toBe('DKK');
});

it('ger null för ett tomt underlag', function () {
    expect(finansvalNode("m.chooseCurrency([], 'SEK', 'SEK')"))->toBeNull()
        ->and(finansvalNode('m.chooseCurrency(null, null, null)'))->toBeNull();
});

it('ritar väljaren och By currency bara med fler än en valuta, på båda sidorna', function () {
    $verktyg = finansvalKod('components/FinanceToolbar.vue');

    expect($verktyg)->toContain('props.currencies.length > 1')
        ->and($verktyg)->toContain('v-if="showCurrency"')
        ->and($verktyg)->toContain('v-if="canAdd"');

    foreach (['pages/Containers/Costs.vue', 'pages/Finances/Index.vue'] as $vy) {
        $kod = finansvalKod($vy);

        expect($kod)->toContain('<FinanceCurrencyTable v-if="currencies.length > 1"')
            ->and($kod)->toContain('chooseCurrency(')
            ->and($kod)->toContain(':totals="only(')
            ->and($kod)->toContain('preserve-state');
    }

    expect(finansvalKod('pages/Containers/Costs.vue'))->toContain('props.costDefaults?.currency ?? null')
        ->and(finansvalKod('pages/Finances/Index.vue'))->toContain('chooseCurrency(basis.value, null, picked.value)');
});

it('tar brickorna ur rapporten med rapport och ur de fasta talen utan', function () {
    $costs = finansvalKod('pages/Containers/Costs.vue');
    $index = finansvalKod('pages/Finances/Index.vue');

    expect($costs)->toContain('reporting.value ? props.report.totals : props.costs.totals')
        ->and($costs)->toContain(":heading=\"reporting ? null : t('container.costs.all_time')\"")
        ->and($index)->toContain('props.report !== null ? props.report.totals : props.totals')
        ->and($index)->toContain(":heading=\"report !== null ? null : t('container.costs.all_time')\"");

    // Ringen per container tas bort när rapporten finns; meddelandet står före brickorna.
    expect($index)->toContain('v-if="report === null && hasExpense"')
        ->and(strpos($index, 'report.excluded > 0'))->toBeLessThan((int) strpos($index, '<FinanceStats'));

    // Diagrammen får bara den valda valutan, ringen läser report.items med rapport.
    expect($costs)->toContain('report.items.groups')
        ->and($costs)->toContain(':totals="only(report.period.totals)"');
});

it('jämförelsen visar procent, ett streck med texten eller ingen bricka', function () {
    $brickor = finansvalKod('components/FinanceStats.vue');

    expect($brickor)->toContain('comparison !== null && compared !== null')
        ->and($brickor)->toContain('compared.percent !== null')
        ->and($brickor)->toContain('&ndash;')
        ->and($brickor)->toContain("t('container.costs.nothing_to_compare')")
        ->and($brickor)->toContain('hasIncome')
        ->and($brickor)->toContain('grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4')
        ->and($brickor)->toContain('whitespace-nowrap');
});

it('perioden är en select som skickar förvalet direkt, håller 12m utanför adressen och visar datumfälten för Custom dates', function () {
    $filter = finansvalKod('components/TransactionFilterBar.vue');

    foreach (['month', 'year', '12m', 'all', 'custom'] as $varde) {
        expect($filter)->toContain("value=\"{$varde}\"");
    }

    expect($filter)->toContain('@change="chooseRange"')
        ->and($filter)->toContain('v-if="range === \'custom\'"')
        ->and($filter)->toContain("values.range !== '12m'")
        ->and($filter)->toContain('params.range = values.range')
        ->and(substr_count($filter, 'router.get('))->toBe(1);

    // Förvalet behåller de tillämpade filtren, inte det utkast som står i fälten.
    preg_match('/function chooseRange\(\) \{(.*?)\n\}/s', $filter, $val);

    expect($val[1] ?? '')->toContain('applied.item')
        ->and($val[1])->toContain('applied.tags')
        ->and($val[1])->not->toContain('item.value');
});

it('filtren är hopfällda utan aktiva filter och öppna med antalet i rubriken annars', function () {
    $filter = finansvalKod('components/TransactionFilterBar.vue');

    expect($filter)->toContain(':open="filtersOpen"')
        ->and($filter)->toContain('ref(activeCount.value > 0)')
        ->and($filter)->toContain("t('container.costs.filters_count', { count: activeCount })")
        ->and($filter)->toContain("t('container.costs.filters')");

    // Perioden räknas inte: räknaren läser bara de sex filtren.
    preg_match('/const activeCount = computed\(\(\) => \{(.*?)\n\}\);/s', $filter, $rakna);

    expect($rakna[1] ?? '')->toContain('kind')
        ->and($rakna[1])->toContain('container')
        ->and($rakna[1])->toContain('category')
        ->and($rakna[1])->toContain('tags')
        ->and($rakna[1])->toContain('item')
        ->and($rakna[1])->toContain('counterparty')
        ->and($rakna[1])->not->toContain('range')
        ->and($rakna[1])->not->toContain('from');
});

it('Add cost och plusknappen anropar samma funktion och kontrollerna har min-h-11', function () {
    $costs = finansvalKod('pages/Containers/Costs.vue');

    expect($costs)->toContain('onRequest(openCreate)')
        ->and($costs)->toContain('@update:model-value="picked = $event"')
        ->and($costs)->toContain('@add="openCreate"')
        ->and($costs)->toContain(':can-add="items.length > 0"');

    foreach (['FinanceToolbar', 'TransactionFilterBar'] as $komponent) {
        expect(finansvalKod("components/{$komponent}.vue"))->toContain('min-h-11');
    }
});

it('ritar kategorin under itemets namn och väljaren filtrerar inte tabellen', function () {
    $tabell = finansvalKod('components/TransactionTable.vue');

    expect($tabell)->toContain('v-if="row.item.category"')
        ->and($tabell)->toContain('text-meta')
        ->and(finansvalKod('pages/Containers/Costs.vue'))->toContain(':rows="rows.data"');
});

it('rör varken hjälten, UiTabs eller lägger till en flikrad', function () {
    foreach (['pages/Containers/Costs.vue', 'pages/Finances/Index.vue'] as $vy) {
        expect(finansvalKod($vy))->not->toContain('<UiTabs');
    }
});

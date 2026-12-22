<?php

use Illuminate\Support\Facades\File;

/*
 * Issue 2647 · Finances blir läsbar, se [[ADR-0131 Finances en valuta och en
 * period]] § Diagrammen. De rena funktionerna i financeChart.js körs i node;
 * komponenterna prövas som källkod. Hjälparna har prefixet `finDiagram`.
 */

function finDiagramNode(string $skript): mixed
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/financeChart.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return json_decode(implode("\n", $rader), true);
}

function finDiagramKalla(string $sokvag): string
{
    return (string) File::get(resource_path("js/{$sokvag}"));
}

it('fillMonths fyller luckor och klarar ett årsskifte', function () {
    $perioder = finDiagramNode(<<<'JS'
const g = (p) => ({ key: { period: p }, totals: [{ currency: 'SEK', amount: 5, count: 1 }] });
const out = m.fillMonths([g('2026-11'), g('2027-02')], '2026-11-01', '2027-02-28');
console.log(JSON.stringify(out.map((x) => [x.key.period, x.totals.length])));
JS);

    expect($perioder)->toBe([['2026-11', 1], ['2026-12', 0], ['2027-01', 0], ['2027-02', 1]]);
});

it('fillMonths ersätter en öppen gräns och tål en tom lista', function () {
    $svar = finDiagramNode(<<<'JS'
const g = (p) => ({ key: { period: p }, totals: [{ currency: 'SEK', amount: 5, count: 1 }] });
const open = m.fillMonths([g('2026-03'), g('2026-05')], null, null).map((x) => x.key.period);
const halfOpen = m.fillMonths([g('2026-03'), g('2026-05')], '2026-02-01', null).map((x) => x.key.period);
console.log(JSON.stringify({ open, halfOpen, empty: m.fillMonths([], '2026-01-01', '2026-03-01') }));
JS);

    expect($svar['open'])->toBe(['2026-03', '2026-04', '2026-05'])
        ->and($svar['halfOpen'])->toBe(['2026-02', '2026-03', '2026-04', '2026-05'])
        ->and($svar['empty'])->toBe([]);
});

it('categoryRows ger trädordning, nivåer, Other sist och tar bort nollor', function () {
    $rader = finDiagramNode(<<<'JS'
const row = (ulid, name, parent, amount) => ({ key: { ulid, name, parent }, totals: [{ currency: 'SEK', amount, count: 1 }] });
const groups = [
  row('a', 'Small', null, 100),
  row('b', 'Engine', null, 800),
  row('c', 'Cooling', 'b', 500),
  row('d', 'Impeller', 'c', 300),
  row('e', 'Orphan', 'gone', 200),
  row('z', 'Zero', null, 0),
  { key: null, totals: [{ currency: 'SEK', amount: 900, count: 1 }] },
];
console.log(JSON.stringify(m.categoryRows(groups, 'SEK').map((r) => [r.name, r.level])));
JS);

    expect($rader)->toBe([
        ['Engine', 0], ['Cooling', 1], ['Impeller', 2], ['Orphan', 0], ['Small', 0], [null, 0],
    ]);
});

it('rankedRows ger de åtta största och en rest vars summa stämmer', function () {
    $svar = finDiagramNode(<<<'JS'
const mk = (n) => Array.from({ length: n }, (_, i) => ({ key: { ulid: 'u' + i, name: 'N' + i }, totals: [{ currency: 'SEK', amount: (i + 1) * 10, count: 1 }] }));
const a = m.rankedRows(mk(12), 'SEK');
const one = m.rankedRows(mk(9), 'SEK');
console.log(JSON.stringify({ rows: a.rows.length, first: a.rows[0].amount, rest: a.rest, all: a.all.length, oneRows: one.rows.length, oneRest: one.rest }));
JS);

    // 12 rader: de fyra minsta är 40+30+20+10 = 100.
    expect($svar['rows'])->toBe(8)
        ->and($svar['first'])->toBe(120)
        ->and($svar['rest'])->toBe(['count' => 4, 'amount' => 100])
        ->and($svar['all'])->toBe(12)
        ->and($svar['oneRows'])->toBe(9)
        ->and($svar['oneRest'])->toBeNull();
});

it('andelen är hela procent, <1% under en halv och saknas vid negativt belopp', function () {
    $svar = finDiagramNode(<<<'JS'
console.log(JSON.stringify([m.sharePercent(50, 200), m.sharePercent(1, 1000), m.sharePercent(-5, 100)]));
JS);

    expect($svar)->toBe([25, 0, null]);

    $barer = finDiagramKalla('components/TransactionBars.vue');
    $kategorier = finDiagramKalla('components/TransactionCategoryBreakdown.vue');

    expect($barer)->toContain('hasNegative ? null')
        ->and($kategorier)->not->toContain('sharePercent')
        ->and($kategorier)->not->toContain('finances.share');
});

it('grafen fyller bredden, har ingen text i SVG:n och månaderna som sr-only', function () {
    $graf = finDiagramKalla('components/TransactionTimeChart.vue');
    preg_match('~<svg.*?</svg>~s', $graf, $svg);

    expect($svg[0])->toContain('preserveAspectRatio="none"')
        ->and($svg[0])->toContain('aria-hidden="true"')
        ->and($svg[0])->not->toContain('<text')
        ->and($graf)->toContain('<ul class="sr-only">')
        ->and($graf)->toContain('fillMonths(');
});

it('varken Finances eller containerns flik importerar TransactionDonut', function () {
    foreach (['pages/Finances/Index.vue', 'pages/Containers/Costs.vue'] as $sida) {
        expect(finDiagramKalla($sida))->not->toContain('TransactionDonut')
            ->and(finDiagramKalla($sida))->toContain('TransactionBars');
    }
});

it('raderna har min-h-11 och långa namn bryts', function () {
    $barer = finDiagramKalla('components/TransactionBars.vue');

    expect(substr_count($barer, 'min-h-11'))->toBeGreaterThanOrEqual(2)
        ->and($barer)->toContain('break-words');
    expect(finDiagramKalla('components/TransactionCategoryBreakdown.vue'))->toContain('break-words');
});

it('itemkortet på Finances delar med utgiftstotalen, inte periodens riktningsfiltrerade total', function () {
    $index = finDiagramKalla('pages/Finances/Index.vue');

    expect($index)->toContain('<TransactionBars :totals="only(report.totals)" :groups="report.items.groups" />')
        ->and($index)->not->toContain(':totals="only(report.period.totals)" :groups="report.items.groups"');
});

<?php

use App\Models\ItemField;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;

/*
 * Issue 620 · Serien på itemets vy, se [[ADR-0115 Seriefält]] § 11.
 *
 * Sviten har ingen webbläsare. Reglerna som är rena funktioner — hur ett
 * serievärde formateras, vilka rader som ritas, nyast-först-ordningen och
 * jämförelsen som avgör om en tidpunkt ersätts — körs i node mot
 * resources/js/components/fields/fieldPresentation.js. Resten prövas som
 * källkod: panelen, diagrammet, dialogen, ItemFieldGrid, ItemFieldFilter och
 * hjälpartikeln. Skrivningarna och grindarna prövas på serversidan i
 * tests/Feature/Falt/SerieFaltWebbTest.php.
 *
 * Hjälparna har prefixet `serieVy` — Pest delar global namnrymd mellan
 * testfilerna.
 */

function serieVyNode(string $skript, string $tz = 'UTC'): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/fields/fieldPresentation.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('TZ='.escapeshellarg($tz).' node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

function serieVyKalla(string $sokvag): string
{
    return (string) File::get(resource_path("js/{$sokvag}"));
}

/**
 * Kroppen av en `function namn(...)` i en källfil, utan rubriken och den
 * stängande klammern.
 */
function serieVyFunktion(string $kod, string $namn): string
{
    preg_match(
        '/^function '.preg_quote($namn, '/').'\([^\n]*\{(.*?)^\}/ms',
        $kod,
        $traff,
    );

    return $traff[1] ?? '';
}

/**
 * Ett item med ett seriefält och värdet `{at, value}`.
 */
function serieVyItem(string $at = '2026-09-30T15:30:00Z', string $value = '1301.000000'): string
{
    return json_encode(['fields' => [[
        'id' => 'serie-1',
        'label' => 'Engine hours',
        'type' => 'series',
        'scope' => 'container',
        'value' => ['at' => $at, 'value' => $value],
    ]]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

// ─── Värdet på itemets vy ──────────────────────────────────────────────────

it('visar senaste värdet med tal, datum och klockslag i användarens format och tidszon', function () {
    $rad = json_decode(serieVyNode(
        'process.stdout.write(JSON.stringify(m.customFieldRows('
        .serieVyItem()
        .", 'en-US', (key) => key, { timezone: 'Europe/Stockholm' })[0]));",
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($rad['value'])->toBe('1,301 · 9/30/2026, 05:30 PM')
        ->and($rad['type'])->toBe('series')
        ->and($rad['fieldId'])->toBe('serie-1')
        ->and($rad['latest'])->toBe([
            'at' => '2026-09-30T15:30:00Z',
            'value' => '1301.000000',
        ]);
});

it('grupperar ett mätvärde men lämnar talfältet som det kom', function () {
    $svar = json_decode(serieVyNode('process.stdout.write(JSON.stringify(['
        ."m.formatFieldValue({ type: 'series', value: '1301.000000' }, 'en-US'),"
        ."m.formatFieldValue({ type: 'number', value: '1301.000000' }, 'en-US'),"
        ."m.formatFieldValue({ type: 'series', value: '1301.500000' }, 'de-DE'),"
        ."m.formatFieldValue({ type: 'series', value: '1301.000000' }, 'sv-SE')]));"), true, 512, JSON_THROW_ON_ERROR);

    // Mätvärdet är ett tal och grupperas (1,301); talfältet kan vara ett
    // årtal eller ett serienummer och skrivs som det kom (1301).
    expect($svar[0])->toBe('1,301')
        ->and($svar[1])->toBe('1301')
        ->and($svar[2])->toBe('1.301,5')
        ->and($svar[3])->toContain('301');
});

it('ritar en tom serie bara för den som får ändra itemet', function () {
    $tom = json_encode(['fields' => [[
        'id' => 'serie-1',
        'label' => 'Engine hours',
        'type' => 'series',
        'scope' => 'container',
        'value' => null,
    ]]]);

    $lasare = serieVyNode("process.stdout.write(JSON.stringify(m.customFieldRows({$tom}, 'en')));");
    $andring = json_decode(serieVyNode(
        "process.stdout.write(JSON.stringify(m.customFieldRows({$tom}, 'en', (key) => key, { canEdit: true })[0].latest));",
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($lasare)->toBe('[]')
        ->and($andring)->toBeNull();
});

it('sorterar listan nyast först', function () {
    $ordning = json_decode(serieVyNode(
        'process.stdout.write(JSON.stringify(m.newestFirst(['
        ."{ at: '2026-09-30T08:00:00Z' },"
        ."{ at: '2026-09-30T17:30:00Z' }]).map((point) => point.at)));",
    ), true, 512, JSON_THROW_ON_ERROR);

    expect($ordning)->toBe(['2026-09-30T17:30:00Z', '2026-09-30T08:00:00Z']);
});

// ─── Dialogen ──────────────────────────────────────────────────────────────

it('förvalar nu och jämför en hel minut i användarens tidszon', function () {
    $svar = json_decode(serieVyNode('process.stdout.write(JSON.stringify(['
        ."m.dateTimeInputValue('2026-09-30T15:30:00Z', 'Europe/Stockholm'),"
        ."m.sameSeriesPointTime('2026-09-30T15:30:00Z', '2026-09-30T17:30', 'Europe/Stockholm'),"
        ."m.sameSeriesPointTime('2026-09-30T15:30:00Z', '2026-09-30T15:30', 'Europe/Stockholm'),"
        ."m.sameSeriesPointTime('2026-09-30T15:30:30Z', '2026-09-30T17:30', 'Europe/Stockholm')]));"), true, 512, JSON_THROW_ON_ERROR);

    expect($svar)->toBe(['2026-09-30T17:30', true, false, false]);
});

it('säger att värdet ersätts när exakt den tidpunkten redan finns', function () {
    $dialog = serieVyKalla('components/fields/FieldSeriesValueDialog.vue');

    // Den förra seriens värden får inte ligga kvar medan den nya listan
    // hämtas: då kan varningen jämföras mot fel serie.
    expect($dialog)->toContain("import { useForm } from '@inertiajs/vue3'")
        ->toContain('replacesExistingPoint(')
        ->toContain('v-if="willReplace"')
        ->toContain("t('item.series.replace_warning')")
        ->toContain('existing.value = [];');
});

it('varnar för ersättning bara när ett nytt värde läggs till', function () {
    $svar = json_decode(serieVyNode('process.stdout.write(JSON.stringify(['
        ."m.replacesExistingPoint([{ id: 'p1', at: '2026-09-30T08:00:00Z' }], '2026-09-30T08:00', 'UTC', null),"
        ."m.replacesExistingPoint([{ id: 'p1', at: '2026-09-30T08:00:00Z' }], '2026-09-30T08:00', 'UTC', { id: 'p2' }),"
        ."m.replacesExistingPoint([{ id: 'p1', at: '2026-09-30T08:00:30Z' }], '2026-09-30T08:00', 'UTC', null)]));"), true, 512, JSON_THROW_ON_ERROR);

    // Ett nytt värde på en upptagen tidpunkt ersätter raden. En ändring som
    // flyttas dit avvisas av servern med 422 och ersätter ingenting, så
    // dialogen ska inte varna där.
    expect($svar)->toBe([true, false, false]);
});

it('skickar tidpunkten bara när fältet har ändrats', function () {
    $svar = json_decode(serieVyNode('process.stdout.write(JSON.stringify(['
        ."m.seriesSaveBody({ at: '2026-09-30T08:00', value: '42', note: 'Rättat' }, '2026-09-30T08:00', { id: 'p1' }),"
        ."m.seriesSaveBody({ at: '2026-09-30T09:00', value: '42', note: 'Rättat' }, '2026-09-30T08:00', { id: 'p1' }),"
        ."m.seriesSaveBody({ at: '2026-09-30T08:00', value: '1301', note: '  ' }, '2026-09-30T08:00', null)]));"), true, 512, JSON_THROW_ON_ERROR);

    // En ändring av bara talet eller anteckningen flyttar inte tidpunkten:
    // fältet skriver hela minuter, medan ett värde som kom utan `at` bär
    // sekunder. Ett nytt värde har alltid med tidpunkten.
    expect($svar[0])->toBe(['value' => '42', 'note' => 'Rättat'])
        ->and($svar[1]['at'])->toBe('2026-09-30T09:00')
        ->and($svar[2])->toBe(['at' => '2026-09-30T08:00', 'value' => '1301', 'note' => null]);
});

it('skickar serievärdet som den skrevs och inte som ett flyttal', function () {
    $dialog = serieVyKalla('components/fields/FieldSeriesValueDialog.vue');

    expect($dialog)->toContain(':value="form.value"')
        ->toContain('@input="form.value = $event.target.value"');
    expect($dialog)->not->toContain('v-model="form.value"');
});

// ─── Ytorna ────────────────────────────────────────────────────────────────

it('ritar seriens rad med Add value för en tom serie och ett klick som öppnar panelen', function () {
    $rutnat = serieVyKalla('components/ItemFieldGrid.vue');

    expect($rutnat)->toContain("field.type === 'series'")
        ->toContain('field.latest')
        ->toContain("t('item.series.add')")
        ->toContain('@click="openPanel(field, $event)"')
        ->toContain('<FieldSeriesPanel')
        ->toContain('<FieldSeriesValueDialog')
        ->toContain(':container-ulid="containerUlid"')
        ->toContain(':timezone="timezone"');
});

it('ger dialogen panelens fält när ett värde läggs till eller ändras därifrån', function () {
    $rutnat = serieVyKalla('components/ItemFieldGrid.vue');

    // Panelen anropar `openAddFromPanel()`/`openEdit()` utan att passera
    // `openPanel()`, så dialogens fält måste sättas i båda. Annars postar
    // dialogen mot `/fields/undefined/points` — eller mot den serie som
    // senast öppnades från en tom rad.
    foreach (['openAddFromPanel', 'openEdit'] as $funktion) {
        expect(serieVyFunktion($rutnat, $funktion))
            ->toContain('dialogField.value = panelField.value')
            ->toContain('dialogTrigger.value = null');
    }
});

it('ritar panelen med diagram, lista nyast först och knapparna bara för den som får ändra', function () {
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');

    expect($panel)->toContain('<dialog')
        ->toContain('showModal()')
        ->toContain('<FieldSeriesChart')
        ->toContain('newestFirst(')
        ->toContain('v-if="canEdit"')
        ->toContain("t('item.series.edit')")
        ->toContain("t('item.series.delete')")
        ->toContain("emit('edit', point)")
        ->toContain("emit('delete', point)")
        ->toContain("t('item.series.load_failed')");
});

it('visar felet från en misslyckad radering i panelen', function () {
    $rutnat = serieVyKalla('components/ItemFieldGrid.vue');
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');

    // Rutnätet äger raderingen: bekräftelsen stängs när servern svarar med
    // ett formulärfel, och felet ritas i panelen i stället för att försvinna
    // bakom en stängd dialog.
    expect($rutnat)->toContain(':error="deletion.errors.value"')
        ->toContain('deletion.clearErrors()');
    expect($panel)->toContain('error: { type: String, default: null }')
        ->toContain('v-if="error"');
});

it('ritar diagrammet som en SVG i full bredd med punkterna som span ovanpå', function () {
    $diagram = serieVyKalla('components/FieldSeriesChart.vue');

    expect($diagram)->toContain('viewBox="0 0 100 40" preserveAspectRatio="none"')
        ->toContain('vector-effect="non-scaling-stroke"')
        ->toContain('plotted.length > 1')
        ->toContain('stroke-width="2"')
        ->toContain('class="relative h-40 shrink-0"')
        ->toContain('aria-hidden="true"')
        ->toContain('touch-action: pan-y')
        ->toContain('@pointerdown="pick"')
        ->toContain('@pointermove="pick"')
        ->toContain('@pointerleave="leave"')
        ->toContain("event.pointerType === 'mouse'")
        ->toContain('selectedId.value = null')
        ->toContain('rounded-full bg-accent')
        ->toContain('pointer-events-none')
        ->toContain('scale.highText')
        ->toContain('scale.lastText')
        ->not->toContain('<circle')
        ->not->toContain('<title>');

    $panel = serieVyKalla('components/FieldSeriesPanel.vue');

    expect($panel)->toContain(':scale="scale"')
        ->toContain('formatLocaleDate(')
        ->toContain("lowText: high.value === low.value ? ''");
});

it('ger närmaste punkt i tid, den tidigare vid lika avstånd och null för tom lista', function () {
    $svar = json_decode(serieDiagramNode(<<<'JS'
const p = [{ id: 1, time: 0 }, { id: 2, time: 10 }, { id: 3, time: 30 }];
process.stdout.write(JSON.stringify({
    a: m.nearestByTime(p, 4).id,
    b: m.nearestByTime(p, 5).id,
    c: m.nearestByTime(p, 6).id,
    d: m.nearestByTime(p, 100).id,
    e: m.nearestByTime([], 1),
}));
JS), true, 512, JSON_THROW_ON_ERROR);

    expect($svar)->toBe(['a' => 1, 'b' => 1, 'c' => 2, 'd' => 3, 'e' => null]);
});

it('låter listan rulla själv på höga skärmar och nå tangentbordet', function () {
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');

    expect($panel)->toContain('tabindex="0"')
        ->toContain(":aria-label=\"t('item.series.list_heading')\"")
        ->toContain('[@media(min-height:40rem)]:min-h-0')
        ->toContain('[@media(min-height:40rem)]:overflow-y-auto')
        ->toContain('max-h-full')
        ->toContain('overflow-y-auto rounded-card');
});

it('krymper panelen och dialogen till mobilbredden utan vågrät rullning', function () {
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');
    $dialog = serieVyKalla('components/fields/FieldSeriesValueDialog.vue');

    foreach ([$panel, $dialog] as $kod) {
        expect($kod)->toContain('w-full')
            ->toContain('max-h-full')
            ->toContain('overflow-y-auto');
        expect($kod)->not->toContain('overflow-x');
    }

    // Långa ord och en lång anteckning bryts i stället för att skjuta ut
    // panelen i sidled.
    expect($panel)->toContain('min-w-0 break-words');
});

it('hämtar listan som JSON när panelen öppnas och följer markören till sista sidan', function () {
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');
    $klient = serieVyKalla('components/fields/seriesClient.js');

    expect($panel)->toContain('fetchSeriesPoints(url.value)')
        ->and($klient)->toContain("Accept: 'application/json'")
        ->toContain('body.data ?? []')
        ->toContain('body.meta?.next_cursor')
        ->toContain('while (cursor !== null)');
});

it('filtrerar en serie som ett tal på sitt senaste värde', function () {
    $filter = serieVyKalla('components/ItemFieldFilter.vue');

    expect($filter)->toContain("field.type === 'number' || field.type === 'series'")
        ->toContain("setValue(field, 'min'")
        ->toContain("setValue(field, 'max'");
});

it('skickar containern och tidszonen till fältrutnätet', function () {
    $vy = serieVyKalla('pages/Containers/Items/Show.vue');

    expect($vy)->toContain('<ItemFieldGrid :item="item" :locale="formatLocale" :category-name="categoryName" :container-ulid="container.ulid" :timezone="page.props.timezone"')
        ->toContain('timezone: page.props.timezone')
        ->toContain('canEdit: props.can.update');
});

it('ritar inget seriefält i itemets formulär', function () {
    $formular = serieVyKalla('components/ItemForm.vue');

    expect($formular)->toContain("normalizeFields(props.fields).filter((field) => field.type !== 'series')");
});

// ─── Typen och orden ───────────────────────────────────────────────────────

it('har typen Series i väljaren, i modellen och i ui.php', function () {
    $valjare = serieVyKalla('components/fields/FieldTypeSelect.vue');
    $ui = require base_path('lang/en/ui.php');

    expect(ItemField::TYPES)->toContain('series')
        ->and($ui['field']['type']['series'])->toBe('Series')
        ->and($valjare)->toContain('v-for="type in types"')
        ->toContain('t(`field.type.${type}`)');
});

it('har alla sina ord i ui.php', function () {
    $ui = require base_path('lang/en/ui.php');

    foreach ([
        'heading', 'open_label', 'add', 'add_heading', 'edit_heading', 'at',
        'value', 'note', 'save', 'cancel', 'edit', 'delete', 'delete_heading',
        'delete_body', 'replace_warning', 'list_heading', 'loading',
        'load_failed', 'empty', 'close', 'limit_reached', 'show_more',
    ] as $nyckel) {
        expect($ui['item']['series'][$nyckel] ?? null)->not->toBeNull("ui.item.series.{$nyckel} saknas");
    }

    foreach (['field-point-saved', 'field-point-updated', 'field-point-deleted'] as $kod) {
        expect(Lang::get("ui.flash.{$kod}", [], 'en'))->not->toBe("ui.flash.{$kod}");
    }
});

it('namner serien i hjälpartikeln om egna fält', function () {
    $artikel = (string) file_get_contents(base_path('lang/en/help/articles/can-i-add-my-own-fields-to-items.md'));

    expect($artikel)->toContain('You can choose between five field types:')
        ->toContain('**Series** – numbers over time, like engine hours, stock or the value of a portfolio. Each value has a date and time, the item shows the latest value and a chart.')
        ->toContain('updated: "2026-12-05"');
});

function serieDiagramNode(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/fields/seriesChart.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

it('gallrar inte en serie med 400 punkter och ger högst 402 av 10 000', function () {
    $svar = json_decode(serieDiagramNode(<<<'JS'
const make = (n, f) => Array.from({ length: n }, (_, i) => ({ time: i * 1000, value: f(i) }));
const short = make(400, (i) => i % 7);
const long = make(10000, (i) => 50 + (i % 3));
long[4321].value = 1000;
long[7777].value = -1000;
const thin = m.thinSeries(long);
const times = thin.map((p) => p.time);
process.stdout.write(JSON.stringify({
    same: m.thinSeries(short) === short,
    count: thin.length,
    sorted: times.every((t, i) => i === 0 || t > times[i - 1]),
    first: thin[0] === long[0],
    last: thin[thin.length - 1] === long[9999],
    peak: thin.includes(long[4321]),
    dip: thin.includes(long[7777]),
    a: m.showsMarkers(60),
    b: m.showsMarkers(61),
}));
JS), true, 512, JSON_THROW_ON_ERROR);

    expect($svar['same'])->toBeTrue()
        ->and($svar['count'])->toBeLessThanOrEqual(402)
        ->and($svar['sorted'])->toBeTrue()
        ->and($svar['first'])->toBeTrue()
        ->and($svar['last'])->toBeTrue()
        ->and($svar['peak'])->toBeTrue()
        ->and($svar['dip'])->toBeTrue()
        ->and($svar['a'])->toBeTrue()
        ->and($svar['b'])->toBeFalse();
});

it('ritar bara sista cirkeln utan markers och listar 50 rader med Show more', function () {
    $diagram = serieVyKalla('components/FieldSeriesChart.vue');
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');

    expect($diagram)->toContain('markers: { type: Boolean, default: true }')
        ->toContain('plotted.value.slice(-1)')
        ->toContain('v-for="point in circles"')
        ->toContain('const circles = computed(() => (props.markers ? plotted.value : plotted.value.slice(-1)));')
        ->not->toContain('<circle')
        ->and($panel)->toContain(':markers="showsMarkers(points.length)"')
        ->toContain('const FIRST_ROWS = 50;')
        ->toContain('const MORE_ROWS = 100;')
        ->toContain('v-for="point in visiblePoints"')
        ->toContain('v-if="points.length > visibleRows"')
        ->toContain("t('item.series.show_more')");

    // Återställs när panelen öppnas, inte vid refreshKey.
    $oppna = substr($panel, (int) strpos($panel, '() => props.open,'));
    $oppna = substr($oppna, 0, (int) strpos($oppna, 'watch(() => props.refreshKey'));
    $ny = substr($panel, (int) strpos($panel, 'watch(() => props.refreshKey'));
    $ny = substr($ny, 0, (int) strpos($ny, 'function close'));

    expect($oppna)->toContain('visibleRows.value = FIRST_ROWS')
        ->and($ny)->not->toContain('visibleRows');
});

it('ritar punkterna som span utanför SVG:n och den markerade utöver den sista', function () {
    $diagram = serieVyKalla('components/FieldSeriesChart.vue');
    $mall = substr($diagram, (int) strpos($diagram, '<template>'));
    $svgSlut = (int) strpos($mall, '</svg>');
    $cirklar = (int) strpos($mall, 'v-for="point in circles"');
    $vald = (int) strpos($mall, '<template v-if="selected">');

    expect($svgSlut)->toBeGreaterThan(0)
        ->and($cirklar)->toBeGreaterThan($svgSlut)
        ->and($vald)->toBeGreaterThan($cirklar)
        ->and(substr($mall, $cirklar - 40, 40))->toContain('<span')
        ->and(substr($mall, $vald))->toContain('selected.x')
        ->and(substr($mall, $vald))->toContain('h-2.5 w-2.5');
});

it('bygger skalans texter: klockslag samma dag, en text för ett värde, tom lowText för lika värden', function () {
    $panel = serieVyKalla('components/FieldSeriesPanel.vue');
    $scale = substr($panel, (int) strpos($panel, 'const scale = computed'));
    $scale = substr($scale, 0, (int) strpos($scale, '});'));

    expect($scale)->toContain('const single = first.time === last.time;')
        ->toContain('const sameDay = day(first) === day(last);')
        ->toContain('formatLocaleDate(new Date(point.time), formatLocale.value, props.timezone)')
        ->toContain("lowText: high.value === low.value ? '' : low.valueText")
        ->toContain('firstText: single || !sameDay ? day(first) : first.atText')
        ->toContain("lastText: single ? '' : (sameDay ? last.atText : day(last))")
        ->toContain('highText: high.valueText');
});

it('läser av närmaste värde: senaste från början, nollställs, och pekaren räknas om med LEFT och RIGHT', function () {
    $diagram = serieVyKalla('components/FieldSeriesChart.vue');
    $watch = substr($diagram, (int) strpos($diagram, 'watch(() => props.points'));
    $watch = substr($watch, 0, (int) strpos($watch, '});'));
    $leave = serieVyFunktion($diagram, 'leave');
    $pick = serieVyFunktion($diagram, 'pick');

    expect($diagram)->toContain('const shown = computed(() => selected.value ?? plotted.value[plotted.value.length - 1] ?? null);')
        ->and($watch)->toContain('selectedId.value = null')
        ->and($leave)->toContain("event.pointerType === 'mouse'")
        ->toContain('selectedId.value = null')
        ->and($pick)->toContain('Math.min(RIGHT, Math.max(LEFT, x))')
        ->toContain('(clamped - LEFT) / (RIGHT - LEFT)')
        ->toContain('nearestByTime(plotted.value, time)');
});

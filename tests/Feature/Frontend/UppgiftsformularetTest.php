<?php

use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\ScheduleOccurrence;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Lang;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * M123 · issue 2044 — formuläret förklarar upprepningen och nästa förfall.
 *
 * Filen bevisar de tio "Klart när"-punkterna. Formen — väljarens ord, fältens
 * ordning, etikettens grenar och när sammanfattningen ritas — går att avgöra
 * ur källkoden, som i NyUppgiftTest och SchemavyTest; valet av etikettnyckel
 * och jämförelsen av upprepningsfälten bor i schedulePresentation.js och
 * prövas i node. Den enda punkten som kräver ett riktigt svar är att
 * redigeringen skickar seriens start och den öppna förekomstens förfall, och
 * den prövas mot Inertia-propparna.
 *
 * Hjälparna har prefixet `uppgiftsformularet` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 *
 * M123 · issue 2082 kompletterar med förifyllningen: ett nytt formulär fyller
 * dagens lokala datum först när typen blir återkommande, tömmer det igen vid
 * ett orört byte tillbaka till `none`, och rör inget i redigeringen. Den lokala
 * dagen körs på riktigt i node; de tre grenarna avgörs ur källkoden, som
 * resten av filen.
 */

/**
 * En källfil med kommentarer borta. Samma tre slag som GenomgangTest rensar,
 * så att docblocken (svenska med flit, AGENTS.md § Språk i koden) inte kan
 * läsas som kod.
 */
function uppgiftsformularetKod(string $sokvag = 'js/components/ScheduleForm.vue'): string
{
    $kod = File::get(resource_path($sokvag));

    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Kör ett skript mot schedulePresentation.js och returnerar dess utdata.
 * Samma konstruktion som `schemavyKör()` i SchemavyTest.
 */
function uppgiftsformularetKör(string $skript): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path('js/components/schedulePresentation.js'), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/** Avståndet till en markör, med ett tydligt fel när den saknas. */
function uppgiftsformularetPosition(string $kod, string $markör): int
{
    $position = strpos($kod, $markör);

    expect($position)->not->toBeFalse("{$markör} saknas i ScheduleForm.vue");

    return (int) $position;
}

/**
 * Kör komponentens `localToday()` i node med klockan fryst till ett lokalt
 * ögonblick i en given tidszon (M123 · issue 2082 § Beslut 5).
 *
 * Den egna implementationen läses ur källfilen och körs — den prövas alltså på
 * riktigt och inte bara som en sträng. Det andra svaret är vad `toISOString()`
 * hade sagt om samma ögonblick, så att provet kan visa att skillnaden mellan
 * lokal dag och UTC-dag är verklig och inte inbillad.
 *
 * @return array{0: string, 1: string}
 */
function uppgiftsformularetLokalDag(string $tidszon, string $ogonblick): array
{
    preg_match('/function localToday\(\) \{\n(.*?)\n\}/s', uppgiftsformularetKod(), $traff);

    expect($traff[1] ?? '')->not->toBeEmpty('localToday() saknas i ScheduleForm.vue');

    $skript = implode("\n", [
        'const RealDate = Date;',
        "const fixed = new RealDate({$ogonblick});",
        'globalThis.Date = class extends RealDate {',
        '    constructor(...args) { super(...(args.length === 0 ? [fixed.getTime()] : args)); }',
        '};',
        'function localToday() {',
        $traff[1],
        '}',
        'process.stdout.write(localToday() + "\n" + fixed.toISOString().slice(0, 10));',
    ]);

    $rader = [];
    $status = 0;

    exec(
        'TZ='.escapeshellarg($tidszon).' node --input-type=module -e '.escapeshellarg($skript).' 2>&1',
        $rader,
        $status,
    );

    expect($status)->toBe(0, implode("\n", $rader));

    [$lokal, $utc] = explode("\n", implode("\n", $rader));

    return [$lokal, $utc];
}

// --- 1. upprepningen --------------------------------------------------------

it('har de tre alternativen i ordningen och none förvalt', function () {
    $kod = uppgiftsformularetKod();

    $none = uppgiftsformularetPosition($kod, 'value="none"');
    $fixed = uppgiftsformularetPosition($kod, 'value="fixed"');
    $interval = uppgiftsformularetPosition($kod, 'value="interval"');

    expect($none)->toBeLessThan($fixed)
        ->and($fixed)->toBeLessThan($interval);

    expect($kod)->toContain("recurrence_type: props.schedule?.recurrence_type ?? 'none'");

    expect(Lang::get('ui.item.schedule.form.type.none', [], 'en'))->toBe('Does not repeat');
    expect(Lang::get('ui.item.schedule.form.type.fixed', [], 'en'))->toBe('According to calendar');
    expect(Lang::get('ui.item.schedule.form.type.interval', [], 'en'))->toBe('After completion');

    expect(Lang::get('ui.item.schedule.form.recurrence_none', [], 'en'))
        ->toBe('Done once. The task leaves your lists when you complete it.');
    expect(Lang::get('ui.item.schedule.form.recurrence_fixed', [], 'en'))
        ->toBe('Follows the calendar, whenever you complete it. The insurance renews on 1 January even if you paid late.');
    expect(Lang::get('ui.item.schedule.form.recurrence_interval', [], 'en'))
        ->toBe('Counted from the day you complete it. A service twelve months after the previous one.');
});

// --- 2. fältordningen -------------------------------------------------------

it('ställer fälten i ordningen title till Save', function () {
    $kod = uppgiftsformularetKod();

    $ordning = [
        'id="title"',
        'id="notes"',
        'id="recurrence_type"',
        'id="interval_count"',
        'id="interval_unit"',
        'id="anchor_date"',
        'id="lead_days"',
        "t('item.schedule.form.summary_heading')",
        'id="gtd_list"',
        'id="default_gtd_list"',
        'type="submit"',
    ];

    $positioner = array_map(
        fn (string $markör): int => uppgiftsformularetPosition($kod, $markör),
        $ordning,
    );

    expect($positioner)->toBe(collect($positioner)->sort()->values()->all());
});

// --- 3. datumfältets etikett ----------------------------------------------

it('byter datumetikett enligt typen och ytan', function () {
    $kombinationer = [
        ['none', true, 'Due date (optional)'],
        ['none', false, 'Due date (optional)'],
        ['interval', true, 'First due date'],
        ['interval', false, 'Next due date'],
        ['fixed', true, 'First due date'],
        ['fixed', false, 'Start of the series'],
    ];

    foreach ($kombinationer as [$typ, $skapar, $väntat]) {
        $nyckel = uppgiftsformularetKör(sprintf(
            'console.log(m.dueDateLabelKey(%s, %s));',
            json_encode($typ),
            $skapar ? 'true' : 'false',
        ));

        expect(Lang::get("ui.{$nyckel}", [], 'en'))->toBe($väntat, "{$typ}/".($skapar ? 'skapa' : 'redigera'));
    }

    expect(uppgiftsformularetKod())->toContain('dueDateLabelKey');
});

// --- 4. påminnelsen ---------------------------------------------------------

it('kallar påminnelsen Remind me med efterled och förklaring', function () {
    expect(Lang::get('ui.item.schedule.form.reminder', [], 'en'))->toBe('Remind me');
    expect(Lang::get('ui.item.schedule.form.lead_days', [], 'en'))->toBe('days before due date');
    expect(Lang::get('ui.item.schedule.form.lead_days_hint', [], 'en'))
        ->toBe('You get a notification this many days before the task is due. The task shows in your lists either way.');

    $kod = uppgiftsformularetKod();

    // Talet och efterledet står i samma rad.
    expect($kod)->toMatch('/flex items-center gap-2[\s\S]*id="lead_days"[\s\S]*item\.schedule\.form\.lead_days/');

    expect($kod)->toContain("t('item.schedule.form.lead_days_hint')");
});

// --- 5. sammanfattningen ----------------------------------------------------

it('ritar sammanfattningen när typ, antal och enhet är valda', function () {
    expect(Lang::get('ui.item.schedule.form.summary_heading', [], 'en'))->toBe('How it repeats');
    expect(Lang::get('ui.item.schedule.form.summary_consequence_fixed', [], 'en'))
        ->toBe('Missed dates are skipped.');
    expect(Lang::get('ui.item.schedule.form.summary_consequence_interval', [], 'en'))
        ->toBe('If you complete it late, the next due date moves with it.');

    expect(Lang::get('ui.item.schedule.recurrence.fixed.month_count', ['count' => 12], 'en'))
        ->toBe('Every 12 months according to the calendar');
    expect(Lang::get('ui.item.schedule.recurrence.interval.year_count', ['count' => 12], 'en'))
        ->toBe('Every 12 years, counted from last done');

    $kod = uppgiftsformularetKod();

    expect($kod)->toContain('v-if="showSummary"')
        ->toContain("form.recurrence_type !== 'none'")
        ->toContain('form.interval_count !== null')
        ->toContain('form.interval_unit !== null')
        ->toContain('recurrenceLabel')
        ->toContain('summaryRule')
        ->toContain('summaryConsequence');

    // Regeln väljs med samma funktion som schemats sida använder.
    expect(uppgiftsformularetKör(
        'console.log(m.recurrenceLabel((key) => key, { recurrence_type: "fixed", interval_unit: "month", interval_count: 12 }));',
    ))->toBe('item.schedule.recurrence.fixed.month_count');
});

// --- 5. datumraden i sammanfattningen --------------------------------------

it('visar rätt datumrad i sammanfattningen och räknar om bara vid ändring', function () {
    expect(Lang::get('ui.item.schedule.form.summary_first_due', [], 'en'))->toBe('First due: :date');
    expect(Lang::get('ui.item.schedule.next_due', [], 'en'))->toBe('Next due: :date');
    expect(Lang::get('ui.item.schedule.form.summary_recalculated', [], 'en'))
        ->toBe('The next due date is recalculated when you save.');

    $kod = uppgiftsformularetKod();

    // Skapande: fältets eget datum, och ingen rad när det är tomt.
    expect($kod)->toContain("form.anchor_date === ''")
        ->toContain('summary_first_due');
    // Redigering: den öppna förekomstens förfall, formaterad som på schemats sida.
    expect($kod)->toContain('props.openDueAt')
        ->toContain("t('item.schedule.next_due'")
        ->toContain('formatDateOnly')
        ->toContain('formatLocale.value');
    // Ändrade upprepningsfält: servern räknar om.
    expect($kod)->toContain('recurrenceChanged')
        ->toContain('summary_recalculated');

    $oforandrat = 'console.log(m.recurrenceFieldsChanged('
        .'{recurrence_type:"fixed",interval_count:1,interval_unit:"year",anchor_date:"2027-01-01"},'
        .'{recurrence_type:"fixed",interval_count:1,interval_unit:"year",anchor_date:"2027-01-01"}));';

    expect(uppgiftsformularetKör($oforandrat))->toBe('false');

    foreach (['recurrence_type', 'interval_count', 'interval_unit', 'anchor_date'] as $fält) {
        $ändrat = sprintf(
            'console.log(m.recurrenceFieldsChanged('
            .'{recurrence_type:"fixed",interval_count:1,interval_unit:"year",anchor_date:"2027-01-01",%s:"ändrat"},'
            .'{recurrence_type:"fixed",interval_count:1,interval_unit:"year",anchor_date:"2027-01-01"}));',
            $fält,
        );

        expect(uppgiftsformularetKör($ändrat))->toBe('true', "{$fält} upptäcks inte");
    }
});

/*
 * Klart när: en `fixed`-uppgift med serien 2024-01-01 och öppen förekomst
 * 2027-01-01 visar seriens start i fältet och nästa förfall i sammanfattningen.
 *
 * Formuläret ritar fältet ur `schedule.anchor_date` och sammanfattningen ur
 * `openDueAt`; att sidan skickar båda två med olika värden är det som gör de
 * två raderna möjliga.
 */
it('skickar seriens start och nästa förfall för en fixed-uppgift', function () {
    withoutVite();

    [$konto, $anvandare] = kontoMedMedlem();

    $container = Container::factory()->for($konto, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'name' => 'Motorn',
        'created_by_user_id' => $anvandare->id,
        'created_by_account_id' => $konto->id,
    ]);

    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => 'Försäkringen',
        'recurrence_type' => 'fixed',
        'interval_unit' => 'year',
        'interval_count' => 1,
        'anchor_date' => '2024-01-01',
    ]);

    ScheduleOccurrence::factory()->create([
        'schedule_id' => $schema->id,
        'due_at' => '2027-01-01',
        'visible_from' => '2027-01-01',
        'status' => 'open',
    ]);

    actingAs($anvandare)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}/schedules/{$schema->ulid}/edit")
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('schedule.anchor_date', '2024-01-01')
            ->where('openDueAt', '2027-01-01'));
});

// --- 6. listvalet -----------------------------------------------------------

it('visar listan vid redigering bara för återkommande utanför inboxen', function () {
    expect(Lang::get('ui.item.schedule.form.gtd_list', [], 'en'))->toBe('List');
    expect(Lang::get('ui.item.schedule.form.default_gtd_list', [], 'en'))->toBe('List when it repeats');

    $kod = uppgiftsformularetKod();

    // Skapande: alla typer när showList är sann, som i dag.
    expect($kod)->toContain('schedule === null && showList');

    // Redigering: återkommande och utanför inboxen — inget annat.
    $editLista = uppgiftsformularetPosition($kod, 'v-if="showEditList"');
    $villkor = substr($kod, 0, $editLista);

    expect($villkor)->toContain('props.schedule !== null')
        ->toContain('!props.containerIsInbox')
        ->toContain("form.recurrence_type !== 'none'");

    // Proppen och Edit.vue:s överlämning.
    expect($kod)->toContain('containerIsInbox: { type: Boolean, default: false }');

    expect(uppgiftsformularetKod('js/pages/Containers/Items/Schedules/Edit.vue'))
        ->toContain(':container-is-inbox="containerIsInbox"');
});

it('skickar inte default_gtd_list när fältet är dolt', function () {
    $kod = uppgiftsformularetKod();

    expect($kod)->toMatch('/form\.transform\(\(data\)[\s\S]*delete body\.default_gtd_list/');
});

// --- 7. förifyllning av datumet (M123 · issue 2082) -------------------------

/*
 * Klart när: ett nytt formulär har `none` förvalt och ett tomt datumfält.
 *
 * `fields` är utgångsläget: typen faller tillbaka på `none` och datumet på en
 * tom sträng när ingen `openDueAt` eller `schedule` finns. Ingen serverändring
 * behövs — det är samma startvärden som förut (Beslut 1).
 */
it('startar ett nytt formulär med none och ett tomt datumfält', function () {
    $kod = uppgiftsformularetKod();

    expect($kod)->toContain("recurrence_type: props.schedule?.recurrence_type ?? 'none'")
        ->toContain("(props.openDueAt ?? props.schedule?.anchor_date ?? '')");
});

/*
 * Klart när: byte till `fixed` eller `interval` i ett nytt formulär med tomt
 * fält fyller i dagens LOKALA datum (Beslut 1 och 5).
 *
 * Funktionen körs på riktigt i node. Ögonblicket är lokal midnatt i Stockholm:
 * den lokala dagen är den 1 maj medan UTC fortfarande är den 30 april, så ett
 * `toISOString()`-svar hade blivit fel dag — provet skiljer de två.
 */
it('fyller dagens lokala datum när typen blir återkommande', function () {
    [$lokal, $utc] = uppgiftsformularetLokalDag('Europe/Stockholm', '2027, 4, 1, 0, 30');

    expect($lokal)->toBe('2027-05-01')
        ->and($utc)->toBe('2027-04-30');

    $kod = uppgiftsformularetKod();

    // Fyllningen sker bara i ett nytt formulär och bara när fältet är tomt.
    expect($kod)->toMatch('/props\.schedule === null[\s\S]*?form\.anchor_date === \'\'[\s\S]*?autoFilledAnchor = localToday\(\)/')
        ->toContain('form.anchor_date = autoFilledAnchor;');

    // Och den lokala dagen byggs utan `toISOString()`.
    expect($kod)->not->toContain('toISOString');
});

/*
 * Klart när: byte tillbaka till `none` tömmer ett automatiskt ifyllt datum som
 * står orört, men låter ett datum användaren valt stå kvar (Beslut 2).
 */
it('tömmer bara det automatiskt ifyllda datumet vid byte till none', function () {
    $kod = uppgiftsformularetKod();

    // Tömningen kräver att fältet bär det automatiska värdet och att
    // användaren inte har rört det.
    expect($kod)->toContain('autoFilledAnchor !== null && form.anchor_date === autoFilledAnchor')
        ->toContain("form.anchor_date = '';");

    // En egen ändring tar över flaggan, så att nästa byte till `none` inte
    // tömmer något användaren valt.
    expect($kod)->toContain('watch(() => form.anchor_date, (datum) => {')
        ->toContain('datum !== autoFilledAnchor');
});

/*
 * Klart när: redigeringsformuläret fyller inget i och tömmer inget vid
 * typbyte (Beslut 3). Båda grenarna ligger innanför grinden `schedule === null`.
 */
it('rör inte datumet i redigeringsformuläret', function () {
    preg_match('/watch\(\(\) => form\.recurrence_type, \(type\) => \{(.*?)\n\}\);/s', uppgiftsformularetKod(), $traff);

    $watch = $traff[1] ?? '';

    expect($watch)->not->toBeEmpty('watch på recurrence_type saknas');

    $grind = strpos($watch, 'props.schedule === null');
    $fyll = strpos($watch, 'autoFilledAnchor = localToday();');
    $tom = strpos($watch, "form.anchor_date = '';");

    expect($grind)->toBeInt()
        ->and($fyll)->toBeInt()
        ->and($tom)->toBeInt()
        ->and($grind)->toBeLessThan($fyll)
        ->and($grind)->toBeLessThan($tom);
});

// --- ordet occurrence och datumräkningen -----------------------------------

it('låter ingen text under item.schedule.form säga occurrence', function () {
    $texter = [];

    $samla = function (array $nod) use (&$samla, &$texter): void {
        foreach ($nod as $värde) {
            if (is_array($värde)) {
                $samla($värde);

                continue;
            }

            $texter[] = (string) $värde;
        }
    };

    $samla(Lang::get('ui.item.schedule.form', [], 'en'));

    expect($texter)->not->toBeEmpty();

    foreach ($texter as $text) {
        expect(mb_strtolower($text))->not->toContain('occurrence');
    }
});

it('räknar inget datum i ScheduleForm', function () {
    $kod = uppgiftsformularetKod();

    expect($kod)->not->toContain('setDate');
    expect($kod)->not->toContain('setMonth');
    expect($kod)->not->toContain('setFullYear');
});

// --- layouten (M123 · issue 616) -------------------------------------------

/*
 * Klart när: redigeringsvyns rubrik, navigeringsrad, formulär och
 * *Dependencies* står i en kolumn med `max-w-2xl`, och `ScheduleForm` har
 * `max-w-2xl`.
 */
it('ställer sidan och formuläret i en kolumn på max-w-2xl', function () {
    $formular = uppgiftsformularetKod();
    $redigera = uppgiftsformularetKod('js/pages/Containers/Items/Schedules/Edit.vue');

    expect($formular)->toContain('class="max-w-2xl"');
    expect($formular)->not->toContain('max-w-lg');

    // Kolumnen omsluter rubriken, navigeringen, formuläret och beroendena.
    $kolumn = uppgiftsformularetPosition($redigera, 'class="max-w-2xl"');

    foreach (['<h1', '<ScheduleActions', '<ScheduleForm', '<ScheduleDependencySection'] as $markör) {
        expect(uppgiftsformularetPosition($redigera, $markör))->toBeGreaterThan($kolumn);
    }
});

/*
 * Klart när: formuläret har tre `fieldset` med `legend` *Details*,
 * *Repetition* och *Lists*, med fälten i ordningen i § 2.
 */
it('grupperar formuläret i tre fieldset med legend', function () {
    $kod = uppgiftsformularetKod();

    $details = uppgiftsformularetPosition($kod, "t('item.schedule.form.groups.details')");
    $repetition = uppgiftsformularetPosition($kod, "t('item.schedule.form.groups.repetition')");
    $lists = uppgiftsformularetPosition($kod, "t('item.schedule.form.groups.lists')");

    expect($details)->toBeLessThan($repetition);
    expect($repetition)->toBeLessThan($lists);

    expect(substr_count($kod, '<fieldset'))->toBeGreaterThanOrEqual(3);
    expect(substr_count($kod, '<legend'))->toBeGreaterThanOrEqual(3);

    // Fälten ligger i rätt grupp: *Details* före *Repetition* före *Lists*.
    expect(uppgiftsformularetPosition($kod, 'id="notes"'))->toBeLessThan($repetition);
    expect(uppgiftsformularetPosition($kod, 'id="recurrence_type"'))->toBeGreaterThan($repetition);
    expect(uppgiftsformularetPosition($kod, "t('item.schedule.form.summary_heading')"))->toBeLessThan($lists);
    expect(uppgiftsformularetPosition($kod, 'id="default_gtd_list"'))->toBeGreaterThan($lists);

    // Ordningen inom grupperna (§ 2): *Title* före *Notes*, och i *Repetition*
    // *Repeats* → *Repeat every* → datumfältet → *Remind me* →
    // sammanfattningen.
    $ordning = [
        'id="title"',
        'id="notes"',
        'id="recurrence_type"',
        "t('item.schedule.form.repeat_every')",
        'id="anchor_date"',
        'id="lead_days"',
        "t('item.schedule.form.summary_heading')",
    ];

    $positioner = array_map(
        fn (string $markör): int => uppgiftsformularetPosition($kod, $markör),
        $ordning,
    );

    expect($positioner)->toBe(collect($positioner)->sort()->values()->all());

    // Orden är nya nycklar under `item.schedule.form.groups.*`.
    expect(Lang::get('ui.item.schedule.form.groups.details', [], 'en'))->toBe('Details');
    expect(Lang::get('ui.item.schedule.form.groups.repetition', [], 'en'))->toBe('Repetition');
    expect(Lang::get('ui.item.schedule.form.groups.lists', [], 'en'))->toBe('Lists');
});

/*
 * Klart när: *Lists* och dess `legend` ritas inte när listfältet inte ritas.
 */
it('ritar Lists och dess legend bara när listfältet ritas', function () {
    $kod = uppgiftsformularetKod();

    expect($kod)->toMatch(
        '/<fieldset\s+v-if="\(schedule === null && showList\) \|\| showProcessList \|\| showEditList"[^>]*>\s*'
        .'<legend[^>]*>\s*\{\{ t\(\'item\.schedule\.form\.groups\.lists\'\) \}\}/s',
    );
});

/*
 * Klart när: *Count* och *Unit* står på en rad under `legend` *Repeat every*,
 * med `sr-only`-etiketterna, och ritas inte för `none`.
 */
it('ställer Count och Unit på en rad under Repeat every med sr-only-etiketter', function () {
    expect(Lang::get('ui.item.schedule.form.repeat_every', [], 'en'))->toBe('Repeat every');

    $kod = uppgiftsformularetKod();

    $rubrik = uppgiftsformularetPosition($kod, "t('item.schedule.form.repeat_every')");
    $antal = uppgiftsformularetPosition($kod, 'id="interval_count"');
    $enhet = uppgiftsformularetPosition($kod, 'id="interval_unit"');

    expect($rubrik)->toBeLessThan($antal);
    expect($antal)->toBeLessThan($enhet);

    // Båda etiketterna är `sr-only` (FormFields `label-hidden`), och
    // talfältet är smalt så att raden ryms på 375 px.
    $slut = strpos($kod, '</fieldset>', $enhet);
    $rad = substr($kod, $rubrik, (int) $slut - $rubrik);

    expect(substr_count($rad, 'label-hidden'))->toBe(2);
    expect($rad)->toContain('class="w-20"');

    // Raden ritas bara när typen kräver intervallfälten (`interval`).
    expect($kod)->toContain('<fieldset v-if="interval"');
    expect($kod)->not->toContain('overflow-x');
});

/*
 * Klart när: Save står under en linje sist i ramen.
 */
it('lägger Save under en linje sist i ramen', function () {
    $kod = uppgiftsformularetKod();

    expect($kod)->toMatch('/<div class="border-t border-border p-4">\s*<UiButton type="submit"/s');
    expect($kod)->not->toContain('sticky');

    // Save står efter det sista fältet.
    expect(uppgiftsformularetPosition($kod, 'type="submit"'))
        ->toBeGreaterThan(uppgiftsformularetPosition($kod, 'id="default_gtd_list"'));
});

/*
 * Klart när: fält, id:n, namn, villkor, valideringen och det PATCH:en och
 * POST:en skickar är oförändrade. Detta prov låser id:na och namnen;
 * beteendet prövas i SchemavyTest och NyUppgiftTest.
 */
it('behåller fältens id och namn', function () {
    $kod = uppgiftsformularetKod();

    foreach ([
        'title', 'notes', 'recurrence_type', 'interval_count', 'interval_unit',
        'anchor_date', 'lead_days', 'gtd_list', 'default_gtd_list',
    ] as $fält) {
        expect($kod)->toContain("id=\"{$fält}\"");
        expect($kod)->toContain("name=\"{$fält}\"");
    }
});

// --- det tredje läget: process (M128 · issue 2117) --------------------------

/*
 * Klart när: formuläret har ett tredje läge som postar till bearbetningens
 * rutt med `target`. Läget avgörs av `processUrl` och inte av `schedule`,
 * som i processläget är satt för att fälten ska förifyllas som vid
 * redigering. Skapandet och redigeringen nås bara när `processUrl` är null.
 */
it('har ett tredje läge som postar bearbetningen med target', function () {
    $kod = uppgiftsformularetKod();

    expect($kod)->toContain('processUrl: { type: String, default: null }')
        ->toContain('processTarget: { type: String, default: null }')
        ->toContain('const isProcess = props.processUrl !== null;')
        ->toContain('form.post(props.processUrl')
        ->toContain('target: props.processTarget')
        ->toContain("emit('processed')")
        ->toContain("emit('failed'");

    // Knappen heter som i dag: *Process*.
    expect($kod)->toContain("t('inbox.page.process_confirm')");
    expect(Lang::get('ui.inbox.page.process_confirm', [], 'en'))->toBe('Process');

    // Listan ritas som vid skapandet — `gtd_list`, förvalt *Next* — och
    // redigeringens *List when it repeats* hålls borta ur läget.
    expect($kod)->toContain('showProcessList');
    expect($kod)->toContain('!isProcess');
    expect(Lang::get('ui.item.schedule.form.gtd_list', [], 'en'))->toBe('List');
});

/*
 * Klart när: bearbetningens kropp bär `anchor_date` och aldrig `due_at`.
 * Servern avvisar de två tillsammans, och formuläret har bara det datum
 * fältet — det valda förfallet är `anchor_date` i alla tre lägena.
 */
it('skickar aldrig due_at från formuläret', function () {
    expect(uppgiftsformularetKod())->not->toContain('due_at');
});

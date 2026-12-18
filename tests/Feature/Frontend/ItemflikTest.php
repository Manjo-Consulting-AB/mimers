<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\Loan;
use App\Models\User;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 102 · Itemets flikrad. Se
 * resources/js/pages/Containers/Items/Show.vue,
 * resources/js/components/UiTabs.vue, resources/js/components/itemPresentation.js,
 * [[ADR-0041 Itemets vy]] § Beslut, [[ADR-0042 Designsystemet]] § Beslut och
 * [[M17 Designsystemet]] § 102.
 *
 * **Filen prövar en omfördelning och ett krav.** Omfördelningen är att de sex
 * propar som i dag renderas på en enda lång sida — fälten, relationerna,
 * bilagorna, schemana, utlåningen och taggarna — nu ligger i var sin flik.
 * Kravet är att **utlåningen får en flik trots att bilden inte ritar någon**:
 * en yta ingen hittar är samma sak som en yta som inte finns, och det är
 * 62a:s och 67c:s egen motivering.
 *
 * **Raden hade sex flikar, fick sju i issue 116 och åtta i issue 154.**
 * Historiken är den som kom med 116 — bildens sista flik, den som issue 102
 * lämnade utanför därför att `audit_log` ännu inte instrumenterats — och hon
 * är det ENDA undantaget från satsen att ingen ny ändpunkt tillkommer: hennes
 * rader är en ny prop ur App\Http\Controllers\ItemController::show(), och den
 * hämtas bara när fliken är aktiv (HistorikflikTest § *"itemets rader hämtas
 * bara när historikfliken är aktiv"*). **Informationsfliken är den åttonde och
 * kostar ingenting**: den ritar samma `item`-prop som översikten, och fälten
 * flyttade dit från översikten i issue 154 — det är därför proven om fälten
 * nedanför byter flik och inte förväntan.
 *
 * **`history` är därför inte längre en av bildens GLOBALa rader**, och det är
 * en ändring i det här provet: listan över rader som inte får bli flikar
 * tappar den. Bilden ritar en global vänstermeny med egna rader för Struktur,
 * Karta, Uppgifter, Dokument och Kostnader — men historiken är ingen global
 * rad, den ligger inuti containerns ram som varje annan flik
 * ([[ADR-0041 Itemets vy]] § Beslut). Issue 102 läste fel när den räknade den
 * dit, och issue 116 rättar det.
 *
 * **Ingen ny ändpunkt utom historikens.** Provet begär varje fliks adress som
 * inloggad medlem: svarar den inte är fliken en död länk, och en flik som
 * kräver en ny kontrollermetod är ett fynd i PR:ens `## Frågor och antaganden`
 * och ingen ändpunkt i smyg.
 *
 * **Flikens adress bär den aktuella förekomsten.** Varje flik skriver samma
 * `?path=` som adressen den står i, i ordningen `path` före `tab`, så att ett
 * flikbyte stannar på samma förekomst och `UiTabs` känner igen raden man står
 * på. Provet läser formen i källkoden: den går inte att köra utan en webbläsare
 * med en riktig väg i adressen.
 *
 * **Det som INTE prövas här** är det som kräver en webbläsare: att raden ser ut
 * som `struktur - item.jpeg`, att den aktiva fliken lyser, och att
 * tangentbordet tar sig genom den. Formen på `UiTabs` prövas i FlikradTest,
 * träffytan i GenomgangTest, och handprovet står i PR-kroppen.
 *
 * **Fliklistan läses i källkoden.** Den bor i vyns egen `computed` och inte i
 * en modul: containern delar sin rad mellan layouten och inställningssidan och
 * behövde därför `containerSections.js`, men itemets rad har en enda anropare.
 * Samma sorts källkodsprov som ItemrelationvyTest och ForekomstvagTest gör på
 * samma fil — en mall går inte att köra, och det som går att läsa är formen.
 *
 * Hjälparna har prefixet `itemflik` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett konto med en medlem som äger en container.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function itemflikKontext(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);
    $container = Container::factory()->for($konto, 'account')->create();

    return [$konto, $anvandare, $container];
}

/**
 * Ett item i containern med sammanhängande `created_by_*`.
 *
 * @param  array<string, mixed>  $attribut
 */
function itemflikItem(Container $container, string $namn, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create(array_merge([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ], $attribut));
}

/**
 * Itemets detaljvy som URL.
 */
function itemflikUrl(Container $container, Item $item): string
{
    return "/containers/{$container->ulid}/items/{$item->ulid}";
}

/**
 * Källkoden med kommentarer borta. Samma tre slag som GenomgangTest rensar:
 * blockkommentarer, HTML-kommentarer och radkommentarer — docblocken är
 * svenska med flit (AGENTS.md § Språk i koden), och en regel som letar efter en
 * markup ska inte kunna nöjas av en mening i ett docblock.
 */
function itemflikKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Fliklistan: stycket från `const tabs = computed(` till radens `});`.
 *
 * Raden är den ENDA listan över itemets flikar, och proven nedan läser den
 * i stället för en avskrift: en avskrift hade bevisat att testet och koden
 * säger samma sak, inte att vyn gör det.
 */
function itemflikTabbar(string $vy): string
{
    $start = strpos($vy, 'const tabs = computed(');

    expect($start)->not->toBeFalse('vyn bygger ingen flikrad');

    $slut = strpos($vy, '});', (int) $start);

    expect($slut)->not->toBeFalse('flikraden stänger aldrig');

    return substr($vy, (int) $start, (int) $slut - (int) $start);
}

/**
 * Nycklarna i fliklistan, i ritad ordning.
 *
 * @return list<string>
 */
function itemflikNycklar(string $vy): array
{
    preg_match_all("/key: '(\w+)'/", itemflikTabbar($vy), $träffar);

    return $träffar[1];
}

/**
 * Etikettnycklarna i fliklistan, i ritad ordning — de nycklar `t()` slår upp.
 *
 * @return list<string>
 */
function itemflikEtiketter(string $vy): array
{
    preg_match_all("/label: t\('([\w.]+)'\)/", itemflikTabbar($vy), $träffar);

    return $träffar[1];
}

/**
 * Fliklistan rad för rad: nyckel → radens egen källkod.
 *
 * Raden delas vid `{ key: '`, så provet kan läsa vad EN flik gör utan att
 * pinnas vid ordningen mellan radens fält — den som byter plats på `href` och
 * `count` ska inte fälla ett prov om räknaren.
 *
 * @return array<string, string>
 */
function itemflikRader(string $vy): array
{
    $rader = [];

    foreach (explode("{ key: '", itemflikTabbar($vy)) as $bit) {
        if (preg_match("/^(\w+)'/", $bit, $namn) !== 1) {
            continue;
        }

        $rader[$namn[1]] = $bit;
    }

    return $rader;
}

/**
 * Panelerna: flikens nyckel → källkoden för panelen, från taggen grinden står
 * i till taggen nästa fliks grind står i.
 *
 * Varje panel har EXAKT en grind och den står först i sin tagg — det är formen
 * `v-if="activeTab === '<nyckel>'"`, och den är bindande för vyn: en panel som
 * grindas på något annat sätt går inte att skilja från en granne. Fragmentet
 * börjar därför i taggens `<`, så att panelens eget namn — `<ItemLoanSection`
 * — står i dess egen text och inte i grannens.
 *
 * @return array<string, string>
 */
function itemflikPaneler(string $vy): array
{
    preg_match_all(
        '/v-if="activeTab === \'(\w+)\'"/',
        $vy,
        $träffar,
        PREG_OFFSET_CAPTURE,
    );

    $kanter = array_map(
        fn (array $träff): int => (int) strrpos(substr($vy, 0, $träff[1]), '<'),
        $träffar[0],
    );

    $paneler = [];

    foreach ($träffar[1] as $index => $nyckel) {
        $start = $kanter[$index];
        $slut = $kanter[$index + 1] ?? strlen($vy);

        $paneler[$nyckel[0]] = substr($vy, $start, $slut - $start);
    }

    return $paneler;
}

/**
 * Kör en snutt mot resources/js/components/itemPresentation.js i node, samma
 * väg som ItemdetaljTest och av samma skäl: modulen går att köra, och en mall
 * gör det inte.
 */
function itemflikKor(string $skript, string $modul = 'js/components/itemPresentation.js'): string
{
    $kod = implode("\n", [
        "const { pathToFileURL } = await import('node:url');",
        'const m = await import(pathToFileURL('
            .json_encode(resource_path($modul), JSON_UNESCAPED_SLASHES).').href);',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * Klart när: itemets vy har en flikrad byggd av UiTabs.
 *
 * Raden är komponenten från issue 100 och inte en egen rad markup: formen,
 * tangentbordet och den aktiva fliken bor där, och två flikrader glider isär
 * inom samma milstolpe. Provet fäster raden vid itemets namn, läser flikarnas
 * ordning ur vyns egen lista, och begär varje adress — en flik som inte svarar
 * är en död länk.
 */
it('itemets vy har en flikrad byggd av UiTabs', function () {
    withoutVite();

    [, $anvandare, $container] = itemflikKontext();
    $motorn = itemflikItem($container, 'Motorn');

    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    expect($vy)->toContain("import UiTabs from '../../../components/UiTabs.vue'")
        ->toContain('<UiTabs')
        ->toContain(':tabs="tabs"')
        // `label` är tablistens tillgängliga namn och är itemets namn — samma
        // namn rubriken bär, och det som säger vilket item raden hör till.
        ->toContain(':label="item.name"');

    // Sex flikar sedan issue 1339 ([[ADR-0082 Kartan är relationernas yta]]
    // § 1): Overview, Documents, Costs, Tasks, Loans, History. Relationsfliken
    // har utgått, som informations- och taggfliken före den (issue 332);
    // nycklarna `attachments` och `schedules` står still.
    expect(itemflikNycklar($vy))->toBe([
        'overview',
        'attachments',
        'costs',
        'schedules',
        'loans',
        'history',
    ]);

    expect(itemflikEtiketter($vy))->toBe([
        'item.show.overview',
        'item.attachment.heading',
        'item.cost.heading',
        'item.schedule.heading',
        'item.loan.heading',
        'audit.history.heading',
    ]);

    // Och de visade orden är ADR:ens.
    expect(array_map(fn (string $nyckel): string => trans("ui.{$nyckel}", [], 'en'), itemflikEtiketter($vy)))
        ->toBe(['Overview', 'Documents', 'Finances', 'Tasks', 'Loans', 'History']);

    foreach (itemflikEtiketter($vy) as $nyckel) {
        $mening = trans("ui.{$nyckel}", [], 'en');

        expect($mening)->not->toBe("ui.{$nyckel}", "{$nyckel} saknas");
        expect(trim($mening))->not->toBe('');
    }

    // Adressen: itemets egen sökväg, `?tab=` för varje flik utom
    // vilotillståndet, och den aktuella förekomsten med in i fliken.
    //
    // Ordningen är `path` FÖRE `tab`, och den är bindande: adressen man står i
    // innehåller samma `path`, och det är den likheten `UiTabs` jämför. Byts
    // ordningen tänds ingen flik så snart en väg är vald.
    $bar = itemflikTabbar($vy);

    expect($bar)->toContain('`/containers/${props.container.ulid}/items/${props.item.ulid}`')
        ->toContain('?path=${path}&tab=${key}')
        ->toContain('?tab=${key}')
        // Översikten är frånvaron av `tab` och ingenting annat: sökvägen
        // allena, med `?path=` när adressen har en och utan när den inte har
        // det (arkitektens svar på frågan om förekomsten).
        ->toContain('href: `${base}${here}`');

    preg_match_all("/tabHref\('(\w+)'\)/", $bar, $träffar);

    expect($träffar[1])->toBe(['attachments', 'costs', 'schedules', 'loans', 'history']);

    // Och varje flik svarar. Ingen ny ändpunkt: adresserna är itemets egen
    // rutt med en querysträng på, och kontrollern är orörd av issuen.
    foreach (itemflikNycklar($vy) as $nyckel) {
        $adress = itemflikUrl($container, $motorn).($nyckel === 'overview' ? '' : "?tab={$nyckel}");

        actingAs($anvandare)->get($adress)->assertOk();
    }
});

/*
 * Klart när: "fliken Kostnader finns i itemets flikrad".
 *
 * Fliken är bildens *Kostnader* och kom med issue 168, när ytan den visar
 * byggdes — den rad issue 102 lämnade utanför därför att `item_transaction` bara
 * nåddes genom `/api`. Den ligger näst sist, före historiken, precis som i
 * containerns egen flikrad ([[ADR-0050 Desktopdesignen]] § 4), och den bär
 * sitt eget ord: etiketten är `item.cost.heading`, samma rubrik som sektionen
 * strax under den, så fliken och ytan inte kan säga olika saker.
 *
 * Provet läser vyns EGEN lista, som proven ovan, och fäster raden vid tre
 * saker: nyckeln `costs`, adressen `tabHref('costs')` och panelen
 * `ItemCostSection`. Räknaren är `costs`-proppens längd — en flik som visar en
 * lista räknar den, och en nolla säger att listan är tom.
 */
it('har fliken Kostnader i itemets flikrad', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    $nycklar = itemflikNycklar($vy);

    expect($nycklar)->toContain('costs');

    // Före Tasks, Loans och History (ADR-0068 § 4).
    expect(array_search('costs', $nycklar, true))->toBe(2);
    expect($nycklar[count($nycklar) - 1])->toBe('history');

    $rad = itemflikRader($vy)['costs'];

    expect($rad)->toContain("label: t('item.cost.heading')")
        ->toContain("href: tabHref('costs')")
        ->toContain('props.costs.length');

    expect(itemflikPaneler($vy)['costs'])->toContain('<ItemCostSection');
});

/*
 * Klart när: alla sex befintliga propar når sin flik.
 *
 * Fälten, relationerna, bilagorna, schemana, utlåningen och taggarna ritas
 * alla i dag, och omfördelningen ska inte tappa en enda av dem. Provet fäster
 * var och en vid sin panel och prövar att ingen av dem ritas i en annan: en
 * prop som ritas på två flikar är samma yta två gånger, och den som försvinner
 * i en omfördelning är den här filens hela ärende.
 *
 * **Historiken prövas i samma tabell och är det sjunde ytan** (issue 116).
 * Den kom till efter issue 102, så den hör inte till de sex — men den hör
 * till samma regel, och en flik vars innehåll ritas i en annan flik är precis
 * felet den här tabellen finns för att fånga. Att den står här i stället för i
 * ett eget prov är med flit: det är samma påstående.
 *
 * **Fälten flyttade till informationsfliken i issue 154**, och den flytten är
 * det här provets ärende i den här sessionen: en yta som byter flik är precis
 * vad tabellen finns för att fånga, och den som blev kvar på översikten —
 * snabbfakta — prövas där den nu står.
 *
 * **Versionerna kom till historikfliken i issue 413** och prövas därför i
 * samma tabell: *Earlier versions* hör till *History* och till ingen annan
 * flik.
 */
it('alla sex befintliga propar når sin flik', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    // Panel för panel: markören är den prop eller det anrop som bär ytan.
    $ytor = [
        'overview' => ['<ItemFieldGrid', ':item="item"'],
        'attachments' => ['<ItemAttachmentSection', ':attachments="attachments"', ':variants="variants"'],
        'schedules' => ['<ScheduleListSection', ':groups="itemTasks.groups"', ':completed="itemTasks.completed"', ':include-children="includeChildren"'],
        'loans' => ['<ItemLoanSection', ':open-loan="openLoan"', ':loan-history="loanHistory"'],
        'costs' => ['<ItemCostSection', ':costs="costs"', ':cost-defaults="costDefaults"'],
        'history' => ['<ItemVersionSection', '<HistoryRow', 'v-for="row in history"', ':row="row"'],
    ];

    $paneler = itemflikPaneler($vy);

    foreach ($ytor as $nyckel => $markörer) {
        expect(array_key_exists($nyckel, $paneler))->toBeTrue("fliken {$nyckel} finns inte");

        foreach ($markörer as $markör) {
            expect(str_contains($paneler[$nyckel], $markör))->toBeTrue(
                "{$markör} når inte fliken {$nyckel}",
            );
        }
    }

    // Och bara där. Varje ytas första markör är dess namn, och den får bara
    // stå i sin egen panel.
    foreach ($ytor as $nyckel => $markörer) {
        foreach (array_keys($ytor) as $annan) {
            if ($annan === $nyckel) {
                continue;
            }

            expect(str_contains($paneler[$annan], $markörer[0]))->toBeFalse(
                "{$markörer[0]} ritas både på {$nyckel} och på {$annan}",
            );
        }
    }

    // Och de sex proparna är desamma som förut: ingen ny ändpunkt, ingen ny
    // fråga. Fälten kommer ur samma `ItemResource` som allt annat — sedan
    // issue 420 ur `customFieldRows()`, som ritar containerns fält och
    // itemets egna på samma sätt.
    expect($vy)->toContain('<ItemFieldGrid :item="item" :locale="formatLocale"');

    $rutnat = (string) preg_replace('#/\*.*?\*/#s', '', File::get(resource_path('js/components/ItemFieldGrid.vue')));

    expect($rutnat)->toContain("import { customFieldRows } from './fields/fieldPresentation.js'")
        ->toContain('customFieldRows(props.item, props.locale, t, {')
        ->toContain('timezone: props.timezone')
        ->toContain('canEdit: props.editable');

    // Länken *Show all fields* är borta (issue 332): informationsfliken finns
    // inte längre, och fältrutnätet byggs i issue 333.
    expect(itemflikPaneler($vy)['overview'])->not->toContain('item.show.all_fields');

    expect($vy)->not->toContain('informationHref');
});

/*
 * Räknaren på en flik (issue 99 · [[ADR-0042 Designsystemet]] § Beslut).
 *
 * Talet är antalet rader fliken ritar — motparterna i sina tre grupper,
 * bilagorna, schemana, utlåningarna, taggarna — och det kommer ur en prop som
 * redan finns. En flik som ritar en lista bär sin räknare även när den är
 * noll: `0` säger att listan är tom och en saknad räknare att det inte finns
 * någon lista. Översikten bär `null` — den ritar itemets eget innehåll och
 * ingen lista över något annat — och `UiTabs` skiljer de två åt (issue 100).
 */
it('räknar raderna på fliken och bär inget tal där ingen lista finns', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    $rader = itemflikRader($vy);

    expect(array_keys($rader))->toBe(itemflikNycklar($vy));

    expect($rader['overview'])->toContain('count: null');

    $listor = [
        'attachments' => ['props.attachments'],
        'schedules' => ['props.schedules'],
        'loans' => ['props.loanHistory', 'props.openLoan'],
        // Kostnadsfliken ritar itemets rader, och räknaren är deras antal —
        // en nolla säger att listan är tom (issue 168).
        'costs' => ['props.costs'],
    ];

    foreach ($listor as $nyckel => $proppar) {
        expect($rader[$nyckel])->not->toContain('count: null');
        expect($rader[$nyckel])->toContain('count: rows(');

        foreach ($proppar as $propp) {
            expect(str_contains($rader[$nyckel], $propp))->toBeTrue(
                "räknaren på {$nyckel} räknar inte sin egen lista",
            );
        }
    }
});

/*
 * Klart när: utlåningen har en egen flik.
 *
 * Utlåningen har ingen rad i bilden, och kravet är att den ändå får en plats:
 * en yta ingen hittar är samma sak som en yta som inte finns (62a och 67c).
 * Provet faller om fliken saknas, om sektionen flyttar in i en annan flik, och
 * om adressen inte svarar.
 *
 * Itemets enda status en annan medlem behöver se på en sekund är just den
 * öppna utlåningen — därför står en riktig utlåning i provet och inte ett tomt
 * item: räknaren ska räkna den öppna som en rad, och fliken ska visa den.
 */
it('utlåningen har en egen flik', function () {
    withoutVite();

    [, $anvandare, $container] = itemflikKontext();
    $motorn = itemflikItem($container, 'Motorn');

    $oppen = Loan::factory()->for($motorn, 'item')->create([
        'borrower_name' => 'Grannen',
        'lent_at' => '2026-09-01',
        'returned_at' => null,
    ]);

    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    expect(itemflikNycklar($vy))->toContain('loans');
    expect(itemflikEtiketter($vy))->toContain('item.loan.heading');

    // Sektionen ritas i utlåningsfliken och i ingen annan.
    $paneler = itemflikPaneler($vy);

    expect($paneler['loans'])->toContain('<ItemLoanSection');

    foreach (array_keys($paneler) as $nyckel) {
        if ($nyckel !== 'loans') {
            expect($paneler[$nyckel])->not->toContain('<ItemLoanSection');
        }
    }

    // Och adressen svarar, med samma propar som förut: den öppna utlåningen
    // och historiken kommer ur detaljvyns props, inte ur en ny fråga.
    actingAs($anvandare)->get(itemflikUrl($container, $motorn).'?tab=loans')
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Show')
            ->where('openLoan.ulid', $oppen->ulid)
            ->where('openLoan.borrower_name', 'Grannen')
            ->has('loanHistory', 0)
        );
});

/*
 * Klart när: flikraden ligger inuti containerns ram.
 *
 * **Itemet bor i containern** ([[ADR-0041 Itemets vy]] § Beslut), och
 * [[ADR-0042 Designsystemet]] § Beslut står fast vid det. Bilden ritar en
 * global vänstermeny med egna rader för Struktur, Karta, Uppgifter, Dokument
 * och Kostnader; den tas inte in, och det är avgjort två gånger. Ramen är
 * `ContainerLayout` — containerns namn och flikrad ur issue 101 — som sidan
 * deklarerar i sin kedja sedan issue 275, och itemets flikrad står i dess slot
 * (mallen är nu mallens rot, så avgränsningen är första och sista
 * `<template>`, Beslut 6).
 *
 * Provet faller på tre sätt en global navigering hade kunnat smyga in: en egen
 * layout i vyn, en andra `<nav>`, eller en adress som lämnar containern. Det
 * fjärde är fliklistan själv: ingen av de globala raderna får finnas som flik.
 *
 * **Historiken står inte längre i den listan** (issue 116). Bilden ritar den i
 * vänstermenyn, men produkten lägger den inuti containerns ram — som en
 * sjunde flik jämte de sex andra, med sin egen rutt under `/containers/`. Att
 * den FINNS som flik är alltså rätt, och den är kvar i samma slot som resten.
 */
it('flikraden ligger inuti containerns ram', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    // Ramen är mallens rot sedan issue 275: sidan deklarerar sin layoutkedja i
    // `defineOptions` i stället för att wrappa innehållet i `ContainerLayout`.
    // Avgränsningen är därför mallens första och sista tagg (Beslut 6).
    $start = strpos($vy, '<template>');
    $slut = strrpos($vy, '</template>');

    expect($start)->not->toBeFalse('vyn har ingen mall');
    expect($slut)->not->toBeFalse('mallen stängs aldrig');

    // Flikraden står INUTI ramen — mellan öppningen och stängningen — och
    // alltså i layoutens slot, jämte brödsmulan och namnet.
    expect(substr($vy, (int) $start, (int) $slut - (int) $start))->toContain('<UiTabs');

    // Skalet deklareras inte om här i mallen: containerns ram bär det, och
    // sedan issue 275 bor den i kedjan — ingen layouttagg står i vyn.
    expect($vy)->not->toContain('<AppLayout');

    // EN navigering i vyn, och det är brödsmulan. En global meny hade varit
    // en <nav> till — eller en sidopanel, som bilden ritar den.
    expect(preg_match_all('/<nav\b/', $vy))->toBe(1, 'vyn ritar en navigering utöver brödsmulan');
    expect($vy)->toContain(':aria-label="t(\'item.show.breadcrumb\')"');
    expect($vy)->not->toContain('<aside');

    // Och varje adress vyn bygger stannar i containern. En global rad hade
    // pekat någon annanstans — /structure, /map eller vad den nu hette.
    preg_match_all('/[`\'"](\/[^`\'"]*)[`\'"]/', $vy, $träffar);

    expect($träffar[1])->not->toBeEmpty();

    foreach ($träffar[1] as $adress) {
        expect($adress)->toStartWith('/containers/', "vyn pekar utanför containern: {$adress}");
    }

    // Ingen av bildens globala rader finns som flik: de är ytor i containerns
    // ram i den här produkten, inte egna sidor.
    //
    // **`history` står inte i listan, och det är ändringen issue 116 gör.**
    // Bilden ritar historiken som en GLOBAL rad i vänstermenyn; den här
    // produkten lägger den inuti containerns ram, som en sjunde flik jämte de
    // sex andra. Att den alltså FINNS som flik är rätt, och ett prov som
    // fortfarande förbjöd namnet hade fällt den riktiga lösningen.
    //
    // **`costs` lämnade listan i issue 168, av samma skäl.** Bildens globala
    // rad *Kostnader* blev itemets egen kostnadsflik — [[ADR-0050
    // Desktopdesignen]] § 8 lägger ytan på itemet — och plusknappens menyrad
    // *Kostnad* leder dit. Kvar i listan står de tre som fortfarande vore en
    // global navigering.
    $flikar = itemflikNycklar($vy);

    foreach (['structure', 'map', 'documents'] as $global) {
        expect(in_array($global, $flikar, true))->toBeFalse(
            "bildens globala rad {$global} har blivit en flik",
        );
    }
});

/*
 * Klart när: anteckningen och beskrivningen står på översiktsfliken.
 *
 * De är två fält sedan issue 96 — beskrivningen säger vad itemet ÄR,
 * anteckningen vad användaren VET om det — och [[ADR-0041 Itemets vy]]
 * § Beslut säger att de inte är en rad bland tillverkare och modell.
 * Beskrivningen står överst på översikten, och anteckningen har sedan
 * M42 · issue 325 en egen ruta längre ned ([[ADR-0066 Itemets anteckning]]
 * § 4), där den ritas ur `notesHtml`. Provet skiljer dem åt på tre ställen:
 * ytorna på översikten, fältlistan på informationsfliken, och modulen som
 * bygger listan — `customFieldRows` lämnar dem ifrån sig, och det prövas på den
 * modul klienten importerar.
 *
 * Att båda ligger på översikten är punkt 4 i arkitektens svar: det finns
 * ingen sjunde flik som bär de två styckena, och en detaljflik hade betytt
 * att fältlistan stod någon annanstans än itemets egen text.
 */
it('står anteckningen och beskrivningen på översiktsfliken', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    $paneler = itemflikPaneler($vy);

    // Beskrivningen står kvar på översikten, och anteckningen har flyttat in
    // i sin egen ruta (M42 · issue 325 · [[ADR-0066 Itemets anteckning]]
    // § 4): den ritas ur `notesHtml` av ItemNotes.vue och bär inte längre en
    // egen `<dt>`.
    expect($paneler['overview'])->toContain('item.description')
        ->toContain('<ItemNotes')
        ->toContain(':notes-html="notesHtml"');

    // Informationsfliken är borta (issue 332); fältrutnätet på översikten
    // byggs i issue 333. Ingen flik bär fältlistan under tiden.
    expect(itemflikNycklar($vy))->not->toContain('details');
    expect(itemflikNycklar($vy))->not->toContain('information');

    // Regeln bor i modulen. Ett item med både beskrivning och anteckning ger
    // därför EN rad i fältlistan — tillverkaren — och de två styckena står
    // kvar orörda ovanför den. Sedan issue 420 ritas alla fält genom
    // customFieldRows() ([[ADR-0089 Egna fält på items]] § Riktning 5).
    $item = json_encode([
        'description' => 'En bronsimpeller till sjövattenpumpen.',
        'notes' => 'Bytte impeller 2024.',
        'fields' => [
            ['id' => 'a', 'label' => 'Manufacturer', 'type' => 'text', 'scope' => 'container', 'value' => 'Yanmar'],
            ['id' => 'b', 'label' => 'Model', 'type' => 'text', 'scope' => 'container', 'value' => null],
        ],
    ], JSON_UNESCAPED_UNICODE);

    $rader = itemflikKor(
        "process.stdout.write(JSON.stringify(m.customFieldRows({$item}, 'sv-SE').map((rad) => rad.label)));",
        'js/components/fields/fieldPresentation.js',
    );

    expect($rader)->toBe('["Manufacturer"]');
});

/*
 * Klart när: det finns ingen flik Information eller Tags, och `?tab=information`
 * och `?tab=tags` visar översikten (issue 332).
 *
 * Taggarna står i huvudet sedan issue 331 (ItemhuvudTest prövar deras tomma
 * rad). Ett okänt `?tab=` ger översikten via `activeTab`, och servern svarar
 * som för översikten.
 */
it('har ingen flik Information eller Tags och låter de gamla adresserna visa översikten', function () {
    withoutVite();

    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    expect(itemflikNycklar($vy))->not->toContain('information');
    expect(itemflikNycklar($vy))->not->toContain('tags');

    $paneler = itemflikPaneler($vy);

    expect(array_key_exists('information', $paneler))->toBeFalse();
    expect(array_key_exists('tags', $paneler))->toBeFalse();

    // Fallbacken: ett `?tab=` som inte är någon fliks ger översikten.
    expect($vy)->toContain("tabs.value.some((tab) => tab.key === requested) ? requested : 'overview'");

    [, $anvandare, $container] = itemflikKontext();
    $motorn = itemflikItem($container, 'Motorn');

    foreach (['information', 'tags'] as $gammal) {
        actingAs($anvandare)->get(itemflikUrl($container, $motorn)."?tab={$gammal}")
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('Containers/Items/Show')
                ->where('item.ulid', $motorn->ulid)
            );
    }
});

/*
 * Issue 786 · M174 · [[ADR-0068 Itemets sida och skapandet]] § Tillägg
 * 2026-12-18.
 *
 * Flikraden fastnar överst när man scrollat förbi den, ett nollhögt ankare
 * direkt före raden visar var raden hör hemma i sidan, och raden behåller
 * skrollen vid ett flikbyte. Ankaret står före raden i källan — annars mäter
 * `useTabAnchor` fel element.
 */
it('låter flikraden fastna överst med ett ankare direkt före', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    expect($vy)->toContain("import { useTabAnchor } from '../../../composables/useTabAnchor.js'")
        ->toContain('const tabAnchor = ref(null);')
        ->toContain('useTabAnchor(tabAnchor);');

    preg_match('/<UiTabs\b(?:"[^"]*"|\'[^\']*\'|[^>"\'])*?>/s', $vy, $träff);
    $rad = $träff[0] ?? '';

    expect($rad)->not->toBe('', 'vyn ritar ingen <UiTabs>');

    expect($rad)->toMatch('/\bsticky\b/', 'flikraden är inte sticky')
        ->toMatch('/\btop-0\b/', 'flikraden fäster inte mot fönstrets överkant')
        ->toMatch('/\bz-20\b/', 'flikraden ligger inte ovanför innehållet')
        ->toMatch('/\bbg-surface\b/', 'innehållet syns genom den fastnade raden')
        ->toMatch('/\bpreserve-scroll\b/', 'flikraden behåller inte skrollen vid flikbyte');

    expect($rad)->not->toMatch('/\bmt-8\b/', 'marginalen står kvar på raden i stället för på ankaret');

    // Ankaret är noll högt och står direkt före raden (kommentarer borta).
    expect($vy)->toMatch(
        '#<div\s+ref="tabAnchor"\s+aria-hidden="true"\s+class="mt-8"\s*/>\s*<UiTabs\b#s',
        'ankaret saknas eller står inte direkt före flikraden',
    );

    // Översiktens två länkar till en annan flik följer samma regel.
    preg_match_all('/<Link\b((?:"[^"]*"|\'[^\']*\'|[^>"\'])*?)>/s', $vy, $lankar);

    $medSkroll = array_values(array_filter(
        $lankar[0],
        fn (string $lank): bool => preg_match('/\bpreserve-scroll\b/', $lank) === 1,
    ));

    expect($medSkroll)->toHaveCount(2, 'översiktens två fliklänkar ska bära preserve-scroll och inga andra länkar');

    $medSkrollText = implode("\n", $medSkroll);

    expect($medSkrollText)->toContain(":href=\"tabs.find((tab) => tab.key === 'loans').href\"")
        ->toContain(':href="historyHref"');
});

/*
 * Panelerna efter raden ligger i en yta som är minst en fönsterhöjd hög, så
 * att raden kan nå toppen också när den nya fliken är kort (ADR-0068 § Tillägg
 * 2026-12-18 punkt 4).
 */
it('lägger panelerna efter raden i en yta med min-h-dvh', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    $rad = (int) strpos($vy, '<UiTabs');
    $yta = (int) strpos($vy, '<div class="min-h-dvh">');
    $oversikt = (int) strpos($vy, "<section v-if=\"activeTab === 'overview'\"");

    expect($yta)->toBeGreaterThan($rad, 'ytan med min-h-dvh börjar inte efter flikraden')
        ->and($oversikt)->toBeGreaterThan($yta, 'översiktspanelen ligger inte i ytan med min-h-dvh');

    foreach (['<ItemAttachmentSection', '<ScheduleListSection', '<ItemLoanSection', '<ItemCostSection', "<section v-if=\"activeTab === 'history'\""] as $panel) {
        expect((int) strpos($vy, $panel))->toBeGreaterThan($yta, "{$panel} ligger inte i ytan med min-h-dvh");
    }

    // Ytan stängs efter historikpanelen och innan högerkolumnen.
    expect($vy)->toMatch(
        '#</section>\s*</div>\s*</div>\s*<div class="hidden min-w-0 lg:block">#s',
        'ytan med min-h-dvh stängs inte vid mittenkolumnens slut',
    );
});

/**
 * Kör en snutt mot `useTabAnchor.js` i node med en stubbad webbläsare.
 *
 * Inertia-routern svarar på händelser på `document`, och fönstrets skroll och
 * adress är det composablen läser. Stubbarna gör att hela flödet — `before`,
 * `success`, `nextTick` och `window.scrollTo` — går att köra utan en riktig
 * webbläsare.
 */
function itemflikTabAnchor(string $skript): string
{
    $kod = implode("\n", [
        'globalThis.scrollCalls = [];',
        "globalThis.window = { navigator: { userAgent: '' }, history: { scrollRestoration: 'auto' }, location: { href: 'http://localhost/containers/C/items/I?tab=attachments' }, scrollY: 120, scrollX: 0, scrollTo(options) { globalThis.scrollCalls.push(options); }, requestAnimationFrame() {}, getComputedStyle() { return {}; } };",
        'const listeners = {};',
        "globalThis.document = { createElement() { return { innerHTML: '', content: {}, style: {}, setAttribute() {}, addEventListener() {}, removeEventListener() {} }; }, addEventListener(type, fn) { (listeners[type] ||= []).push(fn); }, removeEventListener(type, fn) { listeners[type] = (listeners[type] || []).filter((f) => f !== fn); }, getElementById() { return null; }, documentElement: {} };",
        'console.warn = () => {};',
        'const { useTabAnchor } = await import('
            .json_encode('file://'.resource_path('js/composables/useTabAnchor.js'), JSON_UNESCAPED_SLASHES).');',
        $skript,
    ]);

    $rader = [];
    $status = 0;

    exec('node --input-type=module -e '.escapeshellarg($kod).' 2>&1', $rader, $status);

    expect($status)->toBe(0, implode("\n", $rader));

    return implode("\n", $rader);
}

/*
 * Klart när: `useTabAnchor.js` scrollar bara när besöket är ett flikbyte på
 * samma item och ankaret låg ovanför fönstret. Då hamnar raden överst. Står
 * raden på sin plats rör sig sidan inte, en förhämtning räknas inte, och
 * lyssnarna tas bort vid avmontering.
 */
it('scrollar bara vid ett flikbyte med raden fastnad', function () {
    $resultat = json_decode(itemflikTabAnchor(<<<'JS'
const anchor = { value: { getBoundingClientRect: () => ({ top: -50 }) } };

useTabAnchor(anchor);

const before = listeners['inertia:before'][0];
const success = listeners['inertia:success'][0];
const besok = (url, prefetch = false) => before({ detail: { visit: { prefetch, url: new URL(url) } } });
const klar = () => success({ detail: {} });
const nu = () => globalThis.scrollCalls.length;
const results = {};

// Fastnad rad: scrollY 120 + (-50) = 70.
besok('http://localhost/containers/C/items/I?tab=costs');
klar();
await Promise.resolve();
results.fastnad = globalThis.scrollCalls.pop() ?? null;

// Står raden på sin plats rör sig sidan inte.
anchor.value = { getBoundingClientRect: () => ({ top: 10 }) };
besok('http://localhost/containers/C/items/I?tab=attachments');
klar();
await Promise.resolve();
results.paPlats = nu();

// En förhämtning är inget besök.
anchor.value = { getBoundingClientRect: () => ({ top: -50 }) };
besok('http://localhost/containers/C/items/I?tab=costs', true);
klar();
await Promise.resolve();
results.forhamtning = nu();

// Ett annat `?path=` är ett nytt besök, inte ett flikbyte.
window.location.href = 'http://localhost/containers/C/items/I?path=A&tab=attachments';
besok('http://localhost/containers/C/items/I?path=B&tab=costs');
klar();
await Promise.resolve();
results.annanVag = nu();

// En annan sökväg är ett annat item.
window.location.href = 'http://localhost/containers/C/items/I?tab=attachments';
besok('http://localhost/containers/C/items/J?tab=costs');
klar();
await Promise.resolve();
results.annatItem = nu();

// Samma flik är inget flikbyte.
besok('http://localhost/containers/C/items/I?tab=attachments');
klar();
await Promise.resolve();
results.sammaFlik = nu();

// Översikten saknar `tab`, och saknad `tab` skiljer sig från en annan flik.
window.location.href = 'http://localhost/containers/C/items/I';
besok('http://localhost/containers/C/items/I?tab=history');
klar();
await Promise.resolve();
results.franOversikt = globalThis.scrollCalls.pop() ?? null;

// Värdet är förbrukat: nästa `success` utan besök scrollar inte.
klar();
await Promise.resolve();
results.forbrukat = nu();

process.stdout.write(JSON.stringify(results));
JS), true);

    expect($resultat)->toBe([
        'fastnad' => ['top' => 70, 'behavior' => 'instant'],
        'paPlats' => 0,
        'forhamtning' => 0,
        'annanVag' => 0,
        'annatItem' => 0,
        'sammaFlik' => 0,
        'franOversikt' => ['top' => 70, 'behavior' => 'instant'],
        'forbrukat' => 0,
    ]);

    // Och lyssnarna kopplas bort när sidan avmonteras, och valet av Inertias
    // händelser står i docblocket med skälet.
    $kod = File::get(resource_path('js/composables/useTabAnchor.js'));

    expect($kod)->toContain("router.on('before'")
        ->toContain("router.on('success'")
        ->toContain('onBeforeUnmount')
        ->toContain('removeBefore();')
        ->toContain('removeSuccess();')
        ->toContain('visit.prefetch')
        ->toContain('getBoundingClientRect().top')
        ->toContain('window.scrollTo({ top: window.scrollY + top, behavior: \'instant\' })');
});

/*
 * Klart när: kommentarerna säger varför raden fastnar, varför ankaret finns
 * och varför `preserveScroll` är av som förval, med hänvisning till ADR-0068
 * § Tillägg 2026-12-18.
 */
it('förklarar flikradens fastnande och ankaret med hänvisning till ADR-0068', function () {
    $vy = File::get(resource_path('js/pages/Containers/Items/Show.vue'));
    $flikrad = File::get(resource_path('js/components/UiTabs.vue'));

    expect($vy)->toContain('ADR-0068')
        ->toContain('Tillägg 2026-12-18')
        ->toContain('Raden fastnar överst')
        ->toContain('Ankaret före raden');

    expect($flikrad)->toContain('ADR-0068')
        ->toContain('Tillägg 2026-12-18')
        ->toContain('Förvalet är av');
});

/*
 * Klart när: en flik med noll rader ritar ingen räknare och en med rader ritar
 * talet (issue 332 · [[ADR-0068 Itemets sida och skapandet]] § 4).
 *
 * Regeln bor i en hjälpare i flikradens egen `computed`. Provet läser att den
 * gör `0` till `null` och att varje listflik går genom den, och att
 * `UiTabs` och containerns flikar är orörda.
 */
it('ritar ingen räknare på en flik med noll rader', function () {
    $vy = itemflikKod('pages/Containers/Items/Show.vue');

    expect(itemflikTabbar($vy))->toContain('const rows = (n) => (n === 0 ? null : n);');

    foreach (itemflikRader($vy) as $nyckel => $rad) {
        if ($nyckel === 'overview') {
            continue;
        }

        expect($rad)->toContain('rows(');
    }

    // Historiken är `null` så länge raderna inte hämtats, och talet därefter.
    expect(itemflikRader($vy)['history'])->toContain('props.history === null ? null : rows(props.history.length)');

    // Containerns flikar och UiTabs räknar som förut: `0` ritas där.
    $uitabs = itemflikKod('components/UiTabs.vue');
    $container = itemflikKod('layouts/containerSections.js');

    expect($uitabs)->not->toContain('rows(');
    expect($container)->not->toContain('rows(');
});

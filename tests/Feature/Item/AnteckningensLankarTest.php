<?php

use App\Actions\Item\RenderItemNotes;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/*
 * M127 · issue 2111 — länkar mellan items i anteckningen, se [[ADR-0117
 * Länkar mellan items i anteckningen]] § 1, 2, 3 och 5.
 *
 * Provet prövar ritningen som en egen Action: formerna som räknas som en
 * itemlänk, vem som får se länken, vad de övriga får se i stället, och att
 * uppslaget inte kostar en fråga per länk. Sidans och sparningens väg genom
 * ItemController prövas i AnteckningensRuttTest.php, pärmens form i
 * tests/Feature/Export/PdfParmTest.php.
 */

/**
 * @return array{0: Account, 1: User, 2: Container}
 */
function lankKontext(): array
{
    [$konto, $anvandare] = kontoMedMedlem();

    return [$konto, $anvandare, Container::factory()->for($konto, 'account')->create()];
}

function lankItem(Container $container, string $namn, ?User $skapare = null): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => ($skapare ?? User::factory()->create())->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

function lankRita(?string $anteckning, ?User $lasare): ?string
{
    return (new RenderItemNotes)->handle($anteckning, $lasare);
}

/**
 * Antalet frågor under $anrop som läser `item`-tabellen. Konteinerns rad
 * hämtas i en egen fråga av eager loaden och räknas inte — det här mäter
 * itemuppslaget, som ska vara ett oavsett antal länkar.
 */
function lankItemFragor(Closure $anrop): int
{
    $fragor = 0;

    DB::listen(function ($query) use (&$fragor): void {
        if (preg_match('/\bfrom\s+["`]item["`]/i', $query->sql) === 1) {
            $fragor++;
        }
    });

    $anrop();

    return $fragor;
}

/**
 * Antalet frågor under $anrop, oavsett tabell. Till skillnad från
 * lankItemFragor() syns då också en relation som laddas per item eller per
 * container — containern, ägarkontot eller omfångsuppslaget — som ett tal
 * som växer med antalet länkar.
 */
function lankFragor(Closure $anrop): int
{
    $fragor = 0;

    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $anrop();

    return $fragor;
}

/*
 * Klart när: `[Motorn](item:<ULID>)` blir en länk till itemets sida för en
 * läsare med `view`, i samma flik.
 *
 * Den relativa adressen och frånvaron av `target`/`rel` är hela kravet:
 * länkar mellan items lämnar aldrig appen, och samma flik är vad en intern
 * länk gör i webbläsaren.
 */
it('ritar en itemlänk som en relativ länk i samma flik för en läsare med view', function () {
    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $html = lankRita("Se [Motorn](item:{$motorn->ulid}).", $agare);

    expect($html)->toContain("<a href=\"/containers/{$container->ulid}/items/{$motorn->ulid}\">Motorn</a>");
    expect($html)->not->toContain('target=');
    expect($html)->not->toContain('rel=');
});

/*
 * Klart när: en klistrad adress `/containers/{c}/items/{i}`, relativ eller på
 * appens värd, ritas på samma sätt — också när itemet har flyttats.
 *
 * Adressen i anteckningen bär den GAMLA containern. Länken ska peka på itemets
 * nuvarande container, eftersom det är `{item}` som avgör och `{container}`
 * ignoreras (ADR-0117 § 1).
 */
it('ritar en klistrad relativ adress som samma länk', function () {
    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $html = lankRita("[Motorn](/containers/{$container->ulid}/items/{$motorn->ulid})", $agare);

    expect($html)->toContain("<a href=\"/containers/{$container->ulid}/items/{$motorn->ulid}\">Motorn</a>");
});

it('ritar en klistrad adress på appens egen värd som samma länk', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $html = lankRita("[Motorn](https://mimers.test/containers/{$container->ulid}/items/{$motorn->ulid})", $agare);

    expect($html)->toContain("<a href=\"/containers/{$container->ulid}/items/{$motorn->ulid}\">Motorn</a>");
    expect($html)->not->toContain('target=');
});

it('ritar enbart klistrad adress på appens egen värd som en itemlänk', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $url = "https://mimers.test/containers/{$container->ulid}/items/{$motorn->ulid}";

    $html = lankRita("Se {$url}", $agare);

    expect($html)->toContain("<a href=\"/containers/{$container->ulid}/items/{$motorn->ulid}\">");
    expect($html)->not->toContain("href=\"{$url}\"");
    expect($html)->not->toContain('target=');
});

it('lämnar en adress på en annan värd som en extern länk', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $html = lankRita("[Motorn](https://nagonannanstans.test/containers/{$container->ulid}/items/{$motorn->ulid})", $agare);

    expect($html)->toContain('target="_blank"');
    expect($html)->not->toContain('<a href="/containers/');
});

it('ritar länken mot itemets nuvarande container när itemet har flyttats', function () {
    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $nyContainer = Container::factory()->for($container->account, 'account')->create();
    $motorn->forceFill(['container_id' => $nyContainer->id])->save();

    $html = lankRita("[Motorn](/containers/{$container->ulid}/items/{$motorn->ulid})", $agare);

    expect($html)->toContain("<a href=\"/containers/{$nyContainer->ulid}/items/{$motorn->ulid}\">Motorn</a>");
});

/*
 * Klart när: ett item i en annan container som läsaren har åtkomst till blir
 * en länk. Läsaren är en gäst i den främmande containern, inte medlem i dess
 * konto.
 */
it('ritar en länk till ett item i en annan container som läsaren har åtkomst till', function () {
    [, $lasare, $container] = lankKontext();
    [$annatKonto] = kontoMedMedlem();
    $annanContainer = Container::factory()->for($annatKonto, 'account')->create();
    $motorn = lankItem($annanContainer, 'Motorn');

    beviljaAccess($annanContainer, $lasare, 'read', 'guest');

    $html = lankRita("[Motorn](item:{$motorn->ulid})", $lasare);

    expect($html)->toContain("<a href=\"/containers/{$annanContainer->ulid}/items/{$motorn->ulid}\">Motorn</a>");
});

/*
 * Klart när: ett mjukraderat item, ett item i en container i papperskorgen,
 * ett item i en överlämnad container, ett item läsaren saknar åtkomst till
 * och en okänd ULID ger alla `<del>länktext</del>` utan `href`.
 *
 * Länktexten är skriven av användaren och skiljer sig med flit från målens
 * och containrarnas namn: HTML:en får inte bära något av dem, så ingenting om
 * målet kan läcka ut (ADR-0117 § 3).
 */
it('ritar otillgängliga itemlänkar strukna utan mål och utan målens namn', function () {
    [, $agare, $container] = lankKontext();

    $raderad = lankItem($container, 'Raderad motor');
    $raderad->delete();

    $papperskorg = Container::factory()->for($container->account, 'account')->create(['name' => 'Papperskorgscontainer']);
    $iPapperskorgen = lankItem($papperskorg, 'Papperskorgsmotor');
    $papperskorg->delete();

    $overlamnadContainer = Container::factory()->for($container->account, 'account')->create(['name' => 'Överlämnad container']);
    $overlamnad = lankItem($overlamnadContainer, 'Överlämnad motor');
    [$nyAgare] = kontoMedMedlem();
    $overlamnadContainer->forceFill(['account_id' => $nyAgare->id])->save();

    [$frammandeKonto] = kontoMedMedlem();
    $frammandeContainer = Container::factory()->for($frammandeKonto, 'account')->create(['name' => 'Främmande container']);
    $utanAtkomst = lankItem($frammandeContainer, 'Främmande motor');

    $okand = (string) Str::ulid();

    $html = lankRita(implode(' ', [
        "[raderad](item:{$raderad->ulid})",
        "[papperskorg](item:{$iPapperskorgen->ulid})",
        "[överlämnad](item:{$overlamnad->ulid})",
        "[utan åtkomst](item:{$utanAtkomst->ulid})",
        "[okänd](item:{$okand})",
    ]), $agare);

    foreach (['raderad', 'papperskorg', 'överlämnad', 'utan åtkomst', 'okänd'] as $text) {
        expect($html)->toContain("<del>{$text}</del>");
    }

    expect($html)->not->toContain('href');

    foreach ([
        'Raderad motor', 'Papperskorgsmotor', 'Överlämnad motor', 'Främmande motor',
        'Papperskorgscontainer', 'Överlämnad container', 'Främmande container',
    ] as $namn) {
        expect($html)->not->toContain($namn);
    }
});

/*
 * Klart när: två läsare av samma anteckning, en med och en utan åtkomst, får
 * länk respektive struken text.
 */
it('ritar länken för en läsare med view och struken text för en utan', function () {
    [, $agare, $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');
    $anteckning = "[Motorn](item:{$motorn->ulid})";

    [, $utanAtkomst] = kontoMedMedlem();

    expect(lankRita($anteckning, $agare))->toContain('<a href=');
    expect(lankRita($anteckning, $utanAtkomst))->toContain('<del>Motorn</del>');
    expect(lankRita($anteckning, $utanAtkomst))->not->toContain('href');
});

/*
 * Klart när: en anteckning med tio länkar till items slår upp dem med en
 * fråga.
 *
 * Räknat med DB::listen, och alla tabeller räknas: antalet frågor under
 * ritningen är detsamma för två länkar i två containrar som för tio länkar i
 * tre. Låg länkar i SAMMA container hade bara prövat itemuppslaget — ett
 * `with('container')` utan ägarkonto, eller ett omfångsuppslag per container,
 * hade gömt sig bakom ett tal som såg konstant ut. Nu växer containrarna med
 * länkarna, så en relation som laddas per item eller per container fälls.
 */
it('slår upp länkar i flera containrar med ett konstant antal frågor', function () {
    Carbon::setTestNow('2026-12-06 12:00:00');

    [, $agare, $container] = lankKontext();

    $containrar = [
        $container,
        Container::factory()->for($container->account, 'account')->create(),
        Container::factory()->for($container->account, 'account')->create(),
    ];

    $items = [];

    for ($i = 1; $i <= 10; $i++) {
        $items[] = lankItem($containrar[($i - 1) % 3], "Item {$i}");
    }

    $lankar = fn (int $antal): string => implode(' ', array_map(
        fn (Item $item, int $i): string => "[Item {$i}](item:{$item->ulid})",
        array_slice($items, 0, $antal),
        range(1, $antal),
    ));

    // Första anropet värmer guarderna, policycachen och användarens konton;
    // de två mätningarna följer. Memon töms före varje mätning, så båda
    // ritningarna betalar för sitt eget omfångsuppslag i stället för att den
    // ena ärver den andras.
    lankRita($lankar(10), $agare);

    $tva = lankFragor(function () use ($lankar, $agare): void {
        app()->forgetScopedInstances();
        lankRita($lankar(2), $agare);
    });

    $tio = lankFragor(function () use ($lankar, $agare): void {
        app()->forgetScopedInstances();
        lankRita($lankar(10), $agare);
    });

    expect($tio)->toBe($tva);

    // Itemtabellen läses en gång, oavsett antalet länkar.
    expect(lankItemFragor(fn (): ?string => lankRita($lankar(10), $agare)))->toBe(1);

    Carbon::setTestNow();
});

/*
 * Klart när: ett anrop utan läsare ritar länkar till items som struken text,
 * och vanliga externa länkar ritas som i dag.
 *
 * Uppslaget hoppas över helt när ingen läsare finns — ingen fråga mot
 * itemtabellen, alltså ingenting som kan läcka.
 */
it('ritar itemlänkar strukna utan läsare men externa länkar som i dag', function () {
    [, , $container] = lankKontext();
    $motorn = lankItem($container, 'Motorn');

    $anteckning = "[Motorn](item:{$motorn->ulid}) och [Extern](https://example.com/sida)";

    expect(lankItemFragor(fn (): ?string => lankRita($anteckning, null)))->toBe(0);

    $html = lankRita($anteckning, null);

    expect($html)->toContain('<del>Motorn</del>');
    expect($html)->not->toContain($motorn->ulid);
    expect($html)->toContain('href="https://example.com/sida"');
    expect($html)->toContain('target="_blank"');
});

it('lämnar en anteckning utan itemlänkar orörd', function () {
    $html = lankRita('Bara [en extern länk](https://example.com) och **fet text**.', null);

    expect($html)->toContain('href="https://example.com"');
    expect($html)->toContain('<strong>fet text</strong>');
    expect($html)->not->toContain('<del>');
});

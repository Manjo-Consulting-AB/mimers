<?php

use App\Actions\Item\ResolveItemLinks;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use App\Support\ItemLinkText;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;

/*
 * M134 · issue 2188 — uppslaget som säger vilka länkade items en läsare får
 * öppna, se App\Actions\Item\ResolveItemLinks och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 4 samt
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 2–3.
 *
 * Proven prövar samma sak som anteckningens prov gör för ritningen: vilka
 * ULID:er som får en adress, vilka som aldrig får det, att en klistrad adress
 * räknas som samma länk, och att en sida med många länkar kostar ett fast
 * antal frågor.
 *
 * Hjälparna har prefixet `itemlankuppslag` — Pest lägger alla testfiler i
 * samma namnrymd när hela sviten körs.
 */

/**
 * @return array{0: Account, 1: User, 2: Container}
 */
function itemlankuppslagKontext(): array
{
    [$konto, $anvandare] = kontoMedMedlem();

    return [$konto, $anvandare, Container::factory()->for($konto, 'account')->create()];
}

function itemlankuppslagItem(Container $container, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ]);
}

/**
 * Antalet frågor under $anrop, oavsett tabell. Ett tal som växer med antalet
 * texter hade varit en fråga per rad.
 */
function itemlankuppslagFragor(Closure $anrop): int
{
    $fragor = 0;

    DB::listen(function () use (&$fragor): void {
        $fragor++;
    });

    $anrop();

    return $fragor;
}

/*
 * Klart när: `ResolveItemLinks` ger adressen för ett item läsaren har `view`
 * på.
 */
it('ger adressen för ett item läsaren har view på', function () {
    [, $agare, $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');

    $karta = app(ResolveItemLinks::class)->resolve($agare, "Se [Motorn](item:{$motorn->ulid}).");

    expect($karta)->toBe([
        $motorn->ulid => "/containers/{$container->ulid}/items/{$motorn->ulid}",
    ]);
});

/*
 * Klart när: kartan ger ingenting för ett item i en annan containers konto
 * utan åtkomst, ett mjukraderat item, ett item i en container i
 * papperskorgen, en överlämnad container eller en ULID som inte finns.
 *
 * Samma fem fall som anteckningens prov prövar för ritningen (ADR-0117 § 3).
 */
it('ger ingenting för items läsaren inte får öppna', function () {
    [, $agare, $container] = itemlankuppslagKontext();

    $raderad = itemlankuppslagItem($container, 'Raderad motor');
    $raderad->delete();

    $papperskorg = Container::factory()->for($container->account, 'account')->create();
    $iPapperskorgen = itemlankuppslagItem($papperskorg, 'Papperskorgsmotor');
    $papperskorg->delete();

    $overlamnadContainer = Container::factory()->for($container->account, 'account')->create();
    $overlamnad = itemlankuppslagItem($overlamnadContainer, 'Överlämnad motor');
    [$nyAgare] = kontoMedMedlem();
    $overlamnadContainer->forceFill(['account_id' => $nyAgare->id])->save();

    [$frammandeKonto] = kontoMedMedlem();
    $frammandeContainer = Container::factory()->for($frammandeKonto, 'account')->create();
    $utanAtkomst = itemlankuppslagItem($frammandeContainer, 'Främmande motor');

    $okand = (string) Str::ulid();

    $karta = app(ResolveItemLinks::class)->resolve($agare, implode(' ', [
        "[raderad](item:{$raderad->ulid})",
        "[papperskorg](item:{$iPapperskorgen->ulid})",
        "[överlämnad](item:{$overlamnad->ulid})",
        "[utan åtkomst](item:{$utanAtkomst->ulid})",
        "[okänd](item:{$okand})",
    ]));

    expect($karta)->toBe([]);
});

/*
 * Klart när: en klistrad adress `/containers/{container}/items/{item}`,
 * relativ och på appens värd, slås upp på samma sätt som `item:<ULID>`.
 *
 * En adress på en främmande värd är ingen itemlänk, hur mycket sökvägen än
 * liknar en (ADR-0117 § 1).
 */
it('slår upp en klistrad adress på samma sätt som item:ULID', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";

    $uppslag = app(ResolveItemLinks::class);

    expect($uppslag->resolve($agare, "Se {$adress}"))->toBe([$motorn->ulid => $adress])
        ->and($uppslag->resolve($agare, "Se https://mimers.test{$adress}"))->toBe([$motorn->ulid => $adress])
        ->and($uppslag->resolve($agare, "Se https://nagonannanstans.test{$adress}"))->toBe([]);
});

/*
 * Klart när: en absolut adress hittas även när den sitter fast i ett ord —
 * `url:https://…`, `*https://…` och liknande — med samma regel som klienten
 * (`(?<!\w)https?://`). Annars fick klienten ett itemsegment som servern
 * saknade i kartan, och ett item läsaren får öppna ritades struket.
 */
it('slår upp en absolut adress som sitter fast i ett ord', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";
    $uppslag = app(ResolveItemLinks::class);

    foreach ([
        "url:https://mimers.test{$adress}",
        "*https://mimers.test{$adress}",
        "=https://mimers.test{$adress}",
        "-https://mimers.test{$adress}",
    ] as $text) {
        expect($uppslag->resolve($agare, "Se {$text}"))->toBe([$motorn->ulid => $adress], $text);
    }
});

/*
 * Klienten delar på JavaScripts `\s`, där hårt blanksteg ingår. Servern måste
 * dela på samma ställen, annars ritas ett item läsaren får öppna som struket.
 */
it('avgränsar en adress vid hårt blanksteg, som klienten', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";
    $uppslag = app(ResolveItemLinks::class);

    foreach ([
        "Se https://mimers.test{$adress}\u{00A0}nu",
        "Se\u{00A0}{$adress}\u{00A0}nu",
        // En trasig byte i texten får inte tömma kartan.
        "Trasig \xC3 byte, se {$adress}",
    ] as $text) {
        expect($uppslag->resolve($agare, $text))->toBe([$motorn->ulid => $adress], $text);
    }
});

/*
 * Klart när: antalet frågor för att förladda tio texter med länkar till tio
 * olika items är detsamma som för en (prov med frågeräkning).
 *
 * `preload()` slår upp alla ULID:er på en sida i EN fråga, och memon gör att
 * en efterföljande `resolve()` per rad kostar noll. Containrarna växer med
 * texterna, så en relation som laddas per item eller per container fälls.
 */
it('förladdar tio texter med ett konstant antal frågor', function () {
    // Tiden står still: FragerakningTest fäller en testfil som räknar frågor
    // med DB::listen utan att frysa klockan.
    Carbon::setTestNow('2026-12-08 12:00:00');

    [, $agare, $container] = itemlankuppslagKontext();

    $texter = [];

    for ($i = 1; $i <= 10; $i++) {
        $containerMedItem = $i === 1
            ? $container
            : Container::factory()->for($container->account, 'account')->create();

        $item = itemlankuppslagItem($containerMedItem, "Item {$i}");

        $texter[] = "[Item {$i}](item:{$item->ulid})";
    }

    // Första anropet värmer guarderna, policycachen och användarens konton;
    // de två mätningarna följer. Memon töms före varje mätning, så båda
    // betalar för sitt eget omfångsuppslag.
    app(ResolveItemLinks::class)->resolve($agare, $texter[0]);

    $en = itemlankuppslagFragor(function () use ($agare, $texter): void {
        app()->forgetScopedInstances();
        app(ResolveItemLinks::class)->preload($agare, [$texter[0]]);
    });

    $tio = itemlankuppslagFragor(function () use ($agare, $texter): void {
        app()->forgetScopedInstances();
        app(ResolveItemLinks::class)->preload($agare, $texter);
    });

    expect($tio)->toBe($en);

    // Efter en förladdning kostar radernas egna uppslag ingenting.
    $uppslag = app(ResolveItemLinks::class);
    $uppslag->preload($agare, $texter);

    $efterat = itemlankuppslagFragor(function () use ($uppslag, $agare, $texter): void {
        $uppslag->resolve($agare, $texter[9]);
    });

    expect($efterat)->toBe(0);

    Carbon::setTestNow();
});

/*
 * Klart när: ett anrop utan läsare ger en tom karta, och ingen fråga ställs —
 * ingenting som kan läcka (ADR-0117 § 3).
 */
it('ger en tom karta utan läsare och frågar ingenting', function () {
    [, , $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');

    $fragor = itemlankuppslagFragor(function () use ($motorn): void {
        expect(app(ResolveItemLinks::class)->resolve(null, "[Motorn](item:{$motorn->ulid})"))->toBe([]);
    });

    expect($fragor)->toBe(0);
});

/*
 * En lång svans av skiljetecken efter en absolut adress får inte göra
 * trimningen kvadratisk. Fälten har ingen längdregel, och uppslaget körs för
 * varje läsare av sidan. Med en loop som kortar strängen och räknar om
 * parenteserna för varje tecken tog 65 000 tecken flera sekunder per text.
 */
it('trimmar en lång svans av skiljetecken i linjär tid', function () {
    config(['app.url' => 'https://mimers.test']);

    [, $agare, $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');
    $adress = "/containers/{$container->ulid}/items/{$motorn->ulid}";
    $uppslag = app(ResolveItemLinks::class);

    $start = microtime(true);
    $karta = $uppslag->resolve($agare, 'Se https://mimers.test'.$adress.str_repeat('.)', 65_000));
    $tid = microtime(true) - $start;

    expect($karta)->toBe([$motorn->ulid => $adress])
        ->and($uppslag->resolve($agare, 'https://a'.str_repeat('.', 65_000).' https://a'.str_repeat(')', 65_000)))->toBe([])
        ->and($tid)->toBeLessThan(1.0);
});

/*
 * Memon nycklas per läsare. Två läsare som löser samma text på samma instans
 * får var sin karta — annars kunde den som saknar åtkomst få ägarens.
 */
it('ger en annan läsare på samma instans sin egen karta', function () {
    [, $agare, $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');
    [, $frammande] = kontoMedMedlem();
    $text = "Se [Motorn](item:{$motorn->ulid}).";

    $uppslag = app(ResolveItemLinks::class);

    expect($uppslag->resolve($agare, $text))
        ->toBe([$motorn->ulid => "/containers/{$container->ulid}/items/{$motorn->ulid}"])
        ->and(app(ResolveItemLinks::class))->toBe($uppslag)
        ->and($uppslag->resolve($frammande, $text))->toBe([]);
});

/*
 * En osparad användare har inget id att nyckla memon på, och ett objekt-id
 * kan återanvändas av ett annat objekt. Uppslaget ger därför en tom karta i
 * stället för att minnas svaret på ett opålitligt id.
 */
it('ger en tom karta för en osparad läsare', function () {
    [, , $container] = itemlankuppslagKontext();
    $motorn = itemlankuppslagItem($container, 'Motorn');
    $osparad = User::factory()->make();

    $fragor = itemlankuppslagFragor(function () use ($osparad, $motorn): void {
        expect(app(ResolveItemLinks::class)->resolve($osparad, "[Motorn](item:{$motorn->ulid})"))->toBe([]);
    });

    expect($fragor)->toBe(0);
});

/*
 * Klart när: `RenderItemNotes` använder `ResolveItemLinks`, och anteckningens
 * befintliga prov är gröna utan att ändras
 * (tests/Feature/Item/AnteckningensLankarTest.php).
 */
it('låter anteckningens ritning använda uppslaget', function () {
    $kod = File::get(base_path('app/Actions/Item/RenderItemNotes.php'));

    expect($kod)->toContain('ResolveItemLinks::itemUlid')
        ->and($kod)->toContain('new ResolveItemLinks')
        ->and($kod)->toContain('resolveUlids(');

    // Ritningen är kvar i samma klass och anropar fortfarande uppslaget för
    // länkarna — inget eget itemuppslag skrivs i RenderItemNotes.
    expect($kod)->not->toContain("whereIn('ulid'");
});

/*
 * Klart när: `ItemLinkText::plain('Se [Motorn](item:01J…) nu')` ger
 * `Se Motorn nu`, och inget annat i texten ändras.
 */
it('ger bara länktexten ur en itemlänk', function () {
    expect(ItemLinkText::plain('Se [Motorn](item:01JABCDEFGHJKLMNPQRSTUVWXY) nu'))
        ->toBe('Se Motorn nu')
        ->and(ItemLinkText::plain('**fet** och [A \[x\]](item:01JABCDEFGHJKLMNPQRSTUVWXY)'))
        ->toBe('**fet** och A [x]')
        ->and(ItemLinkText::plain('Ingen länk alls'))->toBe('Ingen länk alls')
        ->and(ItemLinkText::plain(null))->toBeNull();
});

/*
 * Klart när: en lös `[` tidigare i texten sväljs inte in i länktexten. Bara
 * länkens egen hakparentes börjar länken, så texten före den står kvar orörd
 * (ADR-0120 § 5, "inget annat i texten ändras").
 */
it('låter en lös hakparentes stå kvar före länken', function () {
    expect(ItemLinkText::plain('Pris [okänt, se [Motorn](item:01JABCDEFGHJKLMNPQRSTUVWXY)'))
        ->toBe('Pris [okänt, se Motorn');
});

/*
 * En lång länktext får inte spränga PCRE:s stack. Utan possessiva
 * kvantifierare backar regexen genom hela texten, JIT-stacken tar slut och
 * `preg_replace_callback()` ger `null` — hela texten blev tom.
 */
it('hanterar en mycket lång länktext', function () {
    $lång = str_repeat('a', 200_000);

    expect(ItemLinkText::plain("Se [{$lång}](item:01JABCDEFGHJKLMNPQRSTUVWXY) nu"))
        ->toBe("Se {$lång} nu");
});

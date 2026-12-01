<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemLink;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 154 · Växeln i containerns itemflik och trädläget. Se
 * App\Http\Controllers\ItemController::index(),
 * App\Actions\Item\ResolveItemTree,
 * resources/js/pages/Containers/Items/Index.vue,
 * resources/js/components/ItemViewSwitch.vue,
 * resources/js/components/ItemTreeTable.vue och
 * resources/js/components/ItemStructureTree.vue.
 *
 * **Växeln har två lägen sedan issue 327** · [[ADR-0067 Itemfliken utan
 * listläge]] § 1, som ändrar [[ADR-0046 Containerns karta]]: *Träd* och
 * *Karta*. Kartan ägs av tests/Feature/Frontend/ContainerkartaTest.php. Här
 * står regeln som gäller båda: det FÖRSTA är förvalet, och ett värde som inte
 * är ett läge är samma sak som inget läge — samma linje som filtret i
 * issue 59a § Beslut 3 (en gammal länk är ingen felsida).
 *
 * **Läget är en adress.** Det står i querysträngen och ingenstans annat, och
 * `view`-proppen är serverns läsning av samma sträng som avgör vilken yta
 * sidan ritade. Provet prövar därför båda halvorna: att svaret bär läget, och
 * att växelns adresser skriver det — en växel vars länkar tappar läget ser
 * rätt ut i en strukturell kontroll och gör ingenting i en webbläsare.
 *
 * **Trädet tar samma filter som kartan.** `q`, `tags[]` och
 * `category` ger träffarna ur `ListItems`, och trädet visar varje träff plus
 * vägen från roten ned till den ([[ADR-0058 Trädet som tabell]] § 5). Utan
 * filter är trädet hela containern inom omfånget: rötter enligt [[ADR-0041
 * Itemets vy]] § Beslut, ett item med två föräldrar på båda ställena, och
 * ingenting om dem hon inte når (issue 73 § Beslut 6). Upplösningen är
 * App\Actions\Item\ResolveItemTree och skrivs inte om här: proven jämför mot
 * svaret och inte mot en avskrift av vyn.
 *
 * **Frågekostnaden är konstant.** Trädet är två frågor — itemen och kanterna
 * — oavsett hur många noder de bär, och det mäts på samma container före och
 * efter att skogen växer. Sidan ställer inga andra frågor i trädläget: den
 * som öppnar listan betalar inte för trädet (proppen finns bara där), och den
 * som öppnar trädet betalar inte för listan.
 *
 * Hjälparna har prefixet `itemtrad` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett konto med en medlem som äger en container.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function itemtradKontext(): array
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
function itemtradItem(Container $container, string $namn, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create(array_merge([
        'name' => $namn,
        'created_by_user_id' => User::factory()->create()->id,
        'created_by_account_id' => $container->account_id,
    ], $attribut));
}

/**
 * En mottagare utanför ägarkontot med en grant på $item.
 */
function itemtradMottagare(Container $container, Item $item, string $nivå = 'read'): User
{
    $mottagare = User::factory()->create();

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => $nivå,
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    return $mottagare;
}

/**
 * En kant skriven direkt i tabellen, förbi App\Actions\Item\LinkItems — samma
 * skäl som i ItemlistaTest: Actionen är garanten för att API:et aldrig skapar
 * en cykel, och garanten ska inte kunna maskera ett fel i vandringen.
 */
function itemtradKant(Item $förälder, Item $barn, string $relation = 'parent'): void
{
    ItemLink::query()->insert([
        'from_item_id' => $förälder->id,
        'to_item_id' => $barn->id,
        'relation' => $relation,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * Itemflikens adress, med en querysträng om någon ges.
 */
function itemtradUrl(Container $container, string $query = ''): string
{
    return "/containers/{$container->ulid}/items".($query === '' ? '' : "?{$query}");
}

/**
 * Källkoden med kommentarer borta — samma tre slag som GenomgangTest rensar.
 */
function itemtradKod(string $sokvag): string
{
    $kod = File::get(resource_path("js/{$sokvag}"));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#<!--.*?-->#s', '', $kod);

    return (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);
}

/**
 * Växelns lägeslista: stycket från `const views = computed(` till radens `});`.
 *
 * Listan är den ENDA förteckningen över lägena, och proven läser den i stället
 * för en avskrift: en avskrift hade bevisat att testet och koden säger samma
 * sak, inte att vyn gör det. Samma form som ItemflikTest läser flikraden med.
 */
function itemtradLagen(string $vy): string
{
    $start = strpos($vy, 'const views = computed(');

    expect($start)->not->toBeFalse('vyn bygger ingen växel');

    $slut = strpos($vy, '});', (int) $start);

    expect($slut)->not->toBeFalse('växelns lista stänger aldrig');

    return substr($vy, (int) $start, (int) $slut - (int) $start);
}

/**
 * Antalet frågor $anrop ställer, mätt efter ett omätt anrop som värmer
 * guarderna och kontocachen — samma mönster som itemlistaFrågor().
 */
function itemtradFragor(Closure $värm, Closure $anrop): int
{
    // ResolveItemScope är `scoped` och memoiserar per request i drift, men i
    // testsviten överlever den mellan HTTP-anropen. Glöm den därför inför
    // varje mätning — annars mäter man förra anropets omfång.
    app()->forgetScopedInstances();

    $värm();

    $frågor = 0;
    DB::listen(function () use (&$frågor) {
        $frågor++;
    });

    $anrop();

    return $frågor;
}

/*
 * Klart när (issue 326 · [[ADR-0067 Itemfliken utan listläge]] § 1): trädet är
 * förvalet.
 *
 * Förvalet är frånvaron av `view` och ingenting annat — samma val som
 * översiktsfliken gör med `tab` (issue 100 och 102): den aktuella adressen
 * innehåller ingen parameter, och den som öppnar fliken utan en länk landar i
 * trädet. Växelns två lägen prövas i proven om läget och filtret nedan.
 */
it('har trädet som förval', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();
    itemtradItem($container, 'Motorn');

    actingAs($anvandare)->get(itemtradUrl($container))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Index')
            ->where('view', 'tree')
            // Trädet ritar inga statusar — de hör till kartläget.
            ->where('statuses', [])
            // Trädet är hämtat, listans data är det inte.
            ->has('structure', 1)
            ->missing('items')
            ->missing('covers')
    );
});

/*
 * Klart när (issue 326 · [[ADR-0067 Itemfliken utan listläge]] § 2): ett okänt
 * läge är trädet, aldrig ett fel.
 *
 * `?view=list` är en gammal adress och landar i trädet, liksom `?view=tree`,
 * `?view[]=…`, `?view=` och skräp — den som klickat på en gammal länk är inte
 * här. Filtret i adressen gäller som vanligt.
 */
it('svarar trädet för ett okänt läge', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();
    itemtradItem($container, 'Motorn');

    foreach (['view=list', 'view=tree', 'view=skräp', 'view=', 'view[]=map'] as $fråga) {
        actingAs($anvandare)->get(itemtradUrl($container, $fråga))->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->component('Containers/Items/Index')
                ->where('view', 'tree')
                ->has('structure', 1)
                ->missing('items')
        );
    }
});

/*
 * Klart när: *Träd* visar containerns rötter enligt ADR-0041 och ett item med
 * två föräldrar på båda ställena.
 *
 * Trädet är App\Actions\Item\ResolveItemTree, oförändrat utan filter: samma
 * nodform (`{ulid, name, match, children}`), namnet stigande på varje nivå,
 * och ett item med två föräldrar på båda ställena — som två noder och inte
 * som en sammanlagd rad ([[ADR-0041 Itemets vy]] § Beslut: ingen kolumn
 * pekar ut en huvudplats). `match` är sann på varje nod utan filter
 * (issue 293 · [[ADR-0058 Trädet som tabell]] § 5).
 *
 * Rötter är de items vars samtliga föräldrar ligger utanför omfånget eller
 * saknas. Provet visar båda: en vanlig rot (båten) och en mottagare vars
 * närmaste förfader ligger utanför hennes omfång — hon ser impellern som sin
 * rot, inte motorn och inte ett tomrum där motorn skulle stått.
 */
it('visar containerns rötter och ett item med två föräldrar på båda ställena', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();

    $båten = itemtradItem($container, 'Båten');
    $motorn = itemtradItem($container, 'Motorn');
    $masten = itemtradItem($container, 'Masten');
    $impellern = itemtradItem($container, 'Impellern');

    itemtradKant($båten, $motorn);
    itemtradKant($båten, $masten);
    itemtradKant($motorn, $impellern);
    // Samma item under två föräldrar: grafen är en DAG och inte ett träd.
    itemtradKant($masten, $impellern);

    actingAs($anvandare)->get(itemtradUrl($container, 'view=tree'))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->component('Containers/Items/Index')
            ->where('view', 'tree')
            ->where('structure', [
                [
                    'ulid' => $båten->ulid,
                    'name' => 'Båten',
                    'match' => true,
                    'can_create' => true,
                    'children' => [
                        ['ulid' => $masten->ulid, 'name' => 'Masten', 'match' => true, 'can_create' => true, 'children' => [
                            ['ulid' => $impellern->ulid, 'name' => 'Impellern', 'match' => true, 'can_create' => true, 'children' => []],
                        ]],
                        ['ulid' => $motorn->ulid, 'name' => 'Motorn', 'match' => true, 'can_create' => true, 'children' => [
                            ['ulid' => $impellern->ulid, 'name' => 'Impellern', 'match' => true, 'can_create' => true, 'children' => []],
                        ]],
                    ],
                ],
            ])
    );

    // Mottagaren når impellern och ingenting annat, och hennes träd är
    // ordagrant det hon hade sett om resten inte fanns: impellern är hennes
    // rot, och ingen rad säger att något dolts (issue 73 § Beslut 6).
    $mottagare = itemtradMottagare($container, $impellern);

    actingAs($mottagare)->get(itemtradUrl($container, 'view=tree'))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page->where('structure', [
            ['ulid' => $impellern->ulid, 'name' => 'Impellern', 'match' => true, 'can_create' => false, 'children' => []],
        ])
    );
});

/*
 * Klart när: läget överlever en omladdning.
 *
 * Läget bor i adressen och ingenstans annat, och servern läser samma sträng
 * varje gång: en omladdning skickar samma URL och får samma svar. Vyn håller
 * inget `ref` med valet — det är hela skillnaden mellan en flik man kan dela
 * och en som bara finns i minnet.
 *
 * Provet prövar därför två saker: att samma adress ger samma läge två gånger,
 * och att växelns länkar SKRIVER läget. Den andra halvan är den som faller om
 * någon bygger länkarna ur ett tillstånd i stället för ur adressen.
 */
it('låter läget överleva en omladdning', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();
    itemtradItem($container, 'Motorn');

    foreach (range(1, 2) as $gång) {
        actingAs($anvandare)->get(itemtradUrl($container, 'view=tree'))->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page
                ->where('view', 'tree')
                ->has('structure', 1)
        );
    }

    $lagen = itemtradLagen(itemtradKod('pages/Containers/Items/Index.vue'));

    // Växeln har två lägen, i den ordningen: trädet är förvalet och skrivs
    // som frånvaron av parametern, kartan bär `?view=map` (issue 327 ·
    // [[ADR-0067 Itemfliken utan listläge]] § 1). `view=map` står två gånger i
    // raden — en gång för den tomma querysträngen och en för den fyllda — och
    // det är samma läge i båda.
    expect($lagen)->toContain("key: 'tree'")
        ->and($lagen)->toContain("key: 'map'")
        ->and($lagen)->not->toContain("key: 'list'")
        ->and($lagen)->toContain('view=map')
        ->and($lagen)->not->toContain('view=tree');

    // Och `current` är proppen och inte en egen läsning av adressen: vyn
    // jämför ingenting själv, för en andra läsning är en andra regel.
    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    // Sidan läser inte adressen själv. `usePage()` finns sedan issue 1163 för
    // `:return-to="page.url"` på registreringsraden, sedan issue 1164 för
    // trädtabellen och sedan issue 575 för helskärmens adress — men inget
    // annat: ingen läsning av `window.location`, ingen egen querysträng.
    expect($vy)->not->toContain('window.location')
        ->and(substr_count($vy, 'page.url'))->toBe(3)
        ->and($vy)->toContain(':return-to="page.url"');
});

/*
 * Klart när: antalet frågor för trädet är konstant oavsett antal items.
 *
 * Trädet är två frågor — itemen i omfånget och containerns kanter — och
 * slutningen sker i minnet (App\Actions\Item\ResolveItemTree § Frågekostnaden).
 * Provet mäter på SAMMA container före och efter att skogen växer från tre
 * items till tretti: samma sida, samma frågor, en större skog. Det är så
 * "inga nya frågor ställs" går att bevisa utan en webbläsare.
 *
 * Jämförelsen är mot trädlägets egen mätning och inte mot listans: de två
 * lägena hämtar olika saker med flit, och det som prövas här är att trädet
 * inte växer med antalet noder.
 */
it('kostar ett konstant antal frågor oavsett antal items', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();

    $båten = itemtradItem($container, 'Båten');
    $motorn = itemtradItem($container, 'Motorn');
    itemtradKant($båten, $motorn);

    // Frys tiden runt mätningarna så UpdateLastActiveAt skriver deterministiskt
    // (issue 80, 477).
    Carbon::setTestNow(now());

    $medTvå = itemtradFragor(
        fn () => actingAs($anvandare)->get(itemtradUrl($container, 'view=tree')),
        fn () => actingAs($anvandare)->get(itemtradUrl($container, 'view=tree')),
    );

    foreach (range(1, 30) as $i) {
        $barn = itemtradItem($container, sprintf('Del %02d', $i));
        itemtradKant($båten, $barn);
    }

    $medTrettiotvå = itemtradFragor(
        fn () => actingAs($anvandare)->get(itemtradUrl($container, 'view=tree')),
        fn () => actingAs($anvandare)->get(itemtradUrl($container, 'view=tree')),
    );

    expect($medTrettiotvå)->toBe(
        $medTvå,
        'trädet kostar fler frågor när det växer — upplösningen vandrar per nod',
    );

    Carbon::setTestNow();

    // Och komponenterna ber aldrig servern om något: trädet och växeln ritar
    // proppar, och ingen av dem hämtar eller navigerar själv.
    foreach ([
        'components/ItemTreeTable.vue',
        'components/ItemStructureTree.vue',
        'components/ItemViewSwitch.vue',
    ] as $fil) {
        $kod = itemtradKod($fil);

        foreach (['fetch(', 'axios', 'router.', 'usePage'] as $hämtning) {
            expect($kod)->not->toContain($hämtning, "{$fil} ställer en egen fråga: {$hämtning}");
        }
    }
});

/*
 * Klart när: filtret följer med genom växeln, och trädläget tar samma filter
 * som listan (issue 293 · [[ADR-0058 Trädet som tabell]] § 5).
 *
 * Sedan issue 293 filtreras trädet: `q`, `tags[]` och `category` är samma
 * filter som listan, träffarna är `ListItems` och trädet visar varje träff
 * plus vägen från roten ned till den. Växelns länkar bär fortfarande filtret
 * med sig, så den som står i en filtrerad lista och tittar på trädet kommer
 * till samma träffmängd — och ett filter som skickas i trädläget stannar där.
 *
 * Provet läser adresserna ur vyns egen växel och prövar dem mot servern: en
 * länk som tappar filtret ser rätt ut i en strukturell kontroll och gör
 * ingenting i en webbläsare.
 */
it('bär filtret med sig genom växeln', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();

    $motorn = itemtradItem($container, 'Motorn');
    itemtradItem($container, 'Masten');

    $vy = itemtradKod('pages/Containers/Items/Index.vue');
    $lagen = itemtradLagen($vy);

    // Adresserna byggs ur `filter`-proppen och ur ingenting annat — samma
    // uppslag som filterraden ritar, med bortfallna värden redan borta.
    foreach (['props.filter.q', 'props.filter.tags', 'props.filter.category'] as $källa) {
        expect($vy)->toContain($källa);
    }

    // Och växelns båda adresser byggs ur samma sträng: filtret läggs på
    // listans egen sökväg, och trädläget får `view` före det.
    expect($lagen)->toContain('base.value')
        ->and($lagen)->toContain('query');

    // Och en filtrerad adress utan läge landar i trädet sedan issue 326, med
    // filtret kvar i svaret.
    actingAs($anvandare)->get(itemtradUrl($container, 'q=Motor'))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('view', 'tree')
            ->where('filter.q', 'Motor')
            ->where('structure', [
                ['ulid' => $motorn->ulid, 'name' => 'Motorn', 'match' => true, 'can_create' => true, 'children' => []],
            ])
    );

    // Trädläget svarar med träffarna och ingenting annat: masten är ingen
    // träff och ligger inte på vägen till en, så den ritas inte.
    actingAs($anvandare)->get(itemtradUrl($container, 'view=tree&q=Motor'))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('view', 'tree')
            ->where('structure', [
                ['ulid' => $motorn->ulid, 'name' => 'Motorn', 'match' => true, 'can_create' => true, 'children' => []],
            ])
    );
});

/*
 * Klart när (issue 293 · [[ADR-0058 Trädet som tabell]] § 7): trädläget ritar
 * filterraden, och ett filter utan träffar ritar listans tomma text
 * (`item.index.filter_empty`) med de filter användaren själv satt.
 *
 * Ett OFILTRERAT tomt träd ritar rotraden och `item.index.empty`, se provet
 * om den tomma containern nedanför. Proven läser markupen, eftersom sviten
 * inte kör en webbläsare: filterraden ritas en gång utanför lägesgrenarna,
 * och den tomma texten för ett filter hänger på `hasFilter`.
 */
it('ritar filterraden i trädläget och den tomma texten för ett filter utan träffar', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();
    itemtradItem($container, 'Motorn');

    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    // Filterraden ritas en gång, i båda lägena (kartan fick den i issue 299,
    // och listläget försvann i issue 327). Komponenten är oförändrad: filtret
    // är samma querysträng i båda lägena, och växeln bär det mellan dem.
    expect(substr_count($vy, '<ItemFilterBar'))->toBe(1)
        ->and(str_contains($vy, 'v-if="view !== \'map\'"'))->toBeFalse();

    // Den tomma texten är listans nyckel, med samma sammanfattning: träffar
    // filtret ingenting säger trädet samma sak som listan och ingenting om
    // vad som dolts (issue 73 § Beslut 6).
    expect($vy)->toContain("t('item.index.filter_empty', { filters: summary })")
        ->and($vy)->toContain('structure !== null && structure.length === 0 && hasFilter');

    // Ett filter utan träffar är ett giltigt svar: tomt träd, filtret kvar.
    actingAs($anvandare)->get(itemtradUrl($container, 'view=tree&q=FinnsInte'))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('view', 'tree')
            ->where('filter.q', 'FinnsInte')
            ->where('structure', [])
    );
});

/*
 * Klart när (issue 327 · [[ADR-0067 Itemfliken utan listläge]] § 6): en
 * ofiltrerad tom container visar rotraden och `item.index.empty` under den.
 *
 * Rotraden är containerns egen rad och ritas även när trädet saknar noder —
 * villkoret som förut gömde hela tabellen är borta. Meningen under den är
 * densamma för ägaren och för en mottagare med begränsat omfång (issue 73
 * § Beslut 6): den säger att containern är tom och ingenting om vad som dolts.
 */
it('visar rotraden och den tomma texten för en ofiltrerad tom container', function () {
    withoutVite();

    [, $anvandare, $container] = itemtradKontext();

    actingAs($anvandare)->get(itemtradUrl($container))->assertOk()->assertInertia(
        fn (AssertableInertia $page) => $page
            ->where('view', 'tree')
            ->where('structure', [])
            ->has('treeRows', 0)
            ->where('filter.q', null)
    );

    $tabellen = itemtradKod('components/ItemTreeTable.vue');

    // Tabellen ritas även utan noder: rotraden står kvar.
    expect($tabellen)->not->toContain('v-if="nodes.length > 0"')
        ->and($tabellen)->toContain('{{ containerName }}');

    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    // Den tomma meningen hänger på att containern är tom och INTE på ett
    // filter; ett filter utan träffar ritar `item.index.filter_empty` i
    // stället (provet ovanför).
    expect($vy)->toContain("t('item.index.empty')")
        ->and($vy)->toContain('structure !== null && structure.length === 0');
});

/*
 * Klart när (arkitektens svar på granskningen av issue 293): ett filter som
 * skickas från trädläget stannar i trädläget.
 *
 * Filterraden submittar en GET mot samma rutt som sidan ligger på, så läget
 * måste följa med i frågan för att träfflistan ska stanna i kartan. Kartläget
 * ger därför raden `view=map`; submit, chipkryss och "rensa" går alla genom
 * samma `apply()` och bär parametern. Trädet skickar `null` — komponentens
 * standard — och då skrivs ingen `view` alls, eftersom trädet är förvalet.
 * Provet läser källkoden eftersom sviten inte kör en webbläsare.
 */
it('låter ett filter som skickas från kartläget stanna i kartan', function () {
    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    // Kartläget ger raden sitt läge; trädet skickar null.
    expect($vy)->toContain(":view=\"view === 'map' ? 'map' : null\"");

    $rad = itemtradKod('components/ItemFilterBar.vue');

    // Läget ligger i samma params-objekt som filtret, så adressen blir
    // `?view=tree&q=…` i varje väg genom `apply()`.
    expect($rad)->toContain('view: { type: String, default: null }')
        ->and($rad)->toContain('params.view = props.view');
});

/*
 * Klart när (issue 294 · [[ADR-0058 Trädet som tabell]]): trädläget ritar
 * `ItemTreeTable`, och panelen och väljaren ritar `ItemStructureTree` som
 * förut.
 *
 * Tabellen är en EGEN komponent och inte en fjärde form av trädet: en
 * tabellrad och ett led i en panel är olika element (§ Konsekvenser). Provet
 * läser vyn och de två ytorna, eftersom sviten inte kör en webbläsare.
 */
it('ritar trädtabellen i trädläget och lämnar trädet åt panelen och väljaren', function () {
    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain("import ItemTreeTable from '../../../components/ItemTreeTable.vue'")
        ->toContain('<ItemTreeTable')
        ->toContain(':nodes="structure ?? []"')
        ->toContain(':tree-rows="treeRows ?? {}"')
        ->toContain(':filtered="hasFilter"');

    // Trädläget ritar inte längre strukturträdet: komponenten står kvar för
    // panelen (issue 103) och föräldraväljaren (issue 153).
    expect($vy)->not->toContain('ItemStructureTree');

    foreach (['components/ItemStructurePanel.vue', 'components/ParentPicker.vue'] as $yta) {
        $kod = itemtradKod($yta);

        expect($kod)->toContain('<ItemStructureTree')
            ->and($kod)->not->toContain('<ItemTreeTable');
    }
});

/*
 * Klart när (issue 304 · [[ADR-0060 Itemets ikon]] § 10): första raden är
 * containerns namn, utan länk och utan fällknapp, med containerns ikon i
 * kolumnen där knappen stod. Rötterna syns alltid, så raden har ingen
 * `aria-expanded` och ingen `containerOpen` att växla.
 *
 * Rotraden är tabellens ram och inte en förekomst: den pekar ingenstans, och
 * `visibleRows` vandrar över `nodes` utan villkor.
 */
it('ritar containern som en olänkad rotrad med containerns ikon och utan fällknapp', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->not->toContain('containerOpen')
        // Rötterna syns utan klick — ingen flagga grindar vandringen.
        ->toContain('walk(props.nodes, [], 0, [])')
        ->toContain('containerIcon')
        ->toContain('fallback="container"');

    // Rotraden läses ut för sig: containerns namn finns i hela filen även som
    // etikett på en fällknapp, och provet gäller raden.
    $start = strpos($kod, 'bg-surface-muted');
    $slut = strpos($kod, '</tr>', (int) $start);
    $rot = substr($kod, (int) $start, (int) $slut - (int) $start);

    expect($rot)->toContain('{{ containerName }}')
        ->toContain('<ItemIcon')
        ->toContain(':name="containerIcon"')
        ->toContain(':color="containerIconColor"')
        ->toContain(':size="20"')
        ->toContain('tile')
        ->toContain('fallback="container"')
        // Ikonen står i samma 44 px-kolumn som itemradernas fällknappar.
        ->toContain('min-w-11');

    // Ingen knapp och ingen `aria-expanded`: raden går inte att fälla.
    expect($rot)->not->toContain('<button');
    expect($rot)->not->toContain('aria-expanded');
    expect($rot)->not->toContain('<Link');
});

/*
 * Klart när (issue 316 · [[ADR-0064 Containerns ikon]] § 5): `Index.vue`
 * skickar containerns `icon` och `icon_color` ur sidproppen `container`
 * (ContainerResource, issue 314) till trädet, så att rotraden ritar dem.
 */
it('skickar containerns ikon ur sidproppen till trädet', function () {
    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain(':container-icon="container.icon"')
        ->toContain(':container-icon-color="container.icon_color"');
});

/*
 * Klart när: fällknappen finns bara på rader med barn och bär
 * `aria-expanded` och `aria-label` ur `item.structure.expand`/`collapse`.
 *
 * Sedan issue 304 finns bara EN knapp: rotraden fälls aldrig
 * ([[ADR-0060 Itemets ikon]] § 10). Itemknappen är grindad på
 * `row.node.children.length`, så ett löv — som inte har något att fälla upp —
 * aldrig får en knapp som inte gör något.
 */
it('ger fällknappen bara till rader med barn och märker den med aria-expanded', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    // Två: fällknappen och, sedan issue 1164, plusknappen som bär om formuläret
    // under raden är utfällt.
    expect(substr_count($kod, 'aria-expanded'))->toBe(2)
        ->and($kod)->toContain('v-if="row.node.children.length > 0"')
        ->and($kod)->toContain("t('item.structure.expand', { name: row.node.name })")
        ->and($kod)->toContain("t('item.structure.collapse', { name: row.node.name })");

    // Rotraden bär ingen fällknapp alls: etiketterna med containerns namn är
    // borta tillsammans med knappen.
    expect($kod)->not->toContain('{ name: containerName }');
});

/*
 * Klart när (issue 304 · [[ADR-0060 Itemets ikon]] § 6 och 10): varje
 * itemrad ritar `ItemIcon` med itemets ikon och färg, med `tile` i storleken
 * 20, mellan fällknappen (eller platshållaren) och namnet.
 *
 * Ikonen kommer ur radens celler — vyn slår inte upp något själv — och står
 * i samma form under `md:`, eftersom den ligger i namncellen och inte i en
 * kolumn som göms.
 */
it('ritar itemets ikon mellan fällknappen och namnet', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain("import ItemIcon from './ItemIcon.vue'")
        ->toContain(':name="cells(row.node).icon"')
        ->toContain(':color="cells(row.node).icon_color"')
        ->toContain(':size="20"');

    // Ordningen i raden: knappen, platshållaren, ikonen, namnet. Rotradens
    // ikon står före knappen, så sökningen börjar vid knappen.
    $knapp = strpos($kod, 'v-if="row.node.children.length > 0"');
    $ikon = strpos($kod, '<ItemIcon', (int) $knapp);
    $namn = strpos($kod, '{{ row.node.name }}', (int) $ikon);

    expect($knapp)->not->toBeFalse('raden ritar ingen fällknapp')
        ->and($ikon)->not->toBeFalse('raden ritar ingen itemikon')
        ->and($namn)->not->toBeFalse('raden ritar inget namn');

    expect((int) $knapp)->toBeLessThan((int) $ikon)
        ->and((int) $ikon)->toBeLessThan((int) $namn);

    // Ikonen är inte grindad på skärmbredd: under `md:` gäller samma form.
    $slut = strpos($kod, '/>', (int) $ikon);
    $ikonMarkup = substr($kod, (int) $ikon, (int) $slut - (int) $ikon);

    expect($ikonMarkup)->toContain('tile')
        ->and($ikonMarkup)->not->toContain('md:')
        ->and($ikonMarkup)->not->toContain('hidden');
});

/*
 * Klart när (issue 327 · [[ADR-0067 Itemfliken utan listläge]] § 3): trädets
 * rad väljer ur radens `cover`, `icon` och `icon_color` det första som finns,
 * i ordningen vald bild, ikon, automatisk bild och den grå rutan.
 *
 * Provet läser KÄLLAN eftersom komponenten ritas i webbläsaren, och läser
 * RADEN och inte hela filen: rotraden ritar containerns ikon och hade gett
 * rätt svar på fel ställe. Två av de fyra grenarna är `<img>`, och båda
 * kräver `hasThumb` — en bild utan derivat ritas aldrig som `<img>`.
 */
it('ritar rutans fyra val i ordningen vald bild, ikon, automatisk bild, grå ruta', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    $knapp = strpos($kod, 'v-if="row.node.children.length > 0"');

    expect($knapp)->not->toBeFalse('raden ritar ingen fällknapp');

    $lank = strpos($kod, '<Link', (int) $knapp);

    expect($lank)->not->toBeFalse('raden ritar ingen namncell');

    $ruta = substr($kod, (int) $knapp, (int) $lank - (int) $knapp);

    $vald = strpos($ruta, 'cover?.hasThumb &&');
    $ikon = strpos($ruta, '<ItemIcon');
    $automatisk = strpos($ruta, 'v-else-if="cells(row.node).cover?.hasThumb"');
    $gra = strpos($ruta, 'tile="neutral"');

    expect($vald)->not->toBeFalse('rutan ritar ingen vald bild')
        ->and($ikon)->not->toBeFalse('rutan ritar ingen ikon')
        ->and($automatisk)->not->toBeFalse('rutan ritar ingen automatisk bild')
        ->and($gra)->not->toBeFalse('rutan ritar ingen grå ruta');

    expect((int) $vald)->toBeLessThan((int) $ikon)
        ->and((int) $ikon)->toBeLessThan((int) $automatisk)
        ->and((int) $automatisk)->toBeLessThan((int) $gra);

    // Två `<img>`, båda 32 px och båda grindade på `hasThumb`.
    expect(substr_count($ruta, '<img'))->toBe(2)
        ->and(substr_count($ruta, 'cover?.hasThumb'))->toBe(2)
        ->and(substr_count($ruta, 'alt=""'))->toBe(2)
        ->and(substr_count($ruta, 'h-8 w-8'))->toBe(2)
        ->and(substr_count($ruta, 'object-cover'))->toBe(2)
        ->and(substr_count($ruta, '?variant=thumb'))->toBe(2);

    // Ikonen ritas med `ItemIcon` i `tile` och storleken 20, som förut.
    $ikonKod = (int) $knapp + (int) $ikon;
    $ikonMarkup = substr($kod, $ikonKod, (int) strpos($kod, '/>', $ikonKod) - $ikonKod);

    expect($ikonMarkup)->toContain(':name="cells(row.node).icon"')
        ->toContain(':color="cells(row.node).icon_color"')
        ->toContain(':size="20"')
        ->toContain('tile')
        ->and($ikonMarkup)->not->toContain('md:');

    // Den grå rutan bär den neutrala `item`-ikonen, och rutan står kvar
    // framför namnet under `md:` — den ligger i namncellen.
    expect($ruta)->toContain('name="item"')
        ->and($ruta)->not->toContain('md:')
        ->and($ruta)->not->toContain('md:hidden');
});

/*
 * Klart när (issue 304 · [[ADR-0060 Itemets ikon]] § 10): rötternas
 * fällknappar står i samma kolumn som containerns ikon, så att toppnivåns
 * items står i linje under den.
 *
 * Rotradens ikon och itemradens knapp (eller platshållare) är båda 44 px
 * breda och står först i namncellen, och indraget läggs på flexraden med
 * djupet räknat från rötterna — på toppnivån är indraget noll.
 */
it('ställer rötternas fällknappar i samma kolumn som containerns ikon', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    // Containerns ikon har sin 44 px-kolumn; itemradernas kolumn är en egen
    // `w-11`-ruta runt knappen (issue 343), lika bred på löv och förälder.
    // Plusknappen (issue 1164) är en andra `min-w-11`.
    expect(substr_count($kod, 'min-w-11'))->toBe(2)
        ->and(substr_count($kod, 'inline-flex w-11 shrink-0'))->toBe(1);

    expect($kod)->toContain('${row.depth * 20}px')
        ->toContain('walk(props.nodes, [], 0, [])');
});

/*
 * Klart när: namnet är en länk till itemet med hela ledet i `?path=`, som i
 * `ItemStructureTree`, och radens nyckel är ledet. Ett item på två platser är
 * därför två rader med samma siffror (§ 3).
 */
it('länkar namnet med hela ledet i ?path= och nycklar raden på samma led', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain('?path=${row.key}')
        ->toContain('const nodeTrail = [...trail, node.ulid]')
        ->toContain('trailKey(nodeTrail)')
        ->toContain(':key="row.key"')
        // Ledet är ULID:na från roten ned, med punkt emellan — samma sträng i
        // adressen och i nyckeln.
        ->toContain("return trail.join('.')");
});

/*
 * Klart när: kategori, taggar, dokument, uppgifter och tid läses ur
 * `treeRows`; en saknad kategori ritar en tom cell; högst två taggar ritas
 * som i `ItemTagList` och därefter `+N`; *Last updated* ritas med
 * `eventDate()` (§ 1).
 *
 * Vyn räknar ingenting själv — siffrorna kommer ur
 * App\Actions\Item\ResolveItemTreeRows (issue 292).
 */
it('läser kolumnerna ur treeRows med tom kategori, två taggar och datumregeln', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain('props.treeRows[node.ulid]')
        // Saknad kategori är en tom cell och inte en påhittad text.
        ->toContain("cells(row.node).category ?? ''")
        // Taggraderna återbrukar listans och detaljvyns komponent.
        ->toContain("import ItemTagList from './ItemTagList.vue'")
        ->toContain('.slice(0, 2)')
        ->toContain('+{{ extraTags(row.node) }}')
        // Last updated är en händelse och ritas av datumregeln.
        ->toContain('eventDate(cells(row.node).updated_at).text')
        ->toContain("import { useRelativeDate } from '../composables/useRelativeDate.js'");
});

/*
 * Klart när: under `md:` visas bara namnet, med kategorin som undertext, och
 * kolumnerna kommer fram från `md:` (§ 8).
 *
 * Tabellen skrollar aldrig i sidled (GenomgangTest): de fem kolumnerna göms
 * med `md:table-cell`, och kategorin ritas i stället om som undertext.
 */
it('visar bara namn och kategori under md:', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain('text-xs text-ink-muted md:hidden')
        // Fem rubriker, fem tomma rotceller och fem itemceller.
        ->and(substr_count($kod, 'md:table-cell'))->toBe(15);
});

/*
 * Klart när: med filter är träffarna halvfeta och vägen inte, och grenarna
 * som leder till en träff är öppna från början (§ 5).
 *
 * Vikten är skillnaden, inte bara en färg, och `filtered` är serverns besked
 * om att ett filter är på — utan filter är varje nod en träff, och då hade
 * flaggan gjort hela trädet halvfett.
 */
it('halvfetar träffarna och öppnar grenarna till dem i ett filtrerat träd', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain('props.filtered && node.match === true')
        ->toContain('font-semibold text-ink')
        // Utgångsläget: stängt, utom i ett filtrerat träd där grenen leder
        // till en träff och alltså ska synas utan klick — eller när *Expand
        // all* är påslaget (issue 295).
        ->toContain('return open.value[key] ?? (props.expandAll || props.filtered)')
        ->toContain('filtered: { type: Boolean, default: false }');
});

/*
 * Klart när (issue 295 · [[ADR-0058 Trädet som tabell]] § 6): knappen finns
 * bara i trädläget, och dess text och `aria-pressed` följer läget.
 *
 * Knappen ritas i filterraden, som är sidans och inte filterkomponentens:
 * `ItemFilterBar` ligger utanför rutans `In scope` och ritar sitt eget
 * formulär, så ramen kring raden och knappen bor här. Texten namnger trycket
 * — *Expand all* medan trädet är fällt och *Collapse all* när det är öppet —
 * och nycklarna kommer ur `lang/en/ui.php` som varje annan användarvänd text.
 */
it('ritar Expand all i trädläget och låter texten följa läget', function () {
    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    $knapp = strpos($vy, '@click="allOpen = ! allOpen"');

    expect($knapp)->not->toBeFalse('vyn ritar ingen Expand all-knapp');

    expect($vy)->toContain('v-if="view === \'tree\'"')
        ->toContain('type="button"')
        ->toContain(':aria-pressed="allOpen ? \'true\' : \'false\'"')
        ->toContain("t('item.tree.expand_all')")
        ->toContain("t('item.tree.collapse_all')");

    // Knappen står i filterraden, alltså före båda lägesgrenarna, och
    // tabellen får flaggan som propp.
    expect((int) $knapp)->toBeLessThan((int) strpos($vy, '<section v-if="view === \'tree\'"'))
        ->and($vy)->toContain(':expand-all="allOpen"')
        // Knappen grindas på trädet; raden är gemensam för båda lägena sedan
        // issue 299 och har ingen grind kvar.
        ->and(str_contains($vy, 'v-if="view !== \'map\'"'))->toBeFalse();
});

/*
 * Klart när (issue 295 · [[ADR-0058 Trädet som tabell]] § 6 och issue 304 ·
 * [[ADR-0060 Itemets ikon]] § 10): ett tryck öppnar varje gren som har barn,
 * och en andra tryckning återgår till utgångsläget — med filter grenarna till
 * träffarna. Rotraden rörs aldrig: rötterna syns alltid, så det finns ingen
 * rot att stänga och ingen `containerOpen` att nollställa.
 *
 * Flaggan är standarden och ett eget tryck på en fällknapp vinner över den.
 * Varje växling nollställer de egna trycken, så att den andra tryckningen
 * landar i utgångsläget och inte i en blandning av tryck gjorda däremellan.
 */
it('öppnar varje gren med Expand all och återgår till utgångsläget', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain('expandAll: { type: Boolean, default: false }')
        ->toContain('open.value[key] ?? (props.expandAll || props.filtered)')
        ->toContain('watch(() => props.expandAll')
        ->toContain('open.value = {}')
        // Rötterna grindas inte av flaggan: vandringen är ovillkorlig.
        ->toContain('walk(props.nodes, [], 0, [])');

    expect($kod)->not->toContain('containerOpen');
});

/*
 * Klart när (issue 295 · [[ADR-0058 Trädet som tabell]] § 6): en ny
 * filtrering börjar i utgångsläget, och knappen ändrar inte adressen.
 *
 * Filterraden navigerar med `preserveState`, så sidans instans lever vidare
 * över en ny träfflista. Flaggan nollställs därför när `filter`-proppen byts,
 * och tabellen nycklas på `filterQuery` så att även dess egna fällda grenar
 * börjar om. Knappen själv är ett `type="button"` som bara slår om en `ref`:
 * ingen router, ingen länk, ingen querysträng.
 */
it('börjar om i utgångsläget vid en ny filtrering utan att röra adressen', function () {
    $vy = itemtradKod('pages/Containers/Items/Index.vue');

    expect($vy)->toContain('const allOpen = ref(false)')
        ->toContain('watch(() => props.filter')
        ->toContain('allOpen.value = false')
        ->toContain(':key="filterQuery"');

    // Adressen rörs inte av knappen: den slår bara om sin egen `ref`. Sidans
    // enda router-anrop är helskärmens (issue 575 · [[ADR-0111 Kartan i
    // helskärm]] § 3), och det rör inte `allOpen`.
    // (`page.url` finns sedan issue 1163 som `:return-to` på
    // registreringsraden, och knappen rör den inte.)
    expect($vy)->toContain('@click="allOpen = ! allOpen"')
        ->and($vy)->not->toContain('window.location')
        ->and(substr_count($vy, 'page.url'))->toBe(3);
});

/*
 * Klart när (issue 343 · [[ADR-0068 Itemets sida och skapandet]] § 16): ett
 * klick var som helst på raden öppnar itemet, och fällknappen fäller utan att
 * öppna.
 *
 * Raden bär ingen `@click` — GenomgangTest tillåter inte ett klick på en
 * `<tr>` — utan namnets `Link` lägger en `::after` över raden, och knappen
 * ligger över den med `z-10`. Namnet är kvar som länk, så tangentbordet har
 * samma väg som förut.
 */
it('gör hela itemraden klickbar genom namnlänkens yta och låter fällknappen ligga över den', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    $start = (int) strpos($kod, 'v-for="row in visibleRows"');
    $slut = (int) strpos($kod, '</tr>', $start);
    $rad = substr($kod, $start, $slut - $start);

    expect($rad)->toContain('class="border-b border-border hover:bg-surface-sunken"')
        ->toContain('after:absolute after:inset-0');
    // `tr` förankrar inget: varken `relative` eller `md:relative` på raden.
    $trTagg = substr($rad, 0, (int) strpos($rad, '>'));
    expect($trTagg)->not->toContain('relative');

    // Länkytan har ett positionerat block inne i raden som inte är `tr`
    // (WebKit låter inte en tabellrad förankra den), i alla bredder.
    expect($rad)->toContain('<td class="relative py-1 pr-4 text-body">');
    expect(str_contains($rad, 'md:static'))->toBeFalse();
    expect(str_contains($rad, 'max-md:relative'))->toBeFalse();

    // Länken är den som bär ytan, och knappen står över den.
    $lank = substr($rad, (int) strpos($rad, '<Link'));
    $knapp = substr($rad, (int) strpos($rad, '<button'), 900);

    expect($lank)->toContain('after:absolute after:inset-0')
        ->toContain(':href="nodeHref(row)"');
    expect($knapp)->toContain('relative z-10')
        ->toContain('@click="toggle(row.key)"');

    // Raden själv har ingen klickhanterare: fällknappen och, sedan issue 1164,
    // plusknappen (också över länkytan, `relative z-10`) har var sin.
    expect(substr_count($rad, '@click'))->toBe(2);
});

/*
 * Klart när (issue 343): en kolumn med noll dokument eller uppgifter är tom.
 */
it('ritar noll dokument och noll uppgifter som tomma celler', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    expect($kod)->toContain('{{ countText(cells(row.node).documents) }}')
        ->toContain('{{ countText(cells(row.node).tasks) }}')
        ->toContain("return count > 0 ? String(count) : '';");
    expect($kod)->not->toContain('{{ cells(row.node).documents }}');
    expect($kod)->not->toContain('{{ cells(row.node).tasks }}');
});

/*
 * Klart när (issue 343): namnen på löv och föräldrar står i linje, och en
 * löv-rad ritar ingen ruta där knappen står.
 *
 * Kolumnen är en `w-11`-ruta på varje rad. Knappen är barn i rutan och
 * grindad på barn; ett löv lämnar rutan tom, utan ram, bakgrund eller
 * platshållarelement.
 */
it('ger fällknappens kolumn samma bredd på varje rad och lämnar den tom på ett löv', function () {
    $kod = itemtradKod('components/ItemTreeTable.vue');

    $ruta = (int) strpos($kod, 'inline-flex w-11 shrink-0');
    $knapp = (int) strpos($kod, 'v-if="row.node.children.length > 0"');
    $slut = (int) strpos($kod, '</span>', $knapp);

    expect($ruta)->toBeGreaterThan(0)
        ->and($knapp)->toBeGreaterThan($ruta);

    $kolumn = substr($kod, $ruta, $slut - $ruta);

    // Samma ruta runt knappen och runt ingenting: inget `v-else` ritar något.
    expect($kolumn)->toContain('w-full');
    expect($kolumn)->not->toContain('v-else');
    expect($kolumn)->not->toContain('aria-hidden');
    expect($kod)->not->toContain('inline-block min-w-11');
});

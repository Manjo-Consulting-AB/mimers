<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldValue;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\getJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2239 · Relevansordningen ([[ADR-0122 Relevans i sökningen]] § 3–4).
 *
 * Rangen formuleras på ett ställe, `Item::relevanceSql()`, och läses av
 * `Item::scopeOrderByRelevance()`. Proven går genom alla anropare — `GET
 * /api/items?q=`, `/search`, containerns lista och MCP-verktyget
 * `items_search` — så att de inte kan glida isär. Markören i `/search` bär
 * rangen, namnet och id:t.
 *
 * Hjälparna har prefixet `sokrelevans` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett ägarkonto med en medlem i, plus ett Sanctum-headerpar för medlemmen.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>}
 */
function sokrelevansKonto(): array
{
    $konto = Account::factory()->create();
    $anvandare = User::factory()->create();
    $konto->users()->attach($anvandare, ['role' => 'owner']);

    $token = $anvandare->createToken('api');

    return [$konto, $anvandare, ['Authorization' => "Bearer {$token->plainTextToken}"]];
}

function sokrelevansParm(Account $konto, string $namn = 'Pärmen'): Container
{
    return Container::factory()->for($konto, 'account')->create(['name' => $namn]);
}

/**
 * @param  array<string, mixed>  $attribut
 */
function sokrelevansItem(Container $container, string $namn, ?User $skapare = null, array $attribut = []): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => ($skapare ?? User::factory()->create())->id,
        'created_by_account_id' => $container->account_id,
    ] + $attribut);
}

function sokrelevansFalt(Container $container, string $label, string $type = 'text'): ItemField
{
    return ItemField::factory()->for($container, 'container')->create([
        'label' => $label,
        'type' => $type,
    ]);
}

function sokrelevansVarde(Item $item, ItemField $field, ?string $text = null, ?string $number = null): void
{
    ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $field->id,
        'value_text' => $text,
        'value_number' => $number,
        'billed_account_id' => $item->billed_account_id,
    ]);
}

/**
 * @return list<string>
 */
function sokrelevansApiNamn(TestResponse $svar): array
{
    return collect($svar->json('data'))->pluck('name')->all();
}

/**
 * @return array<string, mixed>
 */
function sokrelevansProps(TestResponse $svar): array
{
    return $svar->inertiaProps();
}

/**
 * @return list<string>
 */
function sokrelevansNamn(TestResponse $svar): array
{
    return array_map(
        static fn (array $rad): string => $rad['name'],
        sokrelevansProps($svar)['results'],
    );
}

/**
 * Rangen för varje item, läst direkt ur `Item::relevanceSql()`.
 *
 * Proven som sorterar efter rang kan annars bli gröna på namnordningen
 * allena; här läses talet som sorteringen faktiskt bygger på.
 *
 * @param  list<Item>  $items
 * @return array<int, int> rang per item-id
 */
function sokrelevansRang(string $term, array $items): array
{
    [$sql, $bindningar] = Item::relevanceSql($term);

    return Item::query()
        ->whereIn('item.id', array_map(static fn (Item $item): int => $item->id, $items))
        ->select('item.id')
        ->selectRaw("($sql) as relevance", $bindningar)
        ->pluck('relevance', 'id')
        ->map(static fn (mixed $rang): int => (int) $rang)
        ->all();
}

/**
 * Markören i samma base64url-form som SearchController::encodeCursor().
 *
 * @param  array<string, mixed>  $payload
 */
function sokrelevansMarkor(array $payload): string
{
    return rtrim(strtr(base64_encode((string) json_encode($payload)), '+/', '-_'), '=');
}

/*
 * Klart när: med sökordet `bil` står items i den här ordningen i
 * `GET /api/items?q=bil`: Bil (0), Bilbatteri (1), Röd bil (2),
 * Mobilhållare (3), de två med bil bara i beskrivningen respektive ett eget
 * fält (båda 4, i namnordning), och sist den med bil bara i anteckningen (5).
 */
it('rangordnar träffarna i det globala API:et', function () {
    [$konto, $anvandare, $headers] = sokrelevansKonto();
    $container = sokrelevansParm($konto);
    $falt = sokrelevansFalt($container, 'Etikett');

    sokrelevansItem($container, 'Bil', $anvandare);
    sokrelevansItem($container, 'Bilbatteri', $anvandare);
    sokrelevansItem($container, 'Röd bil', $anvandare);
    sokrelevansItem($container, 'Mobilhållare', $anvandare);
    sokrelevansItem($container, 'Alfa', $anvandare, ['description' => 'Passar i bil']);
    $medFalt = sokrelevansItem($container, 'Beta', $anvandare);
    sokrelevansVarde($medFalt, $falt, 'Bil');
    // Anteckningsträffen heter 'Aaa' och sorterar först på namn, så provet
    // faller om rang 5 inte står efter rang 4.
    sokrelevansItem($container, 'Aaa', $anvandare, ['notes' => 'Köpte bil i går']);

    $svar = getJson('/api/items?q=bil', $headers)->assertOk();

    expect(sokrelevansApiNamn($svar))->toBe([
        'Bil',
        'Bilbatteri',
        'Röd bil',
        'Mobilhållare',
        'Alfa',
        'Beta',
        'Aaa',
    ]);
});

/*
 * Klart när: med två ord ligger ett item med båda orden i namnet före ett
 * item med det ena i namnet och det andra i beskrivningen.
 */
it('låter två ord i namnet gå före ett ord i namnet och ett i beskrivningen', function () {
    [$konto, $anvandare, $headers] = sokrelevansKonto();
    $container = sokrelevansParm($konto);

    sokrelevansItem($container, 'Stor röd cykel', $anvandare);
    sokrelevansItem($container, 'Röd stol', $anvandare, ['description' => 'Ny cykel']);

    $svar = getJson('/api/items?q='.urlencode('röd cykel'), $headers)->assertOk();

    expect(sokrelevansApiNamn($svar))->toBe(['Stor röd cykel', 'Röd stol']);
});

/*
 * Klart när: `%`, `_` och `!` i sökordet ger ingen falsk rang. *Rabatt 100%*
 * får rang 0 för `rabatt 100%` — och en träff som bara delar prefixet får
 * rang 1, inte 0, vilket hade hänt om `%` varit ett jokertecken i rangens
 * mönster.
 */
it('låter jokertecknen i sökordet betyda sig själva i rangen', function () {
    [$konto, $anvandare] = sokrelevansKonto();
    $container = sokrelevansParm($konto);

    $exakt = sokrelevansItem($container, 'Rabatt 100%', $anvandare);
    $prefix = sokrelevansItem($container, 'Rabatt 100% extra', $anvandare);
    $utanProcent = sokrelevansItem($container, 'Rabatt 1000', $anvandare);
    $utrop = sokrelevansItem($container, 'A!C', $anvandare);
    $understreck = sokrelevansItem($container, 'Abc', $anvandare, ['description' => 'Färg a_c']);

    $procentRang = sokrelevansRang('rabatt 100%', [$exakt, $prefix, $utanProcent]);

    // `%` söks som ett tecken: 1000-träffen matchar inte alls, och
    // prefix-träffen är rang 1. Hade `%` varit ett jokertecken i rangens
    // mönster hade båda fallit in i rang 0.
    expect($procentRang[$exakt->id])->toBe(0)
        ->and($procentRang[$prefix->id])->toBe(1)
        ->and($procentRang[$utanProcent->id])->toBe(5);

    // `!` är escapetecknet och betyder sig självt i sökordet: A!C är hela
    // sökordet och får rang 0.
    expect(sokrelevansRang('a!c', [$utrop])[$utrop->id])->toBe(0);

    // `_` får inte matcha vilket tecken som helst: `Abc` har `a_c` bara i
    // beskrivningen och ska ha rang 4. Oskyddat hade `name LIKE 'a_c'`
    // träffat namnet och gett rang 0.
    expect(sokrelevansRang('a_c', [$understreck])[$understreck->id])->toBe(4);
});

/*
 * Klart när: `/search` visar samma ordning som API:et.
 */
it('visar samma relevansordning på /search som i API:et', function () {
    withoutVite();

    [$konto, $anvandare, $headers] = sokrelevansKonto();
    $container = sokrelevansParm($konto);
    $falt = sokrelevansFalt($container, 'Etikett');

    sokrelevansItem($container, 'Bil', $anvandare);
    sokrelevansItem($container, 'Bilbatteri', $anvandare);
    sokrelevansItem($container, 'Röd bil', $anvandare);
    sokrelevansItem($container, 'Mobilhållare', $anvandare);
    sokrelevansItem($container, 'Alfa', $anvandare, ['description' => 'Passar i bil']);
    $medFalt = sokrelevansItem($container, 'Beta', $anvandare);
    sokrelevansVarde($medFalt, $falt, 'Bil');
    sokrelevansItem($container, 'Zeta', $anvandare, ['notes' => 'Köpte bil i går']);

    $api = getJson('/api/items?q=bil', $headers)->assertOk();
    $web = actingAs($anvandare)->get('/search?q=bil')->assertOk();

    expect(sokrelevansNamn($web))->toBe(sokrelevansApiNamn($api));
});

/*
 * Klart när: med fler än 50 träffar fördelade över flera nivåer ger *Show
 * more* nästa sida utan att någon träff saknas eller upprepas.
 */
it('sidindelar /search över flera rangnivåer utan att tappa eller upprepa en träff', function () {
    withoutVite();

    [$konto, $anvandare] = sokrelevansKonto();
    $container = sokrelevansParm($konto);

    sokrelevansItem($container, 'Bil', $anvandare);

    foreach (range(1, 30) as $nummer) {
        sokrelevansItem($container, sprintf('Bil sak %02d', $nummer), $anvandare);
    }

    // Rang 2, men namnen sorterar alfabetiskt FÖRE rang 0 och 1. Det gör
    // markören beroende av rangen: en markör på bara (namn, id) hade hoppat
    // över varje senare rad med ett tidigare namn.
    foreach (range(1, 30) as $nummer) {
        sokrelevansItem($container, sprintf('Alfa %02d bil', $nummer), $anvandare);
    }

    // Rang 5, med namn på A: de sorterar före markörraden (rang 2), så
    // sidbrytningen följs av en högre rang som bara `R > rank` räddar.
    foreach (range(1, 5) as $nummer) {
        sokrelevansItem($container, sprintf('Aaa anteckning %02d', $nummer), $anvandare, [
            'notes' => 'Köpte bil i går',
        ]);
    }

    $förväntad = array_merge(
        ['Bil'],
        array_map(fn (int $n): string => sprintf('Bil sak %02d', $n), range(1, 30)),
        array_map(fn (int $n): string => sprintf('Alfa %02d bil', $n), range(1, 30)),
        array_map(fn (int $n): string => sprintf('Aaa anteckning %02d', $n), range(1, 5)),
    );

    $första = actingAs($anvandare)->get('/search?q=bil')->assertOk();
    $förstaProps = sokrelevansProps($första);

    expect($förstaProps['total'])->toBe(66);
    expect($förstaProps['results'])->toHaveCount(50);
    expect($förstaProps['nextCursor'])->toBeString();

    // Första sidan slutar inne i rang 2, på 'Alfa 19 bil'.
    expect(sokrelevansNamn($första))->toBe(array_slice($förväntad, 0, 50));

    $andra = actingAs($anvandare)
        ->get('/search?q=bil&cursor='.urlencode((string) $förstaProps['nextCursor']))
        ->assertOk();
    $andraProps = sokrelevansProps($andra);

    expect($andraProps['results'])->toHaveCount(16);
    expect($andraProps['nextCursor'])->toBeNull();

    $alla = array_merge(sokrelevansNamn($första), sokrelevansNamn($andra));

    // Hela den sammanslagna listan är den förväntade ordningen — ingen
    // träff tappas och ingen upprepas.
    expect($alla)->toBe($förväntad);
    expect(array_values(array_unique($alla)))->toBe($alla);
    expect($andraProps['total'])->toBe(66);
});

/*
 * Klart när: en markör i den gamla formen (`{name, id}`) ger första sidan
 * utan fel.
 */
it('behandlar en markör i den gamla formen som trasig och ger första sidan', function () {
    withoutVite();

    [$konto, $anvandare] = sokrelevansKonto();
    $container = sokrelevansParm($konto);

    foreach (range(1, 51) as $nummer) {
        sokrelevansItem($container, sprintf('Bil %02d', $nummer), $anvandare);
    }

    $utanMarkor = actingAs($anvandare)->get('/search?q=bil')->assertOk();

    $gammal = sokrelevansMarkor([
        'name' => 'Bil 01',
        'id' => $container->items()->where('name', 'Bil 01')->value('id'),
    ]);

    $medGammal = actingAs($anvandare)
        ->get('/search?q=bil&cursor='.urlencode($gammal))
        ->assertOk();

    expect(sokrelevansNamn($medGammal))->toBe(sokrelevansNamn($utanMarkor));
    expect(sokrelevansProps($medGammal)['nextCursor'])->toBe(sokrelevansProps($utanMarkor)['nextCursor']);
});

/*
 * Klart när: totalen och antalet per container i `/search` är oförändrade.
 * Rangen sorterar bara — den lägger inget villkor och ändrar inget tal.
 */
it('räknar totalen och antalet per container som förut', function () {
    withoutVite();

    [$konto, $anvandare] = sokrelevansKonto();
    viloGePro($konto);
    $alfa = sokrelevansParm($konto, 'Alfa');
    $beta = sokrelevansParm($konto, 'Beta');

    sokrelevansItem($alfa, 'Bil', $anvandare);
    sokrelevansItem($alfa, 'Bilbatteri', $anvandare);
    sokrelevansItem($alfa, 'Röd bil', $anvandare);
    sokrelevansItem($beta, 'Mobilhållare', $anvandare);
    sokrelevansItem($beta, 'Zeta', $anvandare, ['notes' => 'Köpte bil i går']);
    // En träff utan sökordet alls — den ska varken räknas eller listas.
    sokrelevansItem($beta, 'Kontroll', $anvandare);

    $props = sokrelevansProps(actingAs($anvandare)->get('/search?q=bil')->assertOk());

    $kolumn = [];

    foreach ($props['containers'] as $rad) {
        $kolumn[$rad['name']] = $rad['count'];
    }

    expect($props['total'])->toBe(5);
    expect($kolumn)->toBe(['Alfa' => 3, 'Beta' => 2]);
});

/*
 * Klart när: `items_search` returnerar träffarna i samma ordning, och
 * sidorna med `next_cursor` hänger ihop.
 */
it('rangordnar items_search och låter sidorna hänga ihop', function () {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
    Storage::fake('files');

    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    sokrelevansItem($container, 'Bil');
    sokrelevansItem($container, 'Bilbatteri');
    sokrelevansItem($container, 'Röd bil');
    sokrelevansItem($container, 'Alfa', null, ['description' => 'Passar i bil']);
    sokrelevansItem($container, 'Zeta', null, ['notes' => 'Köpte bil i går']);

    $namn = [];
    $cursor = null;

    do {
        $svar = mcpResultat(mcpVerktyg($token, 'items_search', array_filter([
            'q' => 'bil',
            'limit' => 2,
            'cursor' => $cursor,
        ])));

        foreach ($svar['items'] as $rad) {
            $namn[] = $rad['name'];
        }

        $cursor = $svar['next_cursor'];
    } while ($cursor !== null);

    expect($namn)->toBe(['Bil', 'Bilbatteri', 'Röd bil', 'Alfa', 'Zeta']);
    expect(array_values(array_unique($namn)))->toBe($namn);
});

/*
 * Klart när: containerns lista med `q` och utan vald sortering följer rangen,
 * och med en vald sortering på ett fält är ordningen densamma som i dag.
 */
it('rangordnar containerns lista med sökord och låter en vald sortering gå före', function () {
    [$konto, $anvandare, $headers] = sokrelevansKonto();
    $container = sokrelevansParm($konto);
    $vikt = sokrelevansFalt($container, 'Vikt', 'number');

    $bil = sokrelevansItem($container, 'Bil', $anvandare);
    $batteri = sokrelevansItem($container, 'Bilbatteri', $anvandare);
    $röd = sokrelevansItem($container, 'Röd bil', $anvandare);
    // Namnet sorterar först men rangen sist: `bil` finns bara i
    // beskrivningen. Utan relevansordning hade 'Alfa' stått först.
    $alfa = sokrelevansItem($container, 'Alfa', $anvandare, ['description' => 'Passar i bil']);

    sokrelevansVarde($bil, $vikt, null, '3');
    sokrelevansVarde($batteri, $vikt, null, '1');
    sokrelevansVarde($röd, $vikt, null, '2');
    sokrelevansVarde($alfa, $vikt, null, '4');

    $utanSortering = getJson("/api/containers/{$container->ulid}/items?q=bil", $headers)->assertOk();
    expect(sokrelevansApiNamn($utanSortering))->toBe(['Bil', 'Bilbatteri', 'Röd bil', 'Alfa']);

    $medSortering = getJson(
        "/api/containers/{$container->ulid}/items?q=bil&sort={$vikt->ulid}&direction=asc",
        $headers,
    )->assertOk();
    expect(sokrelevansApiNamn($medSortering))->toBe(['Bilbatteri', 'Röd bil', 'Bil', 'Alfa']);
});

/*
 * Ett tomt sökord har ingen rang: uttrycket är då `0` utan bindningar, och
 * ordningen faller tillbaka på namn och id ([[ADR-0122 Relevans i sökningen]]
 * § 3).
 */
it('ger uttrycket 0 utan bindningar för ett tomt sökord', function () {
    expect(Item::relevanceSql('   '))->toBe(['0', []]);
    expect(Item::relevanceSql(''))->toBe(['0', []]);

    [$sql, $bindningar] = Item::relevanceSql('bil');

    expect($sql)->toContain('CASE')->toContain('THEN 0')->toContain('ELSE 5');
    expect($bindningar)->not->toBeEmpty();
});

/*
 * Issue 2725 · Exakta bokstäver först ([[ADR-0134 Ordningen i listor och
 * bokstäverna i sökningen]] § 4).
 */

/**
 * @return list<string>
 */
function sokrelevansNamnFor(string $q): array
{
    $konto = Account::factory()->create();
    $container = sokrelevansParm($konto);
    $skapare = User::factory()->create();

    foreach (['Far', 'Fårskinn', 'Får', 'Ångpanna'] as $namn) {
        sokrelevansItem($container, $namn, $skapare);
    }

    return Item::query()
        ->where('container_id', $container->id)
        ->matchingText($q)
        ->orderByRelevance($q)
        ->pluck('name')
        ->all();
}

it('lämnar uttrycket oförändrat för ett sökord med bara a–z', function () {
    [$sql, $bindings] = Item::relevanceSql('far pann');

    expect($sql)->not->toContain('+ CASE WHEN')
        ->and($bindings)->toHaveCount(2 + 2 * 2 + 2 + 2 * 3);
});

it('lägger exakta bokstäver före de andra med rang plus 6', function () {
    [$sql] = Item::relevanceSql('får');

    expect($sql)->toContain('THEN 0 ELSE 6 END');
});

it('ger får först Får och Fårskinn och sedan Far', function () {
    expect(sokrelevansNamnFor('får'))->toBe(['Får', 'Fårskinn', 'Far']);
})->skip(fn () => DB::connection()->getDriverName() !== 'mysql', 'Kräver MariaDB:s collation.');

it('hittar Ångpanna med angpanna', function () {
    expect(sokrelevansNamnFor('angpanna'))->toContain('Ångpanna');
})->skip(fn () => DB::connection()->getDriverName() !== 'mysql', 'Kräver MariaDB:s collation.');

it('ger varje träff en gång när Visa fler går över rang 5', function () {
    withoutVite();

    [$konto, $anvandare] = sokrelevansKonto();
    $container = sokrelevansParm($konto);

    // 30 exakta (rang 0-5) och 40 inexakta (rang 6-11, bara på MariaDB). Sidan
    // är 50, så brytpunkten hamnar mitt bland de inexakta.
    $exakta = [];
    $inexakta = [];
    $mariadb = DB::connection()->getDriverName() === 'mysql';

    foreach (range(1, 30) as $n) {
        $exakta[] = sokrelevansItem($container, sprintf('Får %02d', $n), $anvandare);
    }

    if ($mariadb) {
        foreach (range(1, 40) as $n) {
            $inexakta[] = sokrelevansItem($container, sprintf('Far %02d', $n), $anvandare);
        }

        expect(min(sokrelevansRang('får', $inexakta)))->toBeGreaterThanOrEqual(6);
        expect(max(sokrelevansRang('får', $exakta)))->toBeLessThanOrEqual(5);
    }

    $forvantat = count($exakta) + count($inexakta);
    $sedda = [];
    $cursor = null;

    for ($sida = 0; $sida < 5; $sida++) {
        $svar = actingAs($anvandare)->get('/search?q='.urlencode('får').($cursor ? '&cursor='.urlencode($cursor) : ''))->assertOk();
        $props = sokrelevansProps($svar);
        $sedda = array_merge($sedda, sokrelevansNamn($svar));
        $cursor = $props['nextCursor'];

        if ($cursor === null) {
            break;
        }
    }

    expect($sedda)->toHaveCount($forvantat)->and(array_unique($sedda))->toHaveCount($forvantat);
});

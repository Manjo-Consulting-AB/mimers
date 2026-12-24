<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/*
 * M127 · issue 627 · `GET /items/lookup?q=…` — uppslaget bakom `[[` i
 * anteckningen, se App\Http\Controllers\ItemLookupController och
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 7. M141 · issue 673
 * lägger till relevansordningen, taket i frågan, parametrarna `item` och
 * `container` samt de senast besökta itemen vid tomt sökord
 * ([[ADR-0122 Relevans i sökningen]] § 5).
 *
 * **Åtkomstfiltret ägs av App\Actions\Item\SearchAccessibleItems.** Proven
 * här prövar rutten och dess svar: träffar ur alla containrar användaren når,
 * containerns namn, taket på åtta, och att ett item hon inte når — i en
 * främmande container, mjukraderat eller i en container i papperskorgen —
 * aldrig finns i svaret. Källkodsprovet sist bevisar att kontrollern anropar
 * actionen i stället för att skriva en andra formulering av filtret.
 *
 * Hjälparna har prefixet `itemuppslag` — Pest lägger alla testfiler i samma
 * namnrymd när hela sviten körs.
 */

/**
 * Ett konto med en medlem, för webbens rutter (de läses med `actingAs`).
 *
 * @return array{0: Account, 1: User}
 */
function itemuppslagKonto(): array
{
    [$account, $user] = kontoMedMedlem();

    return [$account, $user];
}

function itemuppslagItem(Container $container, User $user, Account $account, string $name): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $name,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
}

/**
 * Skriver en besöksrad med en bestämd tid, så ordningen blir förutsägbar.
 */
function itemuppslagBesok(User $user, Item $item, int $minuterSedan): void
{
    $tid = now()->subMinutes($minuterSedan);

    DB::table('recent_visit')->insert([
        'user_id' => $user->id,
        'item_id' => $item->id,
        'visited_at' => $tid,
        'created_at' => $tid,
        'updated_at' => $tid,
    ]);
}

it('svarar med träffar ur alla containrar användaren når, med containerns namn', function () {
    [$account, $user] = itemuppslagKonto();
    viloGePro($account);
    $garaget = Container::factory()->for($account, 'account')->create(['name' => 'Garaget']);
    $baten = Container::factory()->for($account, 'account')->create(['name' => 'Båten']);

    $motorn = itemuppslagItem($garaget, $user, $account, 'Motorn');
    $pumpen = itemuppslagItem($baten, $user, $account, 'Motorpump');

    $response = actingAs($user)->getJson('/items/lookup?q=mot');

    $response->assertOk()
        ->assertJsonCount(2)
        ->assertJsonStructure([['ulid', 'name', 'container' => ['ulid', 'name']]]);

    // Sorterade på namn, som SearchAccessibleItems sorterar.
    expect($response->json('0.ulid'))->toBe($motorn->ulid)
        ->and($response->json('0.name'))->toBe('Motorn')
        ->and($response->json('0.container.name'))->toBe('Garaget')
        ->and($response->json('1.ulid'))->toBe($pumpen->ulid)
        ->and($response->json('1.container.name'))->toBe('Båten');
});

/*
 * Klart när: GET /items/lookup?q=bil ger Bil före Bilbatteri före ett item
 * med bil bara i beskrivningen, även när det finns fler än åtta sådana items
 * med namn som sorterar före Bil.
 */
it('sorterar namnträffar före beskrivningsträffar och snittar i frågan', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();

    $bil = itemuppslagItem($container, $user, $account, 'Bil');
    $bilbatteri = itemuppslagItem($container, $user, $account, 'Bilbatteri');

    // Nio namn som sorterar före Bil, men där bil bara står i beskrivningen.
    foreach (range(1, 9) as $nummer) {
        Item::factory()->for($container, 'container')->create([
            'name' => "Aardvark {$nummer}",
            'description' => 'bil',
            'created_by_user_id' => $user->id,
            'created_by_account_id' => $account->id,
        ]);
    }

    DB::enableQueryLog();

    $response = actingAs($user)->getJson('/items/lookup?q=bil');

    $response->assertOk()->assertJsonCount(8);

    // Rangen går före namnet: båda namnträffarna ligger inom de åtta första,
    // trots att nio beskrivningsträffar sorterar före dem på namn.
    expect($response->json('0.ulid'))->toBe($bil->ulid)
        ->and($response->json('1.ulid'))->toBe($bilbatteri->ulid)
        ->and($response->json('2.name'))->toStartWith('Aardvark');

    // Taket står i SQL, inte i en efterkortning.
    $fragor = collect(DB::getQueryLog())->pluck('query');

    expect($fragor->contains(fn (string $sql): bool => str_contains(strtolower($sql), 'limit 8')))
        ->toBeTrue();
});

it('ger aldrig fler än åtta träffar', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();

    foreach (range(1, 9) as $nummer) {
        itemuppslagItem($container, $user, $account, "Motor {$nummer}");
    }

    $response = actingAs($user)->getJson('/items/lookup?q=Motor');

    $response->assertOk()->assertJsonCount(8);

    expect(collect($response->json())->pluck('name'))->not->toContain('Motor 9');
});

/*
 * Klart när: med item=<ULID> står det itemet inte i svaret. Med
 * container=<ULID> kommer träffar i den containern före andra med samma
 * rang, men aldrig före en träff med lägre rang.
 */
it('utesluter itemet man skriver i och sätter samma container först inom samma rang', function () {
    [$account, $user] = itemuppslagKonto();
    viloGePro($account);
    $garaget = Container::factory()->for($account, 'account')->create(['name' => 'Garaget']);
    $baten = Container::factory()->for($account, 'account')->create(['name' => 'Båten']);

    // Rangen: Bil (0) i Båten, och tre träffar med rang 1.
    $bil = itemuppslagItem($baten, $user, $account, 'Bil');
    $bila = itemuppslagItem($baten, $user, $account, 'Bila');
    $bilmatta = itemuppslagItem($garaget, $user, $account, 'Bilmatta');
    $bilz = itemuppslagItem($garaget, $user, $account, 'Bilz');

    // Utan parametrar avgör namn och id inom rangen.
    expect(collect(actingAs($user)->getJson('/items/lookup?q=bil')->json())->pluck('name')->all())
        ->toBe(['Bil', 'Bila', 'Bilmatta', 'Bilz']);

    // Samma container först inom rang 1 — men Bil har lägre rang och står kvar
    // först.
    expect(collect(actingAs($user)->getJson('/items/lookup?q=bil&container='.$garaget->ulid)->json())->pluck('name')->all())
        ->toBe(['Bil', 'Bilmatta', 'Bilz', 'Bila']);

    // Itemet man skriver i utesluts, och samma container gäller fortfarande.
    expect(collect(actingAs($user)->getJson('/items/lookup?q=bil&item='.$bil->ulid.'&container='.$garaget->ulid)->json())->pluck('name')->all())
        ->toBe(['Bilmatta', 'Bilz', 'Bila']);
});

/*
 * Klart när: ett okänt ULID och ett ULID till ett item eller en container
 * användaren inte når ger samma svar som utan parameter, med status 200.
 */
it('ignorerar okända och oåtkomliga ULID:er utan att svara annorlunda', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();
    itemuppslagItem($container, $user, $account, 'Bilen');

    $frammande = Container::factory()->for(Account::factory()->create(), 'account')->create();
    $hemlig = Item::factory()->for($frammande, 'container')->create(['name' => 'Bilhemlig']);

    $utan = actingAs($user)->getJson('/items/lookup?q=bil')->assertOk()->json();

    $okant = '01JABCDEFGHJKLMNPQRSTUVWXY';

    // Parametrarna kan inte användas för att pröva om något finns: svaret är
    // detsamma som om de aldrig skickats.
    foreach ([
        '&item='.$okant,
        '&container='.$okant,
        '&item='.$hemlig->ulid,
        '&container='.$frammande->ulid,
    ] as $parameter) {
        actingAs($user)->getJson('/items/lookup?q=bil'.$parameter)
            ->assertOk()
            ->assertExactJson($utan);
    }
});

it('utelämnar ett item i en container användaren saknar åtkomst till', function () {
    [$account, $user] = itemuppslagKonto();
    $egen = Container::factory()->for($account, 'account')->create();
    $frammande = Container::factory()->for(Account::factory()->create(), 'account')->create();

    itemuppslagItem($egen, $user, $account, 'Motorn');
    Item::factory()->for($frammande, 'container')->create(['name' => 'Motorhemlig']);

    $response = actingAs($user)->getJson('/items/lookup?q=motor');

    $response->assertOk()->assertJsonCount(1);

    expect($response->json('0.name'))->toBe('Motorn');
});

it('utelämnar mjukraderade items och containrar i papperskorgen', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();

    $raderat = itemuppslagItem($container, $user, $account, 'Motorn');
    $raderat->delete();

    $papperskorg = Container::factory()->for($account, 'account')->create();
    itemuppslagItem($papperskorg, $user, $account, 'Motor i papperskorgen');
    $papperskorg->delete();

    itemuppslagItem($container, $user, $account, 'Motorfäste');

    $response = actingAs($user)->getJson('/items/lookup?q=motor');

    $response->assertOk()->assertJsonCount(1);

    expect($response->json('0.name'))->toBe('Motorfäste');
});

it('skickar en utloggad besökare till login', function () {
    get('/items/lookup?q=mot')->assertRedirect('/login');
});

/*
 * Klart när: tom q ger de senast besökta itemen, nyast först, högst åtta,
 * utan itemet i item. Utan besök blir svaret [].
 */
it('svarar med en tom lista när användaren inte har några besök', function () {
    [, $user] = itemuppslagKonto();

    foreach (['', '   '] as $q) {
        actingAs($user)->getJson('/items/lookup?q='.urlencode($q))
            ->assertOk()
            ->assertExactJson([]);
    }

    actingAs($user)->getJson('/items/lookup')->assertOk()->assertExactJson([]);
});

it('ger de senast besökta itemen när sökordet är tomt, nyast först', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();

    $aldst = itemuppslagItem($container, $user, $account, 'Äldst');
    $mellan = itemuppslagItem($container, $user, $account, 'Mellan');
    $nyast = itemuppslagItem($container, $user, $account, 'Nyast');

    itemuppslagBesok($user, $aldst, 3);
    itemuppslagBesok($user, $mellan, 2);
    itemuppslagBesok($user, $nyast, 1);

    // Besöksordningen, inte namnordningen, och inget item görs fetstil här.
    expect(collect(actingAs($user)->getJson('/items/lookup?q=')->assertOk()->json())->pluck('name')->all())
        ->toBe(['Nyast', 'Mellan', 'Äldst']);

    // Itemet man skriver i står inte med, inte heller här.
    expect(collect(actingAs($user)->getJson('/items/lookup?q=&item='.$nyast->ulid)->assertOk()->json())->pluck('name')->all())
        ->toBe(['Mellan', 'Äldst']);
});

it('kortar de senast besökta till åtta', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();

    foreach (range(1, 9) as $nummer) {
        $item = itemuppslagItem($container, $user, $account, "Besök {$nummer}");
        itemuppslagBesok($user, $item, 10 - $nummer);
    }

    $response = actingAs($user)->getJson('/items/lookup?q=');

    $response->assertOk()->assertJsonCount(8);

    // Nyast först, så den äldsta faller bort.
    expect($response->json('0.name'))->toBe('Besök 9')
        ->and(collect($response->json())->pluck('name'))->not->toContain('Besök 1');
});

it('utelämnar besökta items användaren inte längre når eller som ligger i papperskorgen', function () {
    [$account, $user] = itemuppslagKonto();
    $container = Container::factory()->for($account, 'account')->create();

    $synlig = itemuppslagItem($container, $user, $account, 'Synlig');

    $frammande = Container::factory()->for(Account::factory()->create(), 'account')->create();
    $oakomlig = Item::factory()->for($frammande, 'container')->create(['name' => 'Oåtkomlig']);

    $raderad = itemuppslagItem($container, $user, $account, 'Raderad');
    $raderad->delete();

    $papperskorg = Container::factory()->for($account, 'account')->create();
    $iPapperskorgen = itemuppslagItem($papperskorg, $user, $account, 'I papperskorgen');
    $papperskorg->delete();

    itemuppslagBesok($user, $synlig, 5);
    itemuppslagBesok($user, $oakomlig, 4);
    itemuppslagBesok($user, $raderad, 3);
    itemuppslagBesok($user, $iPapperskorgen, 2);

    expect(collect(actingAs($user)->getJson('/items/lookup?q=')->assertOk()->json())->pluck('name')->all())
        ->toBe(['Synlig']);
});

it('nekar en fråga längre än 255 tecken', function () {
    [, $user] = itemuppslagKonto();

    actingAs($user)->getJson('/items/lookup?q='.str_repeat('a', 256))
        ->assertStatus(422);
});

/*
 * Klart när: ItemLookupController anropar SearchAccessibleItems och bygger
 * inget eget åtkomstfilter (källkodsprov). Sedan issue 673 går frågan genom
 * `query()` med `limit(8)` i SQL, och tomt sökord går via ListRecentVisits.
 *
 * Kommentarerna rensas borta: klassens docblock nämner filtret med flit, och
 * en mening i en kommentar ska inte kunna bevisa något om koden.
 */
it('anropar SearchAccessibleItems i stället för att skriva ett eget åtkomstfilter', function () {
    $kod = File::get(app_path('Http/Controllers/ItemLookupController.php'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);

    expect($kod)->toContain('SearchAccessibleItems $searchAccessibleItems')
        ->and($kod)->toContain('->query($request->user(), $q, refine:')
        ->and($kod)->toContain('->orderByRelevance($q, $preferContainerId, $request->user())')
        ->and($kod)->toContain('->limit(8)')
        ->and($kod)->toContain('ListRecentVisits $listRecentVisits')
        ->and($kod)->toContain("Item::query()->where('ulid', \$itemUlid)->value('id')")
        ->and($kod)->toContain("Container::query()->where('ulid', \$containerUlid)->value('id')");

    expect($kod)->not->toContain('accessibleBy');
    expect($kod)->not->toContain('ResolveItemScope');
    expect($kod)->not->toContain('whereHas');
    expect($kod)->not->toContain('Gate::');
});

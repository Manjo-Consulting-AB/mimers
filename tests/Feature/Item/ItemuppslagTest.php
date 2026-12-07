<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\User;
use Illuminate\Support\Facades\File;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;

/*
 * M127 · issue 627 · `GET /items/lookup?q=…` — uppslaget bakom `[[` i
 * anteckningen, se App\Http\Controllers\ItemLookupController och
 * [[ADR-0117 Länkar mellan items i anteckningen]] § 7.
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

it('svarar med träffar ur alla containrar användaren når, med containerns namn', function () {
    [$account, $user] = itemuppslagKonto();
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

it('svarar med en tom lista för en tom fråga', function () {
    [, $user] = itemuppslagKonto();

    foreach (['', '   '] as $q) {
        actingAs($user)->getJson('/items/lookup?q='.urlencode($q))
            ->assertOk()
            ->assertExactJson([]);
    }

    actingAs($user)->getJson('/items/lookup')->assertOk()->assertExactJson([]);
});

it('nekar en fråga längre än 255 tecken', function () {
    [, $user] = itemuppslagKonto();

    actingAs($user)->getJson('/items/lookup?q='.str_repeat('a', 256))
        ->assertStatus(422);
});

/*
 * Klart när: ItemLookupController anropar SearchAccessibleItems och bygger
 * inget eget åtkomstfilter (källkodsprov).
 *
 * Kommentarerna rensas borta: klassens docblock nämner filtret med flit, och
 * en mening i en kommentar ska inte kunna bevisa något om koden.
 */
it('anropar SearchAccessibleItems i stället för att skriva ett eget åtkomstfilter', function () {
    $kod = File::get(app_path('Http/Controllers/ItemLookupController.php'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);

    expect($kod)->toContain('SearchAccessibleItems $searchAccessibleItems')
        ->and($kod)->toContain('$searchAccessibleItems')
        ->and($kod)->toContain('->handle($request->user(), $q)')
        ->and($kod)->toContain('->take(8)');

    expect($kod)->not->toContain('accessibleBy');
    expect($kod)->not->toContain('ResolveItemScope');
    expect($kod)->not->toContain('whereHas');
    expect($kod)->not->toContain('Gate::');
});

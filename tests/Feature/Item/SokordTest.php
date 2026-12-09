<?php

use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldValue;

use function Pest\Laravel\getJson;

/*
 * Issue 2238 · Sökordet söks ord för ord och `%`, `_` och `!` betyder sig
 * själva ([[ADR-0122 Relevans i sökningen]] § 1–2).
 *
 * Formuleringen bor i App\Models\Item::scopeMatchingText(), som både den
 * globala sökningen (App\Actions\Item\SearchAccessibleItems) och containerns
 * lista (App\Actions\Item\ListItems) anropar. Proven går därför genom båda
 * rutterna och prövar dessutom de två publika hjälparna direkt.
 */

/*
 * Ett containerns textfält och ett värde på itemet — samma form som i
 * ItemSokTest, men med egna namn så funktionerna inte krockar när Pest
 * laddar båda filerna.
 */
function sokordFalt(Container $container, string $label): ItemField
{
    return ItemField::factory()->for($container, 'container')->create([
        'label' => $label,
        'type' => 'text',
    ]);
}

function sokordVarde(Item $item, ItemField $field, string $value): void
{
    ItemFieldValue::factory()->create([
        'item_id' => $item->id,
        'item_field_id' => $field->id,
        'value_text' => $value,
        'billed_account_id' => $item->billed_account_id,
    ]);
}

it('söker varje ord för sig och låter orden stå i olika fält', function () {
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    Item::factory()->for($container, 'container')->create([
        'name' => 'Cykel, röd',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    Item::factory()->for($container, 'container')->create([
        'name' => 'Röd',
        'description' => 'Ny cykel',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    Item::factory()->for($container, 'container')->create([
        'name' => 'Röd stol',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $response = getJson('/api/items?q='.urlencode('röd cykel'), $headers);

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('name')->all())
        ->toBe(['Cykel, röd', 'Röd']);
});

it('räknar ett ord i ett eget fälts textvärde men inte i ett raderat fält', function () {
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    $kvar = sokordFalt($container, 'Manufacturer');
    $raderat = sokordFalt($container, 'Model');

    $medVarde = Item::factory()->for($container, 'container')->create([
        'name' => 'Generator',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    $medRaderatVarde = Item::factory()->for($container, 'container')->create([
        'name' => 'Pump',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    sokordVarde($medVarde, $kvar, 'Rapp Hydema');
    sokordVarde($medRaderatVarde, $raderat, 'Bytte impeller');
    $raderat->delete();

    $hydema = getJson('/api/items?q=Hydema', $headers);
    $hydema->assertOk();
    expect($hydema->json('data'))->toHaveCount(1);
    expect($hydema->json('data.0.name'))->toBe('Generator');

    $impeller = getJson('/api/items?q=impeller', $headers);
    $impeller->assertOk();
    expect($impeller->json('data'))->toHaveCount(0);
});

it('söker procent, understreck och utropstecken som vanliga tecken', function () {
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    foreach (['Rabatt 100%', '1000 skruvar', 'abc', 'a!c'] as $namn) {
        Item::factory()->for($container, 'container')->create([
            'name' => $namn,
            'created_by_user_id' => $user->id,
            'created_by_account_id' => $account->id,
        ]);
    }

    // Utan ESCAPE hade `%` varit ett jokertecken och matchat allt.
    $procent = getJson('/api/items?q='.urlencode('100%'), $headers);
    $procent->assertOk();
    expect(collect($procent->json('data'))->pluck('name')->all())->toBe(['Rabatt 100%']);

    // `_` matchar ett tecken i LIKE; här ska den bara hitta ett bokstavligt `_`.
    $understreck = getJson('/api/items?q='.urlencode('a_c'), $headers);
    $understreck->assertOk();
    expect($understreck->json('data'))->toHaveCount(0);

    // `!` är escapetecknet och måste escapas självt.
    $utropstecken = getJson('/api/items?q='.urlencode('a!c'), $headers);
    $utropstecken->assertOk();
    expect(collect($utropstecken->json('data'))->pluck('name')->all())->toBe(['a!c']);
});

it('containerns lista följer samma regel om orden', function () {
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    Item::factory()->for($container, 'container')->create([
        'name' => 'Cykel, röd',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    Item::factory()->for($container, 'container')->create([
        'name' => 'Röd',
        'description' => 'Ny cykel',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    Item::factory()->for($container, 'container')->create([
        'name' => 'Röd stol',
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $response = getJson(
        "/api/containers/{$container->ulid}/items?q=".urlencode('röd cykel'),
        $headers,
    );

    $response->assertOk();
    expect(collect($response->json('data'))->pluck('name')->all())
        ->toBe(['Cykel, röd', 'Röd']);
});

it('ett sökord med bara blanktecken ger samma resultat som i dag', function () {
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();

    foreach (['Alfa', 'Beta'] as $namn) {
        Item::factory()->for($container, 'container')->create([
            'name' => $namn,
            'created_by_user_id' => $user->id,
            'created_by_account_id' => $account->id,
        ]);
    }

    // Dagens beteende: `%%` matchar allt, så ett tomt sökord lägger inget
    // villkor alls.
    expect(Item::query()->matchingText("  \t\n ")->count())->toBe(2);

    $utan = getJson("/api/containers/{$container->ulid}/items", $headers);
    $enbartBlank = getJson("/api/containers/{$container->ulid}/items?q=%20%20", $headers);

    $utan->assertOk();
    $enbartBlank->assertOk();
    expect($enbartBlank->json('data'))->toBe($utan->json('data'));
    expect($enbartBlank->json('data'))->toHaveCount(2);
});

it('searchWords tar bort dubbletter skiftlägesokänsligt och ger högst tio ord', function () {
    expect(Item::searchWords('  Röd   röd RÖD  cykel '))->toBe(['Röd', 'cykel']);
    expect(Item::searchWords('   '))->toBe([]);

    $elva = 'ett två tre fyra fem sex sju åtta nio tio elva';
    expect(Item::searchWords($elva))
        ->toBe(['ett', 'två', 'tre', 'fyra', 'fem', 'sex', 'sju', 'åtta', 'nio', 'tio']);
});

it('escapeLike skyddar procent, understreck och utropstecken', function () {
    expect(Item::escapeLike('100%_!'))->toBe('100!%!_!!');
});

<?php

use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\Tag;
use App\Models\User;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2368 · M155 — alternativen till transaktionsformulärets fält *Tags*
 * ([[ADR-0124 Taggar på transaktioner]] § 9): propen `transactionTags` på
 * itemvyn och containerns *Finances*. Vyn prövas i
 * tests/Feature/Frontend/TaggarPaTransaktionerTest.php. Prefixet är `ttf`.
 */

/**
 * Ett konto på gratisplanen, en container, ett item och två levande taggar
 * plus en i papperskorgen.
 *
 * @return array{0: User, 1: Container, 2: Item, 3: list<array{ulid: string, name: string, color: string|null}>}
 */
function ttfMiljo(): array
{
    [$account, $user] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $zink = Tag::factory()->for($container, 'container')->create(['name' => 'Zink', 'color' => '#ff0000']);
    $alger = Tag::factory()->for($container, 'container')->create(['name' => 'Alger', 'color' => null]);
    Tag::factory()->for($container, 'container')->create(['name' => 'Borta'])->delete();

    return [$user, $container, $item, [
        ['ulid' => $alger->ulid, 'name' => 'Alger', 'color' => null],
        ['ulid' => $zink->ulid, 'name' => 'Zink', 'color' => '#ff0000'],
    ]];
}

/**
 * De två vyernas adresser.
 *
 * @return list<string>
 */
function ttfVyer(Container $container, Item $item): array
{
    return [
        "/containers/{$container->ulid}/items/{$item->ulid}?tab=costs",
        "/containers/{$container->ulid}/costs",
    ];
}

it('skickar de levande taggarna sorterade på namn till båda vyerna på gratisplanen', function () {
    withoutVite();
    [$user, $container, $item, $förväntat] = ttfMiljo();

    foreach (ttfVyer($container, $item) as $url) {
        actingAs($user)->get($url)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('transactionTags', $förväntat),
        );
    }
});

it('skickar en tom lista till den som inte kan skapa transaktioner', function () {
    withoutVite();
    [, $container, $item] = ttfMiljo();

    $läsare = User::factory()->create();
    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => null,
        'grantee_type' => 'user',
        'grantee_id' => $läsare->id,
        'level' => 'read',
        'kind' => 'guest',
        'granted_by_user_id' => User::factory()->create()->id,
    ]);

    foreach (ttfVyer($container, $item) as $url) {
        actingAs($läsare)->get($url)->assertOk()->assertInertia(
            fn (AssertableInertia $page) => $page->where('transactionTags', []),
        );
    }
});

<?php

use App\Actions\Transaction\ListAccessibleTransactions;
use App\Actions\Transaction\ListContainerCosts;
use App\Actions\Transaction\ResolveFinanceScopes;
use App\Actions\Transaction\SyncTransactionTags;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemLink;
use App\Models\ItemTransaction;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 714 · M155 Taggar på transaktioner · [[ADR-0124 Taggar på
 * transaktioner]] § 8: svaren som beskriver en transaktion bär `tags`.
 * MCP ligger i tests/Feature/Mcp/TransaktionstaggarTest.php och exporten i
 * tests/Feature/Export/HistorikIExportenTest.php. Prefixet är `tsv`.
 */

/**
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item}
 */
function tsvMiljo(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $user, $headers, $container, $item];
}

function tsvTagg(Container $container, string $namn, ?string $color = null): Tag
{
    return Tag::factory()->for($container, 'container')->create(['name' => $namn, 'color' => $color]);
}

/**
 * @param  list<Tag>  $taggar
 */
function tsvRad(Container $container, Item $item, array $taggar = []): ItemTransaction
{
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    app(SyncTransactionTags::class)->handle($rad, array_map(fn (Tag $tagg): string => $tagg->ulid, $taggar));

    return $rad;
}

/**
 * Två levande taggar i fel ordning och en i papperskorgen, plus svarets form.
 *
 * @return array{0: list<Tag>, 1: list<array{ulid: string, name: string, color: string|null}>}
 */
function tsvTaggar(Container $container): array
{
    $zink = tsvTagg($container, 'Zink', '#ff0000');
    $alg = tsvTagg($container, 'Alger');
    $borta = tsvTagg($container, 'Borta');

    return [[$zink, $alg, $borta], [
        ['ulid' => $alg->ulid, 'name' => 'Alger', 'color' => null],
        ['ulid' => $zink->ulid, 'name' => 'Zink', 'color' => '#ff0000'],
    ]];
}

function tsvUrl(Container $container, Item $item): string
{
    return "/api/containers/{$container->ulid}/items/{$item->ulid}/transactions";
}

/**
 * Antalet frågor anropet ställer.
 */
function tsvFrågor(Closure $anrop): int
{
    DB::flushQueryLog();
    DB::enableQueryLog();
    $anrop();
    $antal = count(DB::getQueryLog());
    DB::disableQueryLog();

    return $antal;
}

it('GET, POST och PATCH bär taggarna sorterade på namn utan papperskorgen', function () {
    [, , $headers, $container, $item] = tsvMiljo();
    [$taggar, $förväntat] = tsvTaggar($container);
    $ulids = array_map(fn (Tag $tagg): string => $tagg->ulid, $taggar);

    $skapad = postJson(tsvUrl($container, $item), ['amount' => '10', 'currency' => 'EUR', 'tags' => $ulids], $headers)
        ->assertCreated();
    $taggar[2]->delete();

    $ändrad = patchJson(tsvUrl($container, $item).'/'.$skapad->json('data.ulid'), ['description' => 'Ny'], $headers)
        ->assertOk();

    expect($ändrad->json('data.tags'))->toBe($förväntat)
        ->and(getJson(tsvUrl($container, $item), $headers)->json('data.0.tags'))->toBe($förväntat);

    $andra = postJson(tsvUrl($container, $item), ['amount' => '10', 'currency' => 'EUR', 'tags' => [$ulids[0], $ulids[1]]], $headers)
        ->assertCreated();

    expect($andra->json('data.tags'))->toBe($förväntat);
});

it('transaktionslistan ställer lika många frågor med fler transaktioner och taggar', function () {
    [, , $headers, $container, $item] = tsvMiljo();
    tsvRad($container, $item, [tsvTagg($container, 'Ett')]);

    Carbon::setTestNow(now());
    getJson(tsvUrl($container, $item), $headers)->assertOk();
    $före = tsvFrågor(fn () => getJson(tsvUrl($container, $item), $headers)->assertOk());

    foreach (range(1, 3) as $n) {
        tsvRad($container, $item, [tsvTagg($container, "A{$n}"), tsvTagg($container, "B{$n}")]);
    }

    $efter = tsvFrågor(fn () => getJson(tsvUrl($container, $item), $headers)->assertOk());
    Carbon::setTestNow();

    expect($efter)->toBe($före);
});

it('itemvyns transaktioner bär taggarna, egna och ättlingarnas', function () {
    withoutVite();
    [$account, $user, , $container, $item] = tsvMiljo();
    [$taggar, $förväntat] = tsvTaggar($container);
    $barn = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);
    ItemLink::query()->insert([
        'from_item_id' => $item->id, 'to_item_id' => $barn->id, 'relation' => 'parent',
        'created_at' => now(), 'updated_at' => now(),
    ]);
    tsvRad($container, $item, $taggar);
    tsvRad($container, $barn, $taggar);
    $taggar[2]->delete();

    $props = actingAs($user)
        ->get("/containers/{$container->ulid}/items/{$item->ulid}?tab=costs")
        ->assertOk()
        ->viewData('page')['props'];

    expect($props['costs'][0]['tags'])->toBe($förväntat)
        ->and($props['descendantCosts'][0]['tags'])->toBe($förväntat);
});

it('Finances-raderna bär taggarna utan en fråga per rad', function (string $lista) {
    [, $user, , $container, $item] = tsvMiljo();
    [$taggar, $förväntat] = tsvTaggar($container);
    tsvRad($container, $item, $taggar);
    $taggar[2]->delete();

    $hämta = fn () => $lista === 'container'
        ? app(ListContainerCosts::class)->handle($user, $container)
        : app(ListAccessibleTransactions::class)->handle($user, app(ResolveFinanceScopes::class)->handle($user)['all']);

    expect($hämta()->items()[0]['tags'])->toBe($förväntat);

    $före = tsvFrågor($hämta);

    foreach (range(1, 3) as $n) {
        tsvRad($container, $item, [tsvTagg($container, "A{$n}")]);
    }
    // En rad utan taggar har en tom lista, inte en saknad nyckel.
    $utan = tsvRad($container, $item);

    expect(tsvFrågor($hämta))->toBe($före)
        ->and(collect($hämta()->items())->firstWhere('ulid', $utan->ulid)['tags'])->toBe([]);
})->with(['container', 'konto']);

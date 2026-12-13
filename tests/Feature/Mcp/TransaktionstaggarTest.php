<?php

use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Tag;

/*
 * Issue 714 · M155 · [[ADR-0124 Taggar på transaktioner]] § 8: transactions_*
 * tar emot och bär `tags`. Hjälparna har prefixet `mtt`.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

/**
 * @return array{0: string, 1: Container, 2: Item}
 */
function mttMiljo(): array
{
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    return [$token, $container, Item::factory()->create(['container_id' => $container->id])];
}

/**
 * @return list<string>
 */
function mttKopplade(ItemTransaction $rad): array
{
    return $rad->fresh()->tags()->orderBy('name')->pluck('tag.ulid')->all();
}

it('transactions_create och transactions_update sätter, ersätter och tömmer taggarna', function () {
    [$token, $container, $item] = mttMiljo();
    $zink = Tag::factory()->for($container, 'container')->create(['name' => 'Zink', 'color' => '#ff0000']);
    $alg = Tag::factory()->for($container, 'container')->create(['name' => 'Alger', 'color' => null]);
    $förväntat = [
        ['ulid' => $alg->ulid, 'name' => 'Alger', 'color' => null],
        ['ulid' => $zink->ulid, 'name' => 'Zink', 'color' => '#ff0000'],
    ];

    $svar = mcpResultat(mcpVerktyg($token, 'transactions_create', [
        'item' => $item->ulid, 'amount' => '100', 'currency' => 'SEK', 'tags' => [$zink->ulid, $alg->ulid],
    ]));
    $rad = ItemTransaction::query()->where('ulid', $svar['ulid'])->sole();

    expect($svar['tags'])->toBe($förväntat)
        ->and(mttKopplade($rad))->toBe([$alg->ulid, $zink->ulid]);

    $lista = mcpResultat(mcpVerktyg($token, 'transactions_list', ['item' => $item->ulid]));
    expect($lista['transactions'][0]['tags'])->toBe($förväntat);

    // Utelämnad nyckel: orörda.
    $svar = mcpResultat(mcpVerktyg($token, 'transactions_update', ['transaction' => $rad->ulid, 'description' => 'Ny']));
    expect($svar['tags'])->toBe($förväntat)
        ->and(mttKopplade($rad))->toBe([$alg->ulid, $zink->ulid]);

    // Ersätter hela mängden.
    $svar = mcpResultat(mcpVerktyg($token, 'transactions_update', ['transaction' => $rad->ulid, 'tags' => [$zink->ulid]]));
    expect($svar['tags'])->toBe([$förväntat[1]])
        ->and(mttKopplade($rad))->toBe([$zink->ulid]);

    // En tom lista tar bort alla.
    $svar = mcpResultat(mcpVerktyg($token, 'transactions_update', ['transaction' => $rad->ulid, 'tags' => []]));
    expect($svar['tags'])->toBe([])
        ->and(mttKopplade($rad))->toBe([]);
});

it('en tagg i en annan container ger valideringsfel och ingen skrivning', function () {
    [$token, $container, $item] = mttMiljo();
    $främmande = Tag::factory()->for(Container::factory()->create(), 'container')->create();

    $fel = mcpFel(mcpVerktyg($token, 'transactions_create', [
        'item' => $item->ulid, 'amount' => '100', 'currency' => 'SEK', 'tags' => [$främmande->ulid],
    ]));

    expect($fel['code'])->toBe('validation.failed')
        ->and($fel['data']['fields'])->toHaveKey('tags')
        ->and(ItemTransaction::query()->count())->toBe(0);

    $rad = ItemTransaction::factory()->create([
        'item_id' => $item->id, 'container_id' => $container->id, 'description' => 'Före',
    ]);

    $fel = mcpFel(mcpVerktyg($token, 'transactions_update', [
        'transaction' => $rad->ulid, 'description' => 'Efter', 'tags' => [$främmande->ulid],
    ]));

    expect($fel['data']['fields'])->toHaveKey('tags')
        ->and($rad->fresh()->description)->toBe('Före')
        ->and(mttKopplade($rad))->toBe([]);
});

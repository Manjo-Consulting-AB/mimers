<?php

use App\Models\Item;

/*
 * Issue 2865 · Riktningen i `relations_create`, se [[ADR-0087 MCP-server för
 * agenter]] Riktning 15: `relation` säger vad `item` är för `other`, och
 * beskrivningarna säger samma sak som koden gör.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

/**
 * @return array{0: string, 1: Item, 2: Item}
 */
function riktningMiljo(): array
{
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    return [
        $token,
        Item::factory()->create(['container_id' => $container->id, 'name' => 'A']),
        Item::factory()->create(['container_id' => $container->id, 'name' => 'B']),
    ];
}

/**
 * @return array<string, mixed>
 */
function riktningKoppla(string $token, Item $item, Item $other, string $relation): array
{
    return mcpResultat(mcpVerktyg($token, 'relations_create', [
        'item' => $item->ulid,
        'other' => $other->ulid,
        'relation' => $relation,
    ]));
}

/**
 * @return array<string, string> motpartens ULID => vad den är för itemet
 */
function riktningLista(string $token, Item $item): array
{
    $svar = mcpResultat(mcpVerktyg($token, 'relations_list', ['item' => $item->ulid]));

    return array_column($svar['relations'], 'relation', 'ulid');
}

it('gör item till förälder med parent', function () {
    [$token, $a, $b] = riktningMiljo();

    $svar = riktningKoppla($token, $a, $b, 'parent');

    expect($svar)->toEqual([
        'item' => $a->ulid,
        'other' => $b->ulid,
        'relation' => 'parent',
        'parent' => $a->ulid,
        'child' => $b->ulid,
    ])->and(riktningLista($token, $a))->toBe([$b->ulid => 'child']);
});

it('lägger item under other med child', function () {
    [$token, $a, $b] = riktningMiljo();

    $svar = riktningKoppla($token, $a, $b, 'child');

    expect($svar)->toEqual([
        'item' => $a->ulid,
        'other' => $b->ulid,
        'relation' => 'child',
        'parent' => $b->ulid,
        'child' => $a->ulid,
    ])->and(riktningLista($token, $a))->toBe([$b->ulid => 'parent']);
});

it('svarar utan parent och child för related', function () {
    [$token, $a, $b] = riktningMiljo();

    expect(riktningKoppla($token, $a, $b, 'related'))->toEqual([
        'item' => $a->ulid,
        'other' => $b->ulid,
        'relation' => 'related',
    ]);
});

it('beskriver riktningen ordagrant', function () {
    [$token] = riktningMiljo();

    $verktyg = collect(mcpAnropa($token, 'tools/list', ['per_page' => 100])->assertOk()->json('result.tools'))
        ->firstWhere('name', 'relations_create');

    expect($verktyg['description'])
        ->toContain('relation is what THIS item is to the other one: with parent, item becomes the parent of other; with child, item is placed under other; related has no direction.')
        ->toContain('In the error item_link.pair_exists, relation is the reverse: what the other item already is to this one.')
        ->not->toContain('what the OTHER item becomes')
        ->and($verktyg['inputSchema']['properties']['relation']['description'])
        ->toBe('What item is to other. parent: item is above other. child: item is below other. related: no direction.');
});

it('säger i pair_exists vad motparten redan är för item', function () {
    [$token, $a, $b] = riktningMiljo();
    riktningKoppla($token, $a, $b, 'parent');

    $fel = mcpFel(mcpVerktyg($token, 'relations_create', [
        'item' => $a->ulid,
        'other' => $b->ulid,
        'relation' => 'parent',
    ]));

    expect($fel['code'])->toBe('item_link.pair_exists')
        ->and($fel['data'])->toEqual(['item' => $b->ulid, 'relation' => 'child']);
});

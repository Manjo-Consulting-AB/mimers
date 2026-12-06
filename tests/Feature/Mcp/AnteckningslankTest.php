<?php

use App\Models\Item;

/*
 * Issue 2112 · M127 Länkar i anteckningen, se [[ADR-0117 Länkar mellan items
 * i anteckningen]] § 6. Anteckningen returneras som rå text som i dag, och
 * agenten känner igen länken genom verktygens beskrivningar. En länk som
 * skrivs via items_notes_update kommer tillbaka oförändrad via items_get.
 *
 * Hjälparna mcpAgentMedToken(), mcpAnropa(), mcpVerktyg() och mcpResultat()
 * bor i tests/Support/McpHjalpare.php.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

/**
 * En agent med token, en egen container och två items i den: det som får
 * anteckningen och det som anteckningen länkar till.
 *
 * @return array{0: string, 1: Item, 2: Item}
 */
function anteckningslankMiljo(): array
{
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    $item = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);
    $other = Item::factory()->create(['container_id' => $container->id, 'name' => 'Oljefiltret']);

    return [$token, $item, $other];
}

it('skriver en länk i anteckningen och läser tillbaka exakt samma text', function () {
    [$token, $item, $other] = anteckningslankMiljo();

    $text = 'Bytt olja i höstas. Se [Motorn](item:'.$other->ulid.').';

    mcpResultat(mcpVerktyg($token, 'items_notes_update', [
        'item' => $item->ulid,
        'notes' => $text,
    ]));

    $svar = mcpResultat(mcpVerktyg($token, 'items_get', ['item' => $item->ulid]));

    expect($svar['content']['notes'])->toBe($text);
});

it('beskriver länkformen i beskrivningarna av items_get och items_notes_update', function () {
    [, $token] = mcpAgentMedToken();

    $verktyg = collect(mcpAnropa($token, 'tools/list', ['per_page' => 100])->json('result.tools'))->keyBy('name');

    expect($verktyg['items_get']['description'])
        ->toContain('`item:<ULID>`')
        ->toContain('/items/<ULID>')
        ->toContain('fetch it with items_get')
        ->toContain('You may lack access to it');

    expect($verktyg['items_notes_update']['description'])
        ->toContain('[name](item:<ULID>)')
        ->toContain("Use the item's ULID, never its name");
});

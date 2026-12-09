<?php

use App\Models\Item;
use Illuminate\Support\Facades\RateLimiter;

/*
 * M134 · issue 651 — transaktionens beskrivning och lånets anteckning går rå
 * genom agenten, se app/Mcp/Tools/TransactionsCreate.php,
 * app/Mcp/Tools/TransactionsUpdate.php, app/Mcp/Tools/CostsCreate.php,
 * app/Mcp/Tools/CostsUpdate.php och app/Mcp/Tools/LoansCreate.php samt
 * [[ADR-0120 Länkar mellan items i fler fält]] § 6.
 *
 * Fälten är vanlig text. Agenten skriver och läser dem som rå text, precis
 * som anteckningen ([[ADR-0117 Länkar mellan items i anteckningen]] § 6), och
 * beskrivningen av varje verktyg som skriver fältet bär samma mening som
 * `items_notes_update`.
 *
 * Hjälparna mcpAgentMedToken(), mcpAnropa(), mcpVerktyg(), mcpResultat() och
 * mcpEgenContainer() bor i tests/Support/McpHjalpare.php.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
    RateLimiter::clear('x');
});

/**
 * En agent med token, en egen container och två items i den: det som får
 * raden och det som texten länkar till.
 *
 * @return array{0: string, 1: Item, 2: Item}
 */
function transaktionenslankMcpMiljo(): array
{
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    $item = Item::factory()->create(['container_id' => $container->id, 'name' => 'Båten']);
    $motorn = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);

    return [$token, $item, $motorn];
}

it('säger i de fem verktygen hur en länk skrivs', function () {
    [$token] = transaktionenslankMcpMiljo();

    $verktyg = collect(mcpAnropa($token, 'tools/list', ['per_page' => 100])->json('result.tools'))->keyBy('name');

    foreach (['transactions_create', 'transactions_update', 'costs_create', 'costs_update', 'loans_create'] as $namn) {
        expect($verktyg[$namn]['description'] ?? null)
            ->toContain('A link to another item is written as [name](item:<ULID>).');
    }
});

it('skriver transaktionens beskrivning med en länk och läser tillbaka exakt samma text', function () {
    [$token, $item, $motorn] = transaktionenslankMcpMiljo();

    $text = 'Se [Motorn](item:'.$motorn->ulid.').';

    $skapad = mcpResultat(mcpVerktyg($token, 'transactions_create', [
        'item' => $item->ulid,
        'amount' => '125.50',
        'description' => $text,
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'transactions_list', ['item' => $item->ulid]));

    expect($lista['transactions'][0]['content']['description'])->toBe($text);

    $uppdaterad = 'Bytte även [Motorn](item:'.$motorn->ulid.') i höstas.';

    mcpResultat(mcpVerktyg($token, 'transactions_update', [
        'transaction' => $skapad['ulid'],
        'description' => $uppdaterad,
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'transactions_list', ['item' => $item->ulid]));

    expect($lista['transactions'][0]['content']['description'])->toBe($uppdaterad);
});

it('skriver lånets anteckning med en länk och läser tillbaka exakt samma text', function () {
    [$token, $item, $motorn] = transaktionenslankMcpMiljo();

    $text = 'Lånade ut med [Motorn](item:'.$motorn->ulid.').';

    mcpResultat(mcpVerktyg($token, 'loans_create', [
        'item' => $item->ulid,
        'borrower_name' => 'Grannen',
        'lent_at' => '2026-09-01',
        'note' => $text,
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'loans_list', ['item' => $item->ulid]));

    expect($lista['loans'][0]['content']['note'])->toBe($text);
});

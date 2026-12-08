<?php

use App\Models\Item;
use Illuminate\Support\Facades\RateLimiter;

/*
 * M134 · issue 650 — schemats anteckning och kommentaren när en uppgift
 * markeras klar går rå genom agenten, se app/Mcp/Tools/SchedulesCreate.php,
 * app/Mcp/Tools/SchedulesUpdate.php och app/Mcp/Tools/OccurrencesComplete.php
 * samt [[ADR-0120 Länkar mellan items i fler fält]] § 6.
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
 * uppgiften och det som texten länkar till.
 *
 * @return array{0: string, 1: Item, 2: Item}
 */
function uppgiftslankMcpMiljo(): array
{
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    $item = Item::factory()->create(['container_id' => $container->id, 'name' => 'Båten']);
    $motorn = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);

    return [$token, $item, $motorn];
}

it('säger i schedules_create, schedules_update och occurrences_complete hur en länk skrivs', function () {
    [$token] = uppgiftslankMcpMiljo();

    $verktyg = collect(mcpAnropa($token, 'tools/list', ['per_page' => 100])->json('result.tools'))->keyBy('name');

    foreach (['schedules_create', 'schedules_update', 'occurrences_complete'] as $namn) {
        expect($verktyg[$namn]['description'] ?? null)
            ->toContain('A link to another item is written as [name](item:<ULID>).');
    }
});

it('skriver schemats anteckning med en länk och läser tillbaka exakt samma text', function () {
    [$token, $item, $motorn] = uppgiftslankMcpMiljo();

    $text = 'Se [Motorn](item:'.$motorn->ulid.').';

    $skapad = mcpResultat(mcpVerktyg($token, 'schedules_create', [
        'item' => $item->ulid,
        'title' => 'Byt impeller',
        'notes' => $text,
        'recurrence_type' => 'interval',
        'interval_unit' => 'month',
        'interval_count' => 12,
        'anchor_date' => '2027-05-05',
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'schedules_list', ['item' => $item->ulid]));

    expect($lista['schedules'][0]['content']['notes'])->toBe($text);

    $uppdaterad = 'Bytte även [Motorn](item:'.$motorn->ulid.') i höstas.';

    mcpResultat(mcpVerktyg($token, 'schedules_update', [
        'schedule' => $skapad['ulid'],
        'notes' => $uppdaterad,
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'schedules_list', ['item' => $item->ulid]));

    expect($lista['schedules'][0]['content']['notes'])->toBe($uppdaterad);
});

it('skriver kommentaren med en länk och läser tillbaka exakt samma text', function () {
    [$token, $item, $motorn] = uppgiftslankMcpMiljo();

    mcpResultat(mcpVerktyg($token, 'schedules_create', [
        'item' => $item->ulid,
        'title' => 'Byt impeller',
        'recurrence_type' => 'interval',
        'interval_unit' => 'month',
        'interval_count' => 12,
        'anchor_date' => '2027-05-05',
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'occurrences_list', ['item' => $item->ulid]));
    $oppen = collect($lista['occurrences'])->firstWhere('status', 'open');

    expect($oppen)->not->toBeNull();

    $text = 'Bytte även [Motorn](item:'.$motorn->ulid.').';

    mcpResultat(mcpVerktyg($token, 'occurrences_complete', [
        'occurrence' => $oppen['ulid'],
        'completion_note' => $text,
    ]));

    $lista = mcpResultat(mcpVerktyg($token, 'occurrences_list', ['item' => $item->ulid]));
    $avklarad = collect($lista['occurrences'])->firstWhere('status', 'completed');

    expect($avklarad['content']['completion_note'])->toBe($text);
});

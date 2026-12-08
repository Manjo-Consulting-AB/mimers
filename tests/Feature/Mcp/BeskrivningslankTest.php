<?php

// rott-pa-basen: M134 issue 649 — meningen om länkformen kom med #2188 och beskrivningen går redan rå genom agenten; provet låser beteendet, ingen kod i app/Mcp ändras.

use App\Models\Item;
use Illuminate\Support\Facades\RateLimiter;

/*
 * M134 · issue 649 — itemets beskrivning går rå genom agenten, se
 * app/Mcp/Tools/ItemsUpdate.php, app/Mcp/Tools/ItemsGet.php och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 6.
 *
 * Beskrivningen är vanlig text. Agenten skriver och läser den som rå text,
 * precis som anteckningen ([[ADR-0117 Länkar mellan items i anteckningen]]
 * § 6): meningen om länkformen i `items_create` och `items_update` prövas
 * redan i tests/Feature/Mcp/FaltOchMallTest.php, eftersom samma verktyg
 * skriver de egna fälten sedan issue 648.
 *
 * Hjälparna mcpAgentMedToken(), mcpVerktyg(), mcpResultat() och
 * mcpEgenContainer() bor i tests/Support/McpHjalpare.php.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
    RateLimiter::clear('x');
});

it('skriver beskrivningen med en länk och läser tillbaka exakt samma text', function () {
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    $motorn = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);
    $item = Item::factory()->create(['container_id' => $container->id, 'name' => 'Båten']);

    $text = 'Se [Motorn](item:'.$motorn->ulid.').';

    mcpResultat(mcpVerktyg($token, 'items_update', [
        'item' => $item->ulid,
        'description' => $text,
    ]));

    $svar = mcpResultat(mcpVerktyg($token, 'items_get', ['item' => $item->ulid]));

    expect($svar['content']['description'])->toBe($text);
});

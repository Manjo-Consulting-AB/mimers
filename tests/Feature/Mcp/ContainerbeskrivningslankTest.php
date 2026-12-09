<?php

use App\Models\Container;
use App\Models\Item;
use Illuminate\Support\Facades\RateLimiter;

/*
 * M139 · containerns beskrivning går rå genom agenten, se
 * app/Mcp/Tools/ContainersCreate.php, app/Mcp/Tools/ContainersUpdate.php och
 * [[ADR-0120 Länkar mellan items i fler fält]] § 6.
 *
 * Fältet är vanlig text, och agenten skriver och läser det som rå text.
 * Beskrivningen av de två verktygen som skriver fältet bär samma mening som
 * `items_notes_update`: en länk till ett annat item skrivs
 * `[name](item:<ULID>)`.
 *
 * Hjälparna mcpAgentMedToken(), mcpAnropa(), mcpVerktyg(), mcpResultat() och
 * mcpEgenContainer() bor i tests/Support/McpHjalpare.php.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
    RateLimiter::clear('x');
});

it('säger i containers_create och containers_update hur en länk skrivs', function () {
    [$agent, $token] = mcpAgentMedToken();
    mcpEgenContainer($agent);

    $verktyg = collect(mcpAnropa($token, 'tools/list', ['per_page' => 100])->json('result.tools'))->keyBy('name');

    foreach (['containers_create', 'containers_update'] as $namn) {
        // Verktygets egen beskrivning, som items_notes_update (ADR-0120 § 6) …
        expect($verktyg[$namn]['description'] ?? null)
            ->toContain('A link to another item is written as [name](item:<ULID>).');

        // … och fältets beskrivning i schemat.
        expect($verktyg[$namn]['inputSchema']['properties']['description']['description'] ?? null)
            ->toContain('A link to another item is written as [name](item:<ULID>).');
    }
});

it('skriver containerns beskrivning med en länk och bevarar texten orörd', function () {
    [$agent, $token] = mcpAgentMedToken();
    $container = mcpEgenContainer($agent);

    $motorn = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);

    $text = 'Se [Motorn](item:'.$motorn->ulid.').';

    mcpResultat(mcpVerktyg($token, 'containers_update', [
        'container' => $container->ulid,
        'description' => $text,
    ]));

    expect($container->fresh()->description)->toBe($text);

    // Containers_create kräver att användaren har låtit agenten skapa
    // containrar (agent.create_containers_not_allowed annars).
    $agent->create_containers = true;
    $agent->save();

    $svar = mcpResultat(mcpVerktyg($token, 'containers_create', [
        'name' => 'Ny container',
        'description' => $text,
    ]));

    expect(Container::query()->where('ulid', $svar['ulid'])->firstOrFail()->description)->toBe($text);
});

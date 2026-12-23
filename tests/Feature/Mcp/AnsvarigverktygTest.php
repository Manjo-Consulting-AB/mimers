<?php

use App\Actions\Inbox\ResolveInbox;
use App\Actions\Schedule\OpenNextOccurrence;
use App\Models\Agent;
use App\Models\Container;
use App\Models\Item;
use App\Models\Schedule;
use App\Models\User;

/*
 * M149 · issue 2310 · Ansvarig genom MCP — [[ADR-0123 Ansvarig för en
 * uppgift]] § 5, § 10–12 och [[ADR-0087 MCP-server för agenter]] Riktning 15
 * och 18.
 *
 * Verktygen går genom samma actions och samma felkod som REST-API:et, och
 * `assignees_list` är listan över möjliga ansvariga med agentens `write` som
 * grind. Hjälparna mcpAgentMedToken(), mcpVerktyg(), mcpFel(), mcpResultat()
 * och mcpEgenContainer() bor i tests/Support/McpHjalpare.php.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

/**
 * En agent med token, en egen container, ett item och två personer som får
 * vara ansvariga: agentens användare (ägaren) och en medlem med `write`.
 *
 * @return array{0: Agent, 1: string, 2: User, 3: Container, 4: Item, 5: User}
 */
function ansvarigMcpMiljo(): array
{
    [$agent, $token, $användare] = mcpAgentMedToken();

    $container = mcpEgenContainer($agent);

    $item = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);

    $medlem = User::factory()->create(['name' => 'Medlem']);
    beviljaAccess($container, $medlem, 'write', 'member');

    return [$agent, $token, $användare, $container, $item, $medlem];
}

it('schedules_create och schedules_update sätter och tar bort ansvarig', function () {
    [, $token, $användare, , $item, $medlem] = ansvarigMcpMiljo();

    $skapat = mcpResultat(mcpVerktyg($token, 'schedules_create', [
        'item' => $item->ulid,
        'title' => 'Oljebyte',
        'recurrence_type' => 'none',
        'assignee' => $medlem->ulid,
    ]));

    expect($skapat['assignee'])->toBe([
        'ulid' => $medlem->ulid,
        'name' => $medlem->name,
    ]);

    // Byt till en annan möjlig person.
    $bytt = mcpResultat(mcpVerktyg($token, 'schedules_update', [
        'schedule' => $skapat['ulid'],
        'assignee' => $användare->ulid,
    ]));

    expect($bytt['assignee'])->toBe([
        'ulid' => $användare->ulid,
        'name' => $användare->name,
    ]);

    // `null` tar bort henne.
    $borttagen = mcpResultat(mcpVerktyg($token, 'schedules_update', [
        'schedule' => $skapat['ulid'],
        'assignee' => null,
    ]));

    expect($borttagen['assignee'])->toBeNull();
});

it('assignees_list ger de möjliga ansvariga', function () {
    [, $token, $användare, $container, $item, $medlem] = ansvarigMcpMiljo();

    $svar = mcpResultat(mcpVerktyg($token, 'assignees_list', [
        'container' => $container->ulid,
        'item' => $item->ulid,
    ]));

    $rader = collect($svar['assignees']);

    expect($rader->pluck('ulid')->all())->toContain($användare->ulid, $medlem->ulid)
        ->and($rader->firstWhere('ulid', $medlem->ulid))->toBe([
            'ulid' => $medlem->ulid,
            'name' => $medlem->name,
        ]);
});

it('assignees_list följer agentens användares ordning med sv-SE', function () {
    [, $token, $användare, $container, $item, $medlem] = ansvarigMcpMiljo();

    // [[ADR-0134 Ordningen i listor och bokstäverna i sökningen]] § 1: listan
    // går genom NameOrder med användaren bakom nyckeln.
    $användare->forceFill(['name' => 'Zebra', 'format_locale' => 'sv-SE'])->save();
    $medlem->forceFill(['name' => 'Ångpanna'])->save();

    foreach (['Äpple', 'Apa', 'Ö'] as $namn) {
        beviljaAccess($container, User::factory()->create(['name' => $namn]), 'write', 'member');
    }

    $svar = mcpResultat(mcpVerktyg($token, 'assignees_list', [
        'container' => $container->ulid,
        'item' => $item->ulid,
    ]));

    expect(collect($svar['assignees'])->pluck('name')->all())
        ->toBe(['Apa', 'Zebra', 'Ångpanna', 'Äpple', 'Ö']);
});

it('assignees_list ger resource.not_found när itemet inte ligger i containern', function () {
    [, $token, , , $item] = ansvarigMcpMiljo();

    $annanContainer = Container::factory()->create();

    $fel = mcpFel(mcpVerktyg($token, 'assignees_list', [
        'container' => $annanContainer->ulid,
        'item' => $item->ulid,
    ]));

    expect($fel['code'])->toBe('resource.not_found');
});

it('felet bär hinten för schedule.assignee_not_eligible', function () {
    [, $token, , , $item] = ansvarigMcpMiljo();

    // En person utan åtkomst till itemet klarar inte prövningen.
    $främmande = User::factory()->create();

    $fel = mcpFel(mcpVerktyg($token, 'schedules_create', [
        'item' => $item->ulid,
        'title' => 'Oljebyte',
        'recurrence_type' => 'none',
        'assignee' => $främmande->ulid,
    ]));

    expect($fel['code'])->toBe('schedule.assignee_not_eligible')
        ->and($fel['data'])->toBe([])
        ->and($fel['hint'])->toBe('The assignee must be a person with write access to the item. Use assignees_list to see who can be assigned.');
});

it('schedules_list och occurrences_list visar assignee', function () {
    [, $token, $användare, , $item] = ansvarigMcpMiljo();

    $schema = Schedule::factory()->for($item, 'item')->create([
        'title' => 'Oljebyte',
        'assignee_user_id' => $användare->id,
    ]);

    $lista = mcpResultat(mcpVerktyg($token, 'schedules_list', ['item' => $item->ulid]));

    expect(collect($lista['schedules'])->firstWhere('ulid', $schema->ulid)['assignee'])->toBe([
        'ulid' => $användare->ulid,
        'name' => $användare->name,
    ]);

    [, $förekomst] = oppnaForekomst($item, [
        'title' => 'Serva motorn',
        'assignee_user_id' => $användare->id,
    ]);

    $förekomster = mcpResultat(mcpVerktyg($token, 'occurrences_list', ['item' => $item->ulid]));

    expect(collect($förekomster['occurrences'])->firstWhere('ulid', $förekomst->ulid)['assignee'])->toBe([
        'ulid' => $användare->ulid,
        'name' => $användare->name,
    ]);
});

it('inbox_tasks_process sätter ansvarig mot målitemet', function () {
    [$agent, $token, $användare] = mcpAgentMedToken();

    // Agenten behöver `delete` i schedules på inboxens item.
    $inbox = app(ResolveInbox::class)->handle($agent->user);
    mcpSlaPaI($agent, $inbox->container);

    $schema = Schedule::factory()->create([
        'item_id' => $inbox->id,
        'recurrence_type' => 'none',
        'title' => 'Ring',
        'interval_unit' => null,
        'interval_count' => null,
        'anchor_date' => null,
    ]);
    app(OpenNextOccurrence::class)->handle($schema, now());

    $mål = Item::factory()->create([
        'container_id' => mcpEgenContainer($agent, 'Mål')->id,
        'name' => 'Målet',
    ]);

    $svar = mcpResultat(mcpVerktyg($token, 'inbox_tasks_process', [
        'schedule' => $schema->ulid,
        'target' => $mål->ulid,
        'assignee' => $användare->ulid,
    ]));

    // Både svaret och kolumnen: uppdraget prövades mot MÅLITEMETS `write`
    // ([[ADR-0123 Ansvarig för en uppgift]] § 12).
    expect($svar['assignee'])->toBe([
        'ulid' => $användare->ulid,
        'name' => $användare->name,
    ])->and($schema->fresh()->assignee_user_id)->toBe($användare->id)
        ->and($schema->fresh()->item_id)->toBe($mål->id);
});

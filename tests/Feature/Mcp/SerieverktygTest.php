<?php

use App\Models\Agent;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\Notification;
use App\Models\User;

use function Pest\Laravel\travelTo;

/*
 * Issue 619 · Serieverktygen, se [[ADR-0115 Seriefält]] § 10 och
 * [[ADR-0087 MCP-server för agenter]] Tillägg 2026-12-04.
 *
 * `series_record` skriver ett värde genom issue 618:s actions, med `point`
 * ändrar eller tar det bort, och `series_list` läser serien i tidsordning med
 * REST-ytans sidindelning. Ett borttaget värde räknas inte mot raderingstaket
 * och ger ingen notis.
 *
 * Hjälparna mcpAgentMedToken(), mcpVerktyg(), mcpFel(), mcpResultat(),
 * mcpEgenContainer() och skrivNiva() bor i tests/Support/McpHjalpare.php.
 * Allt här är prefixat `serieVerktyg` — Pest delar global namnrymd mellan
 * testfilerna.
 */

beforeEach(function (): void {
    config(['mcp.enabled' => true]);
    mcpSakerstallNycklar();
});

/**
 * En agent med `delete` överallt, en egen container, ett item och ett
 * seriefält i containern.
 *
 * @return array{0: Agent, 1: string, 2: User, 3: Container, 4: Item, 5: ItemField}
 */
function serieVerktygMiljo(): array
{
    [$agent, $token, $anvandare] = mcpAgentMedToken();

    $container = mcpEgenContainer($agent);
    $item = Item::factory()->create(['container_id' => $container->id, 'name' => 'Motorn']);

    $field = ItemField::factory()->for($container, 'container')->create([
        'label' => 'Motortimmar',
        'type' => 'series',
        'position' => 1,
    ]);

    return [$agent, $token, $anvandare, $container, $item, $field];
}

/**
 * Skriver ett värde genom verktyget och ger svaret.
 */
function serieVerktygSkriv(string $token, Item $item, ItemField $field, array $argument = [])
{
    return mcpVerktyg($token, 'series_record', array_merge([
        'item' => $item->ulid,
        'field' => $field->ulid,
    ], $argument));
}

/**
 * Läser serien genom verktyget och ger svaret.
 */
function serieVerktygLista(string $token, Item $item, ItemField $field, array $argument = [])
{
    return mcpVerktyg($token, 'series_list', array_merge([
        'item' => $item->ulid,
        'field' => $field->ulid,
    ], $argument));
}

// ─── series_record ──────────────────────────────────────────────────────────

it('skriver ett värde med tidpunkten nu när at utelämnas och svarar med värdets ulid', function () {
    [, $token, , , $item, $field] = serieVerktygMiljo();

    travelTo('2026-09-30 12:00:00');

    $svar = mcpResultat(serieVerktygSkriv($token, $item, $field, ['value' => 1301]));

    expect($svar['ulid'])->toBeString()
        ->and($svar['item'])->toBe($item->ulid)
        ->and($svar['field'])->toBe($field->ulid)
        ->and($svar['at'])->toBe('2026-09-30T12:00:00Z')
        ->and($svar['value'])->toBe('1301.000000')
        ->and($svar['deleted'])->toBeFalse();

    $rad = ItemFieldPoint::query()->where('ulid', $svar['ulid'])->firstOrFail();

    expect($rad->recorded_at->utc()->format('Y-m-d\TH:i:s\Z'))->toBe('2026-09-30T12:00:00Z');
});

it('ger två värden i tidsordning och låter samma tidpunkt ersätta värdet', function () {
    [, $token, , , $item, $field] = serieVerktygMiljo();

    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301]));
    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 1309]));

    $lista = mcpResultat(serieVerktygLista($token, $item, $field));

    expect(collect($lista['points'])->pluck('value')->all())->toBe(['1301.000000', '1309.000000']);

    // Samma tidpunkt igen: ett värde, det senaste.
    $svar = mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1302]));

    expect($svar['value'])->toBe('1302.000000');

    $lista = mcpResultat(serieVerktygLista($token, $item, $field));

    expect(collect($lista['points'])->pluck('value')->all())->toBe(['1302.000000', '1309.000000']);
});

it('ändrar ett värde med point', function () {
    [, $token, , , $item, $field] = serieVerktygMiljo();

    $skrivet = mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T08:00Z', 'value' => 1301]));

    $andrat = mcpResultat(serieVerktygSkriv($token, $item, $field, [
        'point' => $skrivet['ulid'],
        'value' => 1302,
    ]));

    expect($andrat['ulid'])->toBe($skrivet['ulid'])
        ->and($andrat['value'])->toBe('1302.000000')
        ->and($andrat['deleted'])->toBeFalse();

    $lista = mcpResultat(serieVerktygLista($token, $item, $field));

    expect($lista['points'])->toHaveCount(1)
        ->and($lista['points'][0]['value'])->toBe('1302.000000');
});

it('tar bort ett värde med point och value: null utan raderingstak och utan notis', function () {
    [$agent, $token, $anvandare, , $item, $field] = serieVerktygMiljo();

    // Taket står på noll: en riktig radering hade nekats, men ett
    // serievärde räknas inte mot det (ADR-0115 § 10, ADR-0087 Riktning 8).
    config(['mcp.rate_limits.delete.agent' => [[0, 3600]]]);

    $skrivet = mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T08:00Z', 'value' => 1301]));

    $borttaget = mcpResultat(serieVerktygSkriv($token, $item, $field, [
        'point' => $skrivet['ulid'],
        'value' => null,
    ]));

    expect($borttaget['ulid'])->toBe($skrivet['ulid'])
        ->and($borttaget['deleted'])->toBeTrue()
        ->and($borttaget['value'])->toBeNull();

    expect(ItemFieldPoint::query()->count())->toBe(0);

    $lista = mcpResultat(serieVerktygLista($token, $item, $field));

    expect($lista['points'])->toBe([]);

    // Händelseloggen bär värdet och tidpunkten, men inte en raderingsbatch:
    // värdet räknas inte mot taket och ingår inte i en notis.
    $logg = AuditLog::query()
        ->where('action', AuditLog::ACTION_FIELD_POINT_DELETED)
        ->firstOrFail();

    expect($logg->agent_id)->toBe($agent->id)
        ->and($logg->meta['value'])->toBe('1301.000000')
        ->and($logg->meta)->not->toHaveKey('agent_deletion_batch');

    expect(Notification::query()
        ->where('user_id', $anvandare->id)
        ->where('type', Notification::TYPE_AGENT_DELETED)
        ->count())->toBe(0);
});

it('avvisar value: null utan point som ett valideringsfel', function () {
    [, $token, , , $item, $field] = serieVerktygMiljo();

    $fel = mcpFel(serieVerktygSkriv($token, $item, $field, ['value' => null]));

    expect($fel['code'])->toBe('validation.failed')
        ->and($fel['data']['fields']['value'][0]['code'])->toBe('validation.required_without');
});

it('avvisar ett fält som inte är en serie med field.not_applicable', function () {
    [, $token, , $container, $item] = serieVerktygMiljo();

    $text = ItemField::factory()->for($container, 'container')->create([
        'label' => 'Färg',
        'type' => 'text',
    ]);

    $fel = mcpFel(serieVerktygSkriv($token, $item, $text, ['value' => 1301]));

    expect($fel['code'])->toBe('field.not_applicable')
        ->and($fel['data']['field'])->toBe($text->ulid);
});

it('nekar en agent med läsnivå att skriva men låter den lista', function () {
    [$agent, $token, , $container, $item, $field] = serieVerktygMiljo();

    mcpResultat(serieVerktygSkriv($token, $item, $field, ['value' => 1301]));

    skrivNiva($agent, $container, 'items', 'read');

    // Läsningen fungerar fortfarande.
    mcpResultat(serieVerktygLista($token, $item, $field));

    $fel = mcpFel(serieVerktygSkriv($token, $item, $field, ['value' => 1302]));

    expect($fel['code'])->toBe('agent.forbidden');
});

it('ger resource.not_found när agenten inte är påslagen i containern', function () {
    [$agent, $token, , , $item, $field] = serieVerktygMiljo();

    // En container agenten inte har något påslag i alls.
    $utanfor = Container::factory()->for($agent->account, 'account')->create();
    $annatItem = Item::factory()->create(['container_id' => $utanfor->id, 'name' => 'Annan']);
    $annatFalt = ItemField::factory()->for($utanfor, 'container')->create([
        'label' => 'Annat',
        'type' => 'series',
    ]);

    expect(mcpFel(serieVerktygSkriv($token, $annatItem, $annatFalt, ['value' => 1]))['code'])
        ->toBe('resource.not_found');
    expect(mcpFel(serieVerktygLista($token, $annatItem, $annatFalt))['code'])
        ->toBe('resource.not_found');
});

// ─── series_list ────────────────────────────────────────────────────────────

it('listar värdena i tidsordning och respekterar from och to', function () {
    [, $token, , , $item, $field] = serieVerktygMiljo();

    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301, 'note' => 'Morgon']));
    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T12:00:00Z', 'value' => 1305]));
    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T17:30:00Z', 'value' => 1309, 'note' => 'Kväll']));

    $lista = mcpResultat(serieVerktygLista($token, $item, $field));

    expect(collect($lista['points'])->pluck('value')->all())
        ->toBe(['1301.000000', '1305.000000', '1309.000000'])
        ->and($lista['points'][0]['note'])->toBe('Morgon')
        ->and($lista['points'][0]['ulid'])->toBeString()
        ->and($lista['points'][0]['at'])->toBe('2026-09-30T08:00:00Z')
        ->and($lista['next_cursor'])->toBeNull();

    $filtrerad = mcpResultat(serieVerktygLista($token, $item, $field, [
        'from' => '2026-09-30T10:00:00Z',
        'to' => '2026-09-30T13:00:00Z',
    ]));

    expect(collect($filtrerad['points'])->pluck('value')->all())->toBe(['1305.000000']);
});

it('låter items_get visa seriens senaste värde som at och value', function () {
    [, $token, , , $item, $field] = serieVerktygMiljo();

    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T08:00:00Z', 'value' => 1301]));
    mcpResultat(serieVerktygSkriv($token, $item, $field, ['at' => '2026-09-30T17:30:00Z', 'value' => 1309]));

    $svar = mcpResultat(mcpVerktyg($token, 'items_get', ['item' => $item->ulid]));

    $serie = collect($svar['fields'])->firstWhere('id', $field->ulid);

    expect($serie['type'])->toBe('series')
        ->and($serie['value'])->toBe([
            'at' => '2026-09-30T17:30:00Z',
            'value' => '1309.000000',
        ]);
});

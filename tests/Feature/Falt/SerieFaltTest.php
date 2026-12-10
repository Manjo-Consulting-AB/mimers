<?php

use App\Actions\Container\CreateContainer;
use App\Actions\Trash\PurgeContainer;
use App\Actions\Trash\PurgeContent;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\ItemFieldPoint;
use App\Models\ItemFieldValue;
use App\Models\ItemVersion;
use App\Models\User;
use App\Support\Export\ContainerExportBuilder;
use App\Support\Usage\CountedRows;
use App\Support\Usage\MetadataSize;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use function Pest\Laravel\deleteJson;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travelTo;

/*
 * Issue 618 · Seriefältet i databasen, REST och exporterna, se
 * [[ADR-0115 Seriefält]] § 4–10 och issue 618.
 *
 * API-ytan prövas mot samma rutter som webben och agenten använder;
 * filter/sortering i tests/Feature/Falt/FaltFilterTest.php läser samma
 * speglade rad.
 *
 * Hjälparna har prefixet `serieFalt` — Pest lägger alla testfiler i samma
 * namnrymd, så namnen får inte krocka med faltVarden* eller faltFilter*.
 */

/**
 * Ett konto med en ägare (token) och en container.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container}
 */
function serieFaltKontext(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    // Kontots förval är Europe/Stockholm; här står användaren på UTC så att
    // tidszonsprovet nedan blir det enda som prövar omräkningen.
    $user->forceFill(['timezone' => 'UTC'])->save();
    $container = Container::factory()->for($account, 'account')->create();

    return [$account, $user, $headers, $container];
}

/**
 * Ett seriefält i containern, eller itemets eget när $item ges.
 */
function serieFaltFalt(Container $container, string $label = 'Engine hours', ?Item $item = null, int $position = 1): ItemField
{
    return ItemField::factory()->for($container, 'container')->create([
        'label' => $label,
        'type' => 'series',
        'item_id' => $item?->id,
        'position' => $position,
    ]);
}

function serieFaltItem(Container $container, string $namn = 'Motorn'): Item
{
    return Item::factory()->for($container, 'container')->create(['name' => $namn]);
}

/**
 * POST …/points.
 *
 * @param  array<string, mixed>  $body
 */
function serieFaltSkriv(Container $container, Item $item, ItemField $field, array $body, array $headers)
{
    return postJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points",
        $body,
        $headers,
    );
}

/**
 * GET …/points.
 *
 * @param  array<string, mixed>  $query
 */
function serieFaltLista(Container $container, Item $item, ItemField $field, array $query, array $headers)
{
    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points";

    return getJson($query === [] ? $url : $url.'?'.http_build_query($query), $headers);
}

/**
 * En container, ett item och ett seriefält med ett värde, skapade genom
 * actionen och REST precis som i produktionen — så att `usage_counter`
 * bokför raderna och gallringsproven kan jämföra den med CountedRows.
 *
 * @return array{0: Account, 1: Container, 2: Item, 3: ItemField}
 */
function serieFaltGallringsmiljo(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = app(CreateContainer::class)->handle($user, $account, 'Båten', 'boat', 'abc');

    $itemSvar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'Motorn',
        'account' => $account->ulid,
    ], $headers)->assertCreated();
    $item = Item::query()->where('ulid', $itemSvar->json('data.ulid'))->firstOrFail();

    $fältSvar = postJson("/api/containers/{$container->ulid}/fields", [
        'label' => 'Engine hours',
        'type' => 'series',
    ], $headers)->assertCreated();
    $field = ItemField::query()->where('ulid', $fältSvar->json('data.ulid'))->firstOrFail();

    serieFaltSkriv($container, $item, $field, [
        'at' => '2026-09-30T08:00',
        'value' => 1301,
        'note' => 'Oljebyte',
    ], $headers)->assertCreated();

    return [$account, $container, $item, $field];
}

// ─── Migrationen och typen ────────────────────────────────────────────────

it('migrerar item_field_point fram och tillbaka på sqlite', function () {
    $sokvag = database_path('migrations/2026_12_04_010000_create_item_field_point_table.php');
    $migration = require $sokvag;

    expect(Schema::hasTable('item_field_point'))->toBeTrue();

    $migration->down();
    expect(Schema::hasTable('item_field_point'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('item_field_point'))->toBeTrue();

    // På mysql bär CHECK-villkoret den nya typen; sqlite saknar CHECK och
    // hoppar över det, samma drivrutinsgrening som boolean-migrationen. Här
    // bevisas att filen faktiskt lägger in `series` i listan.
    expect(File::get($sokvag))->toContain("CHECK (type IN ('text', 'number', 'date', 'boolean', 'series'))");
});

it('avvisar en okänd typ i CHECK-villkoret men släpper igenom series på mysql', function () {
    [$account, , , $container] = serieFaltKontext();

    $rad = fn (string $typ): array => [
        'ulid' => (string) Str::ulid(),
        'container_id' => $container->id,
        'item_id' => null,
        'label' => 'Fält '.$typ,
        'type' => $typ,
        'position' => 1,
        'billed_account_id' => $account->id,
        'created_at' => now(),
        'updated_at' => now(),
    ];

    expect(fn () => DB::table('item_field')->insert($rad('unknown')))
        ->toThrow(QueryException::class);

    DB::table('item_field')->insert($rad('series'));

    expect(DB::table('item_field')->where('type', 'series')->exists())->toBeTrue();
})->skip(fn () => DB::getDriverName() !== 'mysql', 'CHECK-villkoret läggs bara på mysql.');

it('skapar ett seriefält på containern, på itemet och i en mall', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);

    postJson("/api/containers/{$container->ulid}/fields", [
        'label' => 'Engine hours',
        'type' => 'series',
    ], $headers)->assertCreated()
        ->assertJsonPath('data.type', 'series');

    postJson("/api/containers/{$container->ulid}/items/{$item->ulid}/fields", [
        'label' => 'Fuel level',
        'type' => 'series',
    ], $headers)->assertCreated()
        ->assertJsonPath('data.type', 'series');

    $mall = postJson('/api/templates', [
        'container' => $container->ulid,
        'name' => 'Båtmall',
    ], $headers)->assertCreated();

    expect($mall->json('data.content.fields'))->toContain([
        'label' => 'Engine hours',
        'type' => 'series',
    ]);
});

// ─── Skrivningen ──────────────────────────────────────────────────────────

it('skriver ett värde och ersätter samma tidpunkt utan en andra rad', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $första = serieFaltSkriv($container, $item, $field, [
        'at' => '2026-09-30T08:00',
        'value' => 1301,
    ], $headers);

    $första->assertCreated()
        ->assertJsonPath('data.at', '2026-09-30T08:00:00Z')
        ->assertJsonPath('data.value', '1301.000000');

    $andra = serieFaltSkriv($container, $item, $field, [
        'at' => '2026-09-30T08:00',
        'value' => 1302,
    ], $headers);

    $andra->assertOk()
        ->assertJsonPath('data.id', $första->json('data.id'))
        ->assertJsonPath('data.value', '1302.000000');

    expect(ItemFieldPoint::query()->count())->toBe(1)
        ->and(ItemFieldPoint::query()->firstOrFail()->value)->toBe('1302.000000')
        ->and(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->firstOrFail()->value_number)
        ->toBe('1302.000000');
});

it('listar i tidsordning och låter senaste tidpunkten vinna över senaste skrivningen', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 1309], $headers)->assertCreated();

    $lista = serieFaltLista($container, $item, $field, [], $headers)->assertOk();
    expect(collect($lista->json('data'))->pluck('value')->all())->toBe(['1301.000000', '1309.000000']);

    $serie = collect(getJson("/api/containers/{$container->ulid}/items/{$item->ulid}", $headers)
        ->json('data.fields'))->firstWhere('id', $field->ulid);

    expect($serie['value'])->toBe([
        'at' => '2026-09-30T17:30:00Z',
        'value' => '1309.000000',
    ]);

    // 08:00-värdet skrivs efter 17:30-värdet — senaste värdet är ändå 1309.
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1302], $headers)->assertOk();

    $serie = collect(getJson("/api/containers/{$container->ulid}/items/{$item->ulid}", $headers)
        ->json('data.fields'))->firstWhere('id', $field->ulid);

    expect($serie['value']['value'])->toBe('1309.000000');
});

it('tolkar tidpunkten i användarens tidszon', function () {
    [, $user, $headers, $container] = serieFaltKontext();
    $user->forceFill(['timezone' => 'Europe/Stockholm'])->save();

    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    // Bara ett datum: dagens början i Stockholm = 22:00 UTC dagen före.
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30', 'value' => 1301], $headers)
        ->assertCreated()
        ->assertJsonPath('data.at', '2026-09-29T22:00:00Z');

    // Utan tidszon tolkas 08:00 i Stockholm som 06:00 UTC.
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1309], $headers)
        ->assertCreated()
        ->assertJsonPath('data.at', '2026-09-30T06:00:00Z');

    // Utelämnad tidpunkt blir nu.
    travelTo('2026-09-30 12:00:00');
    serieFaltSkriv($container, $item, $field, ['value' => 1311], $headers)
        ->assertCreated()
        ->assertJsonPath('data.at', '2026-09-30T12:00:00Z');

    $värden = collect(serieFaltLista($container, $item, $field, [], $headers)->json('data'))
        ->pluck('at')
        ->all();

    expect($värden)->toBe([
        '2026-09-29T22:00:00Z',
        '2026-09-30T06:00:00Z',
        '2026-09-30T12:00:00Z',
    ]);

    // Datumet ligger före mätningen 08:00 samma dag.
    expect($värden[0])->toBe('2026-09-29T22:00:00Z');
});

it('avvisar en tidpunkt som recorded_at inte rymmer', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    // MariaDBs TIMESTAMP går från 1970-01-01 00:00:01 till 2038-01-19
    // 03:14:07 UTC. sqlite märker inget, så gränsen prövas i valideringen.
    foreach (['1965-05-01', '0026-09-30', '2040-01-01'] as $at) {
        $svar = serieFaltSkriv($container, $item, $field, ['at' => $at, 'value' => 1], $headers);

        $svar->assertStatus(422);
        expect($svar->json('error.code'))->toBe('validation.failed')
            ->and($svar->json('error.data.fields.at.0.code'))->toBe('validation.field_point_time_in_range');
    }

    // Framtiden inom intervallet godtas — en mätning kan rapporteras i förväg.
    serieFaltSkriv($container, $item, $field, ['at' => '2037-12-31T23:59:59', 'value' => 2], $headers)->assertCreated();

    $punkt = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 3], $headers)->assertCreated();

    $krock = patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        ['at' => '2040-01-01'],
        $headers,
    );

    $krock->assertStatus(422);
    expect($krock->json('error.code'))->toBe('validation.failed')
        ->and($krock->json('error.data.fields.at.0.code'))->toBe('validation.field_point_time_in_range');
});

it('tar bort ett värde och speglar nästa senaste, och tar bort raden när serien blir tom', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $tidig = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();
    $sen = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 1309], $headers)->assertCreated();

    deleteJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$sen->json('data.id')}",
        [],
        $headers,
    )->assertNoContent();

    expect(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->firstOrFail()->value_number)
        ->toBe('1301.000000');

    deleteJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$tidig->json('data.id')}",
        [],
        $headers,
    )->assertNoContent();

    expect(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->exists())->toBeFalse()
        ->and(ItemFieldPoint::query()->count())->toBe(0);
});

it('avvisar en flytt till en tidpunkt som redan finns och ett värde från en annan serie', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();
    $sen = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 1309], $headers)->assertCreated();

    $krock = patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$sen->json('data.id')}",
        ['at' => '2026-09-30T08:00'],
        $headers,
    );

    $krock->assertStatus(422);
    expect($krock->json('error.code'))->toBe('field.point_time_taken');

    // Ett värde från en annan serie löses inte upp under det här fältet.
    $annat = serieFaltItem($container, 'Pumpen');
    $annatVärde = serieFaltSkriv($container, $annat, $field, ['at' => '2026-09-30T08:00', 'value' => 7], $headers)->assertCreated();

    patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$annatVärde->json('data.id')}",
        ['value' => 8],
        $headers,
    )->assertNotFound();
});

it('ändrar värde, anteckning och tidpunkt med en lyckad PATCH', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $punkt = serieFaltSkriv($container, $item, $field, [
        'at' => '2026-09-30T08:00',
        'value' => 1301,
        'note' => 'Före',
    ], $headers)->assertCreated();

    $svar = patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        ['value' => 1302, 'at' => '2026-09-30T09:15', 'note' => 'Efter'],
        $headers,
    )->assertOk();

    $svar->assertJsonPath('data.id', $punkt->json('data.id'))
        ->assertJsonPath('data.value', '1302.000000')
        ->assertJsonPath('data.at', '2026-09-30T09:15:00Z')
        ->assertJsonPath('data.note', 'Efter');

    $rad = ItemFieldPoint::query()->firstOrFail();
    expect($rad->value)->toBe('1302.000000')
        ->and($rad->note)->toBe('Efter')
        ->and($rad->recorded_at->utc()->format('Y-m-d\TH:i:s\Z'))->toBe('2026-09-30T09:15:00Z')
        ->and(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->firstOrFail()->value_number)
        ->toBe('1302.000000');

    // Loggen bär det som skrevs över, inte bara det nya värdet (§ 8).
    $uppdaterad = AuditLog::query()->where('action', AuditLog::ACTION_FIELD_POINT_UPDATED)->firstOrFail();
    expect($uppdaterad->meta['previous_at'])->toBe('2026-09-30T08:00:00Z')
        ->and($uppdaterad->meta['previous_value'])->toBe('1301.000000')
        ->and($uppdaterad->meta['at'])->toBe('2026-09-30T09:15:00Z')
        ->and($uppdaterad->meta['value'])->toBe('1302.000000');
});

it('räknar om speglingen när en flytt byter vilket värde som är senast', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $tidig = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 1309], $headers)->assertCreated();

    // 08:00-värdet flyttas förbi 17:30 och blir seriens senaste.
    patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$tidig->json('data.id')}",
        ['at' => '2026-09-30T18:00'],
        $headers,
    )->assertOk();

    expect(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->firstOrFail()->value_number)
        ->toBe('1301.000000');
});

it('läser, ändrar och tar bort serien på itemets eget fält', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container, 'Fuel level', $item);

    $punkt = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    serieFaltLista($container, $item, $field, [], $headers)
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.value', '1301.000000');

    patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        ['value' => 1302],
        $headers,
    )->assertOk()->assertJsonPath('data.value', '1302.000000');

    deleteJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        [],
        $headers,
    )->assertNoContent();
});

it('avvisar ett seriefält i fields med field.series_points_only', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $response = patchJson("/api/containers/{$container->ulid}/items/{$item->ulid}", [
        'fields' => [['field' => $field->ulid, 'value' => 1301]],
    ], $headers);

    $response->assertStatus(422);
    expect($response->json('error.code'))->toBe('field.series_points_only')
        ->and(ItemFieldPoint::query()->count())->toBe(0)
        ->and(ItemFieldValue::query()->count())->toBe(0);
});

// ─── Webbformuläret ───────────────────────────────────────────────────────

/*
 * Issue 618 · [[ADR-0115 Seriefält]] § 11: formuläret för itemet tar aldrig
 * emot seriens värden. Servern avvisar dem (provet ovan), så webbens klient
 * måste lämna serien utanför `fields` — annars går ett item i en container
 * med ett seriefält inte att spara, en regression som 618 själv orsakar.
 */
it('tar seriefälten ur webbformulärets fields innan de skickas', function () {
    $kod = File::get(resource_path('js/components/ItemForm.vue'));
    // Kommentarerna bort, så att bara koden räknas — samma tre slag som
    // GenomgangTest rensar.
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);

    expect($kod)->toContain("normalizeFields(props.fields).filter((field) => field.type !== 'series')");
});

it('sparar ett item i en container med seriefält när formuläret inte skickar serien', function () {
    [$account, , $headers, $container] = serieFaltKontext();
    $field = serieFaltFalt($container);
    $text = ItemField::factory()->for($container, 'container')->create([
        'label' => 'Color',
        'type' => 'text',
        'position' => 2,
    ]);

    // POST: formuläret skickar de andra fälten, aldrig serien.
    $svar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'Motorn',
        'account' => $account->ulid,
        'fields' => [['field' => $text->ulid, 'value' => 'Blå']],
    ], $headers)->assertCreated();

    $item = Item::query()->where('ulid', $svar->json('data.ulid'))->firstOrFail();

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    // PATCH utan seriefältet går igenom och lämnar serien orörd.
    patchJson("/api/containers/{$container->ulid}/items/{$item->ulid}", [
        'name' => 'Nytt namn',
        'fields' => [['field' => $text->ulid, 'value' => 'Röd']],
    ], $headers)->assertOk();

    expect(ItemFieldPoint::query()->count())->toBe(1)
        ->and(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->firstOrFail()->value_number)
        ->toBe('1301.000000');
});

it('avvisar ett värde för ett fält som inte är en serie eller inte gäller itemet', function () {
    [$account, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);

    $tal = ItemField::factory()->for($container, 'container')->create(['label' => 'Weight', 'type' => 'number']);
    serieFaltSkriv($container, $item, $tal, ['value' => 3], $headers)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'field.not_applicable');

    $annan = Container::factory()->for($account, 'account')->create();
    $främmande = serieFaltFalt($annan, 'Annan serie');

    serieFaltSkriv($container, $item, $främmande, ['value' => 3], $headers)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'field.not_applicable');

    // Ett annat items eget fält gäller inte det här itemet.
    $annatItem = serieFaltItem($container, 'Pumpen');
    $annatEget = serieFaltFalt($container, 'Fuel level', $annatItem);

    serieFaltSkriv($container, $item, $annatEget, ['value' => 3], $headers)
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'field.not_applicable');
});

it('avvisar ett tredje värde över gränsen men tillåter att en befintlig tidpunkt ersätts', function () {
    config(['fields.max_points_per_series' => 2]);

    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1], $headers)->assertCreated();
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T09:00', 'value' => 2], $headers)->assertCreated();

    $över = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T10:00', 'value' => 3], $headers);

    $över->assertStatus(422);
    expect($över->json('error.code'))->toBe('field.limit_reached')
        ->and($över->json('error.data.limit'))->toBe(2)
        ->and($över->json('error.data.value'))->toBe(2);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 4], $headers)->assertOk();
});

it('låter en läsare lista men inte skriva', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $punkt = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    // En annan användare med nivå `read` på containern. Att sätta ägarkontot
    // till read_only prövar kontospärren (regel 4), inte en läsare.
    $läsare = User::factory()->create();
    beviljaAccess($container, $läsare, 'read', 'member');
    $läsarToken = $läsare->createToken('api')->plainTextToken;

    $url = "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points";

    medToken($läsarToken)->getJson($url)->assertOk();

    medToken($läsarToken)->postJson($url, ['value' => 1302])->assertForbidden();

    medToken($läsarToken)
        ->patchJson("{$url}/{$punkt->json('data.id')}", ['value' => 1302])
        ->assertForbidden();

    medToken($läsarToken)
        ->deleteJson("{$url}/{$punkt->json('data.id')}")
        ->assertForbidden();
});

// ─── Listan, filtret och utdata ───────────────────────────────────────────

it('respekterar from och to och ger meta.next_cursor över 1 000 värden', function () {
    [$account, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $rader = [];
    $start = strtotime('2026-01-01 00:00:00 UTC');

    for ($i = 0; $i < 1001; $i++) {
        $tid = gmdate('Y-m-d H:i:s', $start + $i);
        $rader[] = [
            'ulid' => (string) Str::ulid(),
            'item_id' => $item->id,
            'item_field_id' => $field->id,
            'recorded_at' => $tid,
            'value' => $i.'.000000',
            'note' => null,
            'billed_account_id' => $account->id,
            'created_at' => $tid,
            'updated_at' => $tid,
        ];
    }

    foreach (array_chunk($rader, 500) as $bit) {
        DB::table('item_field_point')->insert($bit);
    }

    $första = serieFaltLista($container, $item, $field, [], $headers)->assertOk();
    expect($första->json('data'))->toHaveCount(1000)
        ->and($första->json('meta.next_cursor'))->toBeString()
        ->and($första->json('data.0.at'))->toBe('2026-01-01T00:00:00Z');

    $andra = serieFaltLista($container, $item, $field, ['cursor' => $första->json('meta.next_cursor')], $headers)->assertOk();
    expect($andra->json('data'))->toHaveCount(1)
        ->and($andra->json('meta.next_cursor'))->toBeNull();

    $intervall = serieFaltLista($container, $item, $field, [
        'from' => '2026-01-01T00:00:10Z',
        'to' => '2026-01-01T00:00:20Z',
    ], $headers)->assertOk();

    expect($intervall->json('data'))->toHaveCount(11);
});

it('ger {at, value} i ItemResource och containerexporten och null utan värden', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $tom = serieFaltItem($container, 'Utan värden');
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301, 'note' => 'Före start'], $headers)->assertCreated();
    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 1309], $headers)->assertCreated();

    $serie = collect(getJson("/api/containers/{$container->ulid}/items/{$item->ulid}", $headers)->json('data.fields'))
        ->firstWhere('id', $field->ulid);

    expect($serie['value'])->toBe(['at' => '2026-09-30T17:30:00Z', 'value' => '1309.000000']);

    $utan = collect(getJson("/api/containers/{$container->ulid}/items/{$tom->ulid}", $headers)->json('data.fields'))
        ->firstWhere('id', $field->ulid);

    expect($utan['value'])->toBeNull();

    // Exportens fältrad bär det senaste värdet OCH hela serien i tidsordning.
    $container->load('fields');
    $item->load(['fieldValues', 'fieldPoints', 'ownFields']);

    $post = collect(app(ContainerExportBuilder::class)->fieldEntries($item, $container))->firstWhere('label', 'Engine hours');

    expect($post['value'])->toBe(['at' => '2026-09-30T17:30:00Z', 'value' => '1309.000000'])
        ->and(collect($post['points'])->pluck('value')->all())->toBe(['1301.000000', '1309.000000'])
        ->and(collect($post['points'])->pluck('at')->all())->toBe(['2026-09-30T08:00:00Z', '2026-09-30T17:30:00Z'])
        // Anteckningen följer med per värde, null när den saknas.
        ->and(collect($post['points'])->pluck('note')->all())->toBe(['Före start', null]);

    $tom->load(['fieldValues', 'fieldPoints', 'ownFields']);
    $tomPost = collect(app(ContainerExportBuilder::class)->fieldEntries($tom, $container))->firstWhere('label', 'Engine hours');

    expect($tomPost['value'])->toBeNull()
        ->and($tomPost['points'])->toBe([]);
});

it('filtrerar och sorterar på seriens senaste värde', function () {
    [, , $headers, $container] = serieFaltKontext();
    $field = serieFaltFalt($container);

    $a = serieFaltItem($container, 'Alfa');
    $b = serieFaltItem($container, 'Beta');
    $c = serieFaltItem($container, 'Gamma');
    $tom = serieFaltItem($container, 'Delta');

    // Alfa hade 100 tidigare men slutar på 2, så ett filter på min=10 får
    // inte se det gamla värdet. De senaste värdena är 2, 50 och 5 — en
    // ordning som går emot namnordningen i BÅDA riktningarna, så ett prov
    // som bara faller tillbaka på namnet fälls. Delta har inga värden och
    // ska ligga sist oavsett riktning.
    serieFaltSkriv($container, $a, $field, ['at' => '2026-09-01T08:00', 'value' => 100], $headers)->assertCreated();
    serieFaltSkriv($container, $a, $field, ['at' => '2026-09-02T08:00', 'value' => 2], $headers)->assertCreated();
    serieFaltSkriv($container, $b, $field, ['at' => '2026-09-02T08:00', 'value' => 50], $headers)->assertCreated();
    serieFaltSkriv($container, $c, $field, ['at' => '2026-09-02T08:00', 'value' => 5], $headers)->assertCreated();

    $url = "/api/containers/{$container->ulid}/items?field[{$field->ulid}][min]=10";
    $filtrerat = getJson($url, $headers)->assertOk();

    expect(collect($filtrerat->json('data'))->pluck('name')->all())->toBe(['Beta']);

    $asc = getJson(
        "/api/containers/{$container->ulid}/items?sort={$field->ulid}&direction=asc",
        $headers,
    )->assertOk();
    $desc = getJson(
        "/api/containers/{$container->ulid}/items?sort={$field->ulid}&direction=desc",
        $headers,
    )->assertOk();

    // asc: 2, 5, 50 — desc: 50, 5, 2. Delta sist i båda.
    expect(collect($asc->json('data'))->pluck('name')->all())->toBe(['Alfa', 'Gamma', 'Beta', 'Delta'])
        ->and(collect($desc->json('data'))->pluck('name')->all())->toBe(['Beta', 'Gamma', 'Alfa', 'Delta']);
});

it('hämtar serierna för en lista utan en fråga per item', function () {
    [$account, , $headers, $container] = serieFaltKontext();
    $field = serieFaltFalt($container);

    $skriv = function (Item $item) use ($account, $field): void {
        $punkt = new ItemFieldPoint;
        $punkt->item_id = $item->id;
        $punkt->item_field_id = $field->id;
        $punkt->recorded_at = Carbon::parse('2026-09-30 08:00:00');
        $punkt->value = '1.000000';
        $punkt->billed_account_id = $account->id;
        $punkt->save();
    };

    $skriv(serieFaltItem($container, 'Item 1'));
    $url = "/api/containers/{$container->ulid}/items";

    // Värm Sanctum-guarden innan mätningen börjar.
    getJson($url, $headers)->assertOk();

    $mät = function () use ($url, $headers): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        getJson($url, $headers)->assertOk();
        $antal = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $antal;
    };

    $medEtt = $mät();

    // Fler items med egna värden. En lat läsning per item hade gett fler
    // frågor; ett fast antal är detsamma oavsett hur många rader som listas.
    foreach (range(2, 15) as $i) {
        $skriv(serieFaltItem($container, "Item {$i}"));
    }

    expect($mät())->toBe($medEtt);
});

it('låser typen när serien har värden', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['value' => 1301], $headers)->assertCreated();

    $response = patchJson("/api/containers/{$container->ulid}/fields/{$field->ulid}", [
        'type' => 'number',
    ], $headers);

    $response->assertStatus(422);
    expect($response->json('error.code'))->toBe('field.type_locked');
});

// ─── Versionerna, loggen, kvoten och exporterna ───────────────────────────

it('skapar ingen version vid en skrivning och lämnar speglingen orörd vid en återställning', function () {
    [$account, , $headers, $container] = serieFaltKontext();

    $itemSvar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'Motorn',
        'account' => $account->ulid,
    ], $headers)->assertCreated();

    $item = Item::query()->where('ulid', $itemSvar->json('data.ulid'))->firstOrFail();
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    expect(ItemVersion::query()->where('item_id', $item->id)->count())->toBe(0);

    // En namnändring skapar en version av läget före — serien bärs inte.
    patchJson("/api/containers/{$container->ulid}/items/{$item->ulid}", ['name' => 'Nytt namn'], $headers)->assertOk();

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T17:30', 'value' => 2000], $headers)->assertCreated();

    $version = ItemVersion::query()->where('item_id', $item->id)->firstOrFail();

    expect($version->field_values)->not->toHaveKey((string) $field->id);

    postJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/versions/{$version->ulid}/restore",
        [],
        $headers,
    )->assertOk();

    expect(ItemFieldValue::query()->where('item_id', $item->id)->where('item_field_id', $field->id)->firstOrFail()->value_number)
        ->toBe('2000.000000')
        ->and(ItemFieldPoint::query()->count())->toBe(2);
});

it('tar inte med ett seriefält i papperskorgen i versionen', function () {
    [$account, , $headers, $container] = serieFaltKontext();

    $itemSvar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'Motorn',
        'account' => $account->ulid,
    ], $headers)->assertCreated();

    $item = Item::query()->where('ulid', $itemSvar->json('data.ulid'))->firstOrFail();
    $field = serieFaltFalt($container);

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    $field->delete();

    patchJson("/api/containers/{$container->ulid}/items/{$item->ulid}", ['name' => 'Nytt namn'], $headers)->assertOk();

    $version = ItemVersion::query()->where('item_id', $item->id)->firstOrFail();

    expect($version->field_values ?? [])->not->toHaveKey((string) $field->id);
});

it('loggar recorded, updated och deleted med tidpunkt, värde och tidigare värde', function () {
    [, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $punkt = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    $recorded = AuditLog::query()->where('action', AuditLog::ACTION_FIELD_POINT_RECORDED)->firstOrFail();
    expect($recorded->meta['field'])->toBe($field->ulid)
        ->and($recorded->meta['label'])->toBe('Engine hours')
        ->and($recorded->meta['at'])->toBe('2026-09-30T08:00:00Z')
        ->and($recorded->meta['value'])->toBe('1301.000000')
        ->and($recorded->meta['previous_value'])->toBeNull();

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1302], $headers)->assertOk();

    $updated = AuditLog::query()->where('action', AuditLog::ACTION_FIELD_POINT_UPDATED)->firstOrFail();
    expect($updated->meta['value'])->toBe('1302.000000')
        ->and($updated->meta['previous_value'])->toBe('1301.000000');

    deleteJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        [],
        $headers,
    )->assertNoContent();

    $deleted = AuditLog::query()->where('action', AuditLog::ACTION_FIELD_POINT_DELETED)->firstOrFail();
    expect($deleted->meta['value'])->toBe('1302.000000')
        ->and($deleted->meta['at'])->toBe('2026-09-30T08:00:00Z');
});

it('räknar seriens note i metadata_bytes och minskar när värdet tas bort', function () {
    // Containern skapas genom actionen, så att räknaren och avstämningen ser
    // samma rader — fabrikerna rör aldrig usage_counter.
    [$account, $user, $headers] = kontoMedMedlem();
    $container = app(CreateContainer::class)->handle($user, $account, 'Båten', 'boat', 'abc');

    $itemSvar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'Motorn',
        'account' => $account->ulid,
    ], $headers)->assertCreated();

    $item = Item::query()->where('ulid', $itemSvar->json('data.ulid'))->firstOrFail();

    $fältSvar = postJson("/api/containers/{$container->ulid}/fields", [
        'label' => 'Engine hours',
        'type' => 'series',
    ], $headers)->assertCreated();

    $field = ItemField::query()->where('ulid', $fältSvar->json('data.ulid'))->firstOrFail();

    $före = (int) DB::table('usage_counter')->where('account_id', $account->id)->value('metadata_bytes');

    $punkt = serieFaltSkriv($container, $item, $field, [
        'at' => '2026-09-30T08:00',
        'value' => 1301,
        'note' => 'Oljebyte',
    ], $headers)->assertCreated();

    $med = (int) DB::table('usage_counter')->where('account_id', $account->id)->value('metadata_bytes');

    expect($med)->toBeGreaterThan($före)
        ->and($med)->toBe(CountedRows::bytesPerAccount()[$account->id] ?? 0)
        ->and(MetadataSize::of(ItemFieldPoint::query()->firstOrFail()))->toBeGreaterThan(MetadataSize::ROW_OVERHEAD_BYTES);

    deleteJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        [],
        $headers,
    )->assertNoContent();

    $efter = (int) DB::table('usage_counter')->where('account_id', $account->id)->value('metadata_bytes');

    expect($efter)->toBe($före)
        ->and($efter)->toBe(CountedRows::bytesPerAccount()[$account->id] ?? 0);
});

it('gallrar itemets serievärden och håller kvoteräknaren i takt', function () {
    [$account, , $item, $field] = serieFaltGallringsmiljo();

    app(PurgeContent::class)->item($item);

    expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeFalse()
        ->and(DB::table('item_field_point')->where('item_id', $item->id)->exists())->toBeFalse()
        // Containerns definition lever vidare; bara itemets värde är borta.
        ->and(ItemField::query()->whereKey($field->id)->exists())->toBeTrue()
        ->and((int) DB::table('usage_counter')->where('account_id', $account->id)->value('metadata_bytes'))
        ->toBe(CountedRows::bytesPerAccount()[$account->id] ?? 0);
});

it('gallrar seriefältet med dess värden och håller kvoteräknaren i takt', function () {
    [$account, , , $field] = serieFaltGallringsmiljo();

    app(PurgeContent::class)->field($field);

    expect(ItemField::query()->whereKey($field->id)->exists())->toBeFalse()
        ->and(DB::table('item_field_point')->where('item_field_id', $field->id)->exists())->toBeFalse()
        ->and((int) DB::table('usage_counter')->where('account_id', $account->id)->value('metadata_bytes'))
        ->toBe(CountedRows::bytesPerAccount()[$account->id] ?? 0);
});

it('gallrar containerns serievärden och håller kvoteräknaren i takt', function () {
    [$account, $container, , $field] = serieFaltGallringsmiljo();

    app(PurgeContainer::class)->handle($container);

    expect(Container::withTrashed()->whereKey($container->id)->exists())->toBeFalse()
        ->and(DB::table('item_field_point')->where('item_field_id', $field->id)->exists())->toBeFalse()
        ->and((int) DB::table('usage_counter')->where('account_id', $account->id)->value('metadata_bytes'))
        ->toBe(CountedRows::bytesPerAccount()[$account->id] ?? 0);
});

it('visar senaste värdet med datum och klockslag i exportens sidor', function () {
    $item = Item::factory()->create(['name' => 'Motorn']);

    $payload = [
        'exported_at' => '2026-10-01T00:00:00Z',
        'items' => [[
            'ulid' => $item->ulid,
            'name' => $item->name,
            'description' => null,
            'notes' => null,
            'fields' => [[
                'label' => 'Engine hours',
                'type' => 'series',
                'value' => ['at' => '2026-09-30T06:00:00Z', 'value' => '1301.000000'],
                'points' => [],
            ]],
            'icon' => null,
            'icon_color' => null,
            'category_ulid' => null,
            'tags' => [],
            'links' => [],
            'schedules' => [],
            'loans' => [],
            'attachments' => [],
            'versions' => [],
            'transactions' => [],
        ]],
        'tags' => [],
        'categories' => [],
        'events' => [],
    ];

    $html = view('export.index', [
        'payload' => $payload,
        'containerName' => 'Båten',
        'locale' => 'en',
        'timezone' => 'Europe/Stockholm',
    ])->render();

    // index.html formaterar seriens värde genom DecimalText (issue 2263), så
    // serverns sex decimaler syns inte; pärmens vy får redan formaterade data
    // av BinderBuilder och skriver dem som de kom.
    expect($html)->toContain('2026-09-30 08:00: 1301')
        ->and($html)->not->toContain('1301.000000');

    $binder = view('export.binder.item', [
        'item' => $item,
        'level' => 2,
        'sections' => [],
        'notesHtml' => null,
        'fields' => [[
            'label' => 'Engine hours',
            'type' => 'series',
            'value' => ['at' => '2026-09-30T06:00:00Z', 'value' => '1301.000000'],
            'points' => [],
        ]],
        'relations' => [],
        'history' => [],
        'costs' => null,
        'attachments' => [],
        'formatDate' => fn (string $iso): string => $iso,
        'timezone' => 'Europe/Stockholm',
    ])->render();

    expect($binder)->toContain('2026-09-30 08:00: 1301.000000');
});

it('skriver pärmens seriedatum i beställarens format', function () {
    $item = Item::factory()->create(['name' => 'Motorn']);

    $binder = view('export.binder.item', [
        'item' => $item,
        'level' => 2,
        'sections' => [],
        'notesHtml' => null,
        'fields' => [[
            'label' => 'Engine hours',
            'type' => 'series',
            'value' => ['at' => '2026-09-30T06:00:00Z', 'value' => '1301.000000'],
            'points' => [],
        ]],
        'relations' => [],
        'history' => [],
        'costs' => null,
        'attachments' => [],
        // 06:00 UTC är 08:00 i Stockholm. Datumdelen går genom beställarens
        // format (ADR-0114 § 9); klockslaget läggs till efter.
        'formatDate' => fn (string $datum): string => $datum === '2026-09-30' ? '30.09.2026' : $datum,
        'timezone' => 'Europe/Stockholm',
    ])->render();

    expect($binder)->toContain('30.09.2026 08:00: 1301.000000');
});

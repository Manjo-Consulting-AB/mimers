<?php

use App\Actions\Container\CreateContainer;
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
    [$account, , $headers, $container] = serieFaltKontext();
    $item = serieFaltItem($container);
    $field = serieFaltFalt($container);

    $punkt = serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();

    $account->forceFill(['status' => 'read_only'])->save();

    serieFaltLista($container, $item, $field, [], $headers)->assertOk();

    serieFaltSkriv($container, $item, $field, ['value' => 1302], $headers)->assertForbidden();

    patchJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        ['value' => 1302],
        $headers,
    )->assertForbidden();

    deleteJson(
        "/api/containers/{$container->ulid}/items/{$item->ulid}/fields/{$field->ulid}/points/{$punkt->json('data.id')}",
        [],
        $headers,
    )->assertForbidden();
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

    serieFaltSkriv($container, $item, $field, ['at' => '2026-09-30T08:00', 'value' => 1301], $headers)->assertCreated();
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
        ->and(collect($post['points'])->pluck('at')->all())->toBe(['2026-09-30T08:00:00Z', '2026-09-30T17:30:00Z']);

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

    // Alfa slutar på 5 men hade 100 tidigare; Beta slutar på 50.
    serieFaltSkriv($container, $a, $field, ['at' => '2026-09-01T08:00', 'value' => 100], $headers)->assertCreated();
    serieFaltSkriv($container, $a, $field, ['at' => '2026-09-02T08:00', 'value' => 5], $headers)->assertCreated();
    serieFaltSkriv($container, $b, $field, ['at' => '2026-09-01T08:00', 'value' => 1], $headers)->assertCreated();
    serieFaltSkriv($container, $b, $field, ['at' => '2026-09-02T08:00', 'value' => 50], $headers)->assertCreated();

    $url = "/api/containers/{$container->ulid}/items?field[{$field->ulid}][min]=10";
    $filtrerat = getJson($url, $headers)->assertOk();

    expect(collect($filtrerat->json('data'))->pluck('name')->all())->toBe(['Beta']);

    $sorterat = getJson(
        "/api/containers/{$container->ulid}/items?sort={$field->ulid}&direction=asc",
        $headers,
    )->assertOk();

    expect(collect($sorterat->json('data'))->pluck('name')->all())->toBe(['Alfa', 'Beta']);
});

it('hämtar serierna för en lista utan en fråga per item', function () {
    [$account, , $headers, $container] = serieFaltKontext();
    $field = serieFaltFalt($container);

    $items = collect(range(1, 8))->map(fn (int $i): Item => serieFaltItem($container, "Item {$i}"));

    foreach ($items as $item) {
        $punkt = new ItemFieldPoint;
        $punkt->item_id = $item->id;
        $punkt->item_field_id = $field->id;
        $punkt->recorded_at = Carbon::parse('2026-09-30 08:00:00');
        $punkt->value = '1.000000';
        $punkt->billed_account_id = $account->id;
        $punkt->save();
    }

    // Värm Sanctum-guarden innan mätningen börjar.
    getJson("/api/containers/{$container->ulid}/items", $headers)->assertOk();

    DB::enableQueryLog();
    getJson("/api/containers/{$container->ulid}/items", $headers)->assertOk();
    $frågor = count(DB::getQueryLog());
    DB::disableQueryLog();

    // Åtta items, samma fasta antal frågor — en lat läsning per item hade
    // gett minst åtta till.
    expect($frågor)->toBeLessThan(20);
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

    expect($html)->toContain('2026-09-30 08:00: 1301.000000');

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

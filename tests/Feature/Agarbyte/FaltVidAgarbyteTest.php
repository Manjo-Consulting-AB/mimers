<?php

use App\Actions\Trash\PurgeContent;
use App\Models\Account;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemField;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\Usage\CountedRows;
use App\Support\Usage\MetadataSize;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

use function Pest\Laravel\postJson;

/*
 * Issue 722 · Strukturen vid ägarbyte: säljarens nya container får en kopia av
 * originalets levande containerfält, och de behållna itemens fältdata följer
 * dem. Se [[ADR-0125 Det säljaren behåller vid ägarbyte]] § 1 och 2.
 */

/**
 * En säljare med en container och tre items, och en köpare.
 *
 * @return array{0: Account, 1: Container, 2: list<Item>, 3: Account, 4: array<string, string>}
 */
function faltbytesBas(): array
{
    [$säljarkonto, $säljarUser] = kontoMedMedlem();
    $container = Container::factory()->for($säljarkonto, 'account')->create(['name' => 'Vindil', 'kind' => 'boat']);
    UsageCounter::factory()->create(['account_id' => $säljarkonto->id, 'container_count' => 1]);

    [$köparkonto, , $köparHeaders] = kontoMedMedlem();
    UsageCounter::factory()->create(['account_id' => $köparkonto->id, 'container_count' => 0]);

    $items = [];

    foreach (range(1, 3) as $n) {
        $items[] = faltbytesItem($container, $säljarkonto, $säljarUser);
    }

    return [$säljarkonto, $container, $items, $köparkonto, $köparHeaders];
}

function faltbytesItem(Container $container, Account $konto, User $användare): Item
{
    return Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $användare->id,
        'created_by_account_id' => $konto->id,
    ]);
}

function faltbytesFalt(Container $container, string $rubrik, string $typ, int $position, ?Item $item = null): ItemField
{
    $fält = new ItemField(['label' => $rubrik, 'type' => $typ, 'position' => $position]);
    $fält->container_id = $container->id;
    $fält->item_id = $item?->id;
    $fält->billed_account_id = $container->account_id;
    $fält->save();

    return $fält;
}

function faltbytesVarde(Item $item, ItemField $fält, string $text): void
{
    DB::table('item_field_value')->insert([
        'item_id' => $item->id,
        'item_field_id' => $fält->id,
        'value_text' => $text,
        'billed_account_id' => $item->container->account_id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

function faltbytesPunkt(Item $item, ItemField $fält, string $tidpunkt, int $värde): void
{
    DB::table('item_field_point')->insert([
        'ulid' => (string) Str::ulid(),
        'item_id' => $item->id,
        'item_field_id' => $fält->id,
        'recorded_at' => $tidpunkt,
        'value' => $värde,
        'note' => "avläst {$värde}",
        'billed_account_id' => $item->container->account_id,
        'created_at' => now(),
        'updated_at' => now(),
    ]);
}

/**
 * @param  list<string>  $excludedUlids
 * @param  array<string, string>  $köparHeaders
 */
function faltbytesAcceptera(Container $container, Account $köparkonto, array $köparHeaders, array $excludedUlids): void
{
    $överföring = skapaÄgarbyteRad($container, [
        'to_account_id' => $köparkonto->id,
        'to_email' => null,
        'excluded_item_ids' => $excludedUlids,
    ]);

    app('auth')->forgetGuards();
    postJson("/api/transfers/{$överföring->ulid}/accept", [], $köparHeaders)->assertOk();
}

/**
 * Containerns levande fält, i ordning.
 *
 * @return list<array{0: string, 1: string, 2: int}>
 */
function faltbytesDefinitioner(Container $container): array
{
    return ItemField::query()->where('container_id', $container->id)->whereNull('item_id')->orderBy('position')->get()
        ->map(fn (ItemField $f): array => [$f->label, $f->type, (int) $f->position])
        ->all();
}

/**
 * Itemets värden och seriepunkter, med fältets rubrik och container.
 *
 * @return list<array<int, mixed>>
 */
function faltbytesData(Item $item): array
{
    $värden = DB::table('item_field_value')
        ->join('item_field', 'item_field.id', '=', 'item_field_value.item_field_id')
        ->where('item_field_value.item_id', $item->id)
        ->orderBy('item_field.label')
        ->get(['item_field.label', 'item_field.container_id', 'item_field_value.value_text'])
        ->map(fn ($r): array => [$r->label, (int) $r->container_id, $r->value_text]);

    $punkter = DB::table('item_field_point')
        ->join('item_field', 'item_field.id', '=', 'item_field_point.item_field_id')
        ->where('item_field_point.item_id', $item->id)
        ->orderBy('item_field_point.recorded_at')
        ->get(['item_field.label', 'item_field.container_id', 'item_field_point.value', 'item_field_point.note'])
        ->map(fn ($r): array => [$r->label, (int) $r->container_id, (int) $r->value, $r->note]);

    return $värden->concat($punkter)->values()->all();
}

/**
 * Bränsle, olja och däck med data i item 1, 2 och 3.
 *
 * @param  list<Item>  $items
 * @return array{0: ItemField, 1: ItemField, 2: ItemField}
 */
function faltbytesExempel(Container $container, array $items): array
{
    $bränsle = faltbytesFalt($container, 'bränsle', 'text', 1);
    $olja = faltbytesFalt($container, 'olja', 'series', 2);
    $däck = faltbytesFalt($container, 'däck', 'text', 3);

    foreach ($items as $n => $item) {
        faltbytesVarde($item, $bränsle, "diesel {$n}");
        faltbytesPunkt($item, $olja, '2026-01-01 10:00:00', 10 + $n);
        faltbytesPunkt($item, $olja, '2026-02-01 10:00:00', 20 + $n);
    }

    return [$bränsle, $olja, $däck];
}

it('båda containrarna har alla fälten, och datan följer itemen', function () {
    [$säljarkonto, $container, $items, $köparkonto, $köparHeaders] = faltbytesBas();
    faltbytesExempel($container, $items);

    $fält = [['bränsle', 'text', 1], ['olja', 'series', 2], ['däck', 'text', 3]];
    $köparensRader = fn (): array => DB::table('item_field')->where('container_id', $container->id)->orderBy('id')->get()
        // Betalaren byts till köparen vid varje ägarbyte (ADR-0081 § 4).
        ->map(fn ($rad): array => collect((array) $rad)->except(['billed_account_id', 'updated_at'])->all())->all();
    $raderFörut = $köparensRader();
    $förut = array_map(faltbytesData(...), $items);

    faltbytesAcceptera($container, $köparkonto, $köparHeaders, [$items[0]->ulid]);

    $behållna = Container::query()->where('account_id', $säljarkonto->id)->sole();

    expect(faltbytesDefinitioner($behållna))->toBe($fält)
        ->and(faltbytesDefinitioner($container))->toBe($fält)
        ->and($köparensRader())->toBe($raderFörut);

    // Samma data som förut, nu mot kopiorna.
    $väntat = array_map(function (array $rad) use ($behållna): array {
        $rad[1] = $behållna->id;

        return $rad;
    }, $förut[0]);

    expect(faltbytesData($items[0]))->toBe($väntat)
        ->and(faltbytesData($items[1]))->toBe($förut[1])
        ->and(faltbytesData($items[2]))->toBe($förut[2]);
});

it('köparens ändringar i fälten efter accepten påverkar inte säljarens data', function () {
    [, $container, $items, $köparkonto, $köparHeaders] = faltbytesBas();
    [$bränsle, $olja] = faltbytesExempel($container, $items);

    faltbytesAcceptera($container, $köparkonto, $köparHeaders, [$items[0]->ulid]);

    $förut = faltbytesData($items[0]);

    $bränsle->fresh()->update(['label' => 'drivmedel']);
    $olja->fresh()->delete();
    app(PurgeContent::class)->field($olja->fresh() ?? ItemField::withTrashed()->findOrFail($olja->id));

    expect(faltbytesData($items[0]))->toBe($förut)->toHaveCount(3);
});

it('ett eget fält flyttar med sitt behållna item och finns inte kvar hos köparen', function () {
    [$säljarkonto, $container, $items, $köparkonto, $köparHeaders] = faltbytesBas();

    $eget = faltbytesFalt($container, 'mast', 'text', 1, $items[0]);
    faltbytesVarde($items[0], $eget, 'aluminium');
    $slängtEget = faltbytesFalt($container, 'gammal mast', 'text', 2, $items[0]);
    $slängtEget->delete();
    $köparens = faltbytesFalt($container, 'köl', 'text', 1, $items[1]);

    faltbytesAcceptera($container, $köparkonto, $köparHeaders, [$items[0]->ulid]);

    $behållna = Container::query()->where('account_id', $säljarkonto->id)->sole();

    expect($eget->fresh()->container_id)->toBe($behållna->id)
        ->and($eget->fresh()->item_id)->toBe($items[0]->id)
        ->and(faltbytesData($items[0]))->toBe([['mast', $behållna->id, 'aluminium']])
        ->and(ItemField::withTrashed()->findOrFail($slängtEget->id)->container_id)->toBe($behållna->id)
        ->and($köparens->fresh()->container_id)->toBe($container->id)
        ->and(ItemField::query()->where('container_id', $container->id)->pluck('id')->all())->toBe([$köparens->id])
        ->and(ItemField::query()->where('container_id', $behållna->id)->count())->toBe(1);
});

it('fält i papperskorgen kopieras inte och försvinner med sina värden', function () {
    [$säljarkonto, $container, $items, $köparkonto, $köparHeaders] = faltbytesBas();
    [, $olja] = faltbytesExempel($container, $items);
    $olja->delete();

    faltbytesAcceptera($container, $köparkonto, $köparHeaders, [$items[0]->ulid]);

    $behållna = Container::query()->where('account_id', $säljarkonto->id)->sole();

    expect(ItemField::withTrashed()->where('container_id', $behållna->id)->orderBy('position')->pluck('label')->all())
        ->toBe(['bränsle', 'däck'])
        ->and(ItemField::withTrashed()->whereKey($olja->id)->exists())->toBeFalse()
        ->and(DB::table('item_field_point')->count())->toBe(0);
});

it('kopiorna bokförs på säljaren, också när kvoten är full', function () {
    [$säljarkonto, $container, $items, $köparkonto, $köparHeaders] = faltbytesBas();
    faltbytesFalt($container, 'bränsle', 'text', 1);

    $full = 1_000_000_000_000;
    UsageCounter::query()->where('account_id', $säljarkonto->id)->update(['metadata_bytes' => $full]);

    faltbytesAcceptera($container, $köparkonto, $köparHeaders, [$items[0]->ulid]);

    $behållna = Container::query()->where('account_id', $säljarkonto->id)->sole();

    expect(ItemField::query()->where('container_id', $behållna->id)->sole()->billed_account_id)
        ->toBe($säljarkonto->id);

    // Fälten: originalet flyttar till köparen och kopian väger lika mycket.
    // Items som följer med köparen drar också med sig sin vikt.
    $flyttat = CountedRows::containerBytes($container->id)
        + DB::table('item')->where('container_id', $container->id)->where('billed_account_id', $köparkonto->id)
            ->get()->sum(fn ($rad): int => MetadataSize::ofAttributes('item', (array) $rad));

    expect((int) UsageCounter::query()->where('account_id', $säljarkonto->id)->value('metadata_bytes'))
        ->toBe($full - $flyttat);
});

it('antalet frågor växer inte med antalet fält, värden eller seriepunkter', function () {
    $antalFrågor = function (int $antal): int {
        [$säljarkonto, $container, $items, $köparkonto, $köparHeaders] = faltbytesBas();

        foreach (range(1, $antal) as $n) {
            $text = faltbytesFalt($container, "text {$n}", 'text', $n);
            faltbytesVarde($items[0], $text, "värde {$n}");
            $serie = faltbytesFalt($container, "serie {$n}", 'series', $antal + $n);
            faltbytesPunkt($items[0], $serie, '2026-01-01 10:00:00', $n);
            faltbytesFalt($container, "eget {$n}", 'text', $n, $items[0]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        faltbytesAcceptera($container, $köparkonto, $köparHeaders, [$items[0]->ulid]);
        $antalet = count(DB::getQueryLog());
        DB::disableQueryLog();

        $behållna = Container::query()->where('account_id', $säljarkonto->id)->sole();
        expect(ItemField::query()->where('container_id', $behållna->id)->count())->toBe($antal * 3)
            ->and(collect(faltbytesData($items[0]))->pluck(1)->unique()->all())->toBe([$behållna->id]);

        return $antalet;
    };

    expect($antalFrågor(8))->toBe($antalFrågor(2));
});

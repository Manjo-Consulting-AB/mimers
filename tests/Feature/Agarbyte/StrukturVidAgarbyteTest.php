<?php

use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\Item;
use App\Models\Tag;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\Usage\CountedRows;
use Illuminate\Support\Facades\DB;

use function Pest\Laravel\postJson;

/*
 * Issue 721 · Strukturen vid ägarbyte: säljarens nya container får en kopia av
 * originalets levande kategoriträd och taggar. Se [[ADR-0125 Det säljaren
 * behåller vid ägarbyte]] och App\Actions\OwnershipTransfer\CopyContainerStructure.
 */

/**
 * En säljare med en container och ett item hon tänker behålla, och en köpare.
 *
 * @return array{0: Account, 1: User, 2: Container, 3: Item, 4: Account, 5: array<string, string>}
 */
function strukturBas(): array
{
    [$säljarkonto, $säljarUser] = kontoMedMedlem();
    $container = Container::factory()->for($säljarkonto, 'account')->create(['name' => 'Vindil', 'kind' => 'boat']);
    UsageCounter::factory()->create(['account_id' => $säljarkonto->id, 'container_count' => 1]);

    [$köparkonto, , $köparHeaders] = kontoMedMedlem();
    UsageCounter::factory()->create(['account_id' => $köparkonto->id, 'container_count' => 0]);

    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $säljarUser->id,
        'created_by_account_id' => $säljarkonto->id,
    ]);

    return [$säljarkonto, $säljarUser, $container, $item, $köparkonto, $köparHeaders];
}

/**
 * @param  list<string>  $excludedUlids
 * @param  array<string, string>  $köparHeaders
 */
function strukturAcceptera(Container $container, Account $köparkonto, array $köparHeaders, array $excludedUlids): void
{
    $överföring = skapaÄgarbyteRad($container, [
        'to_account_id' => $köparkonto->id,
        'to_email' => null,
        'excluded_item_ids' => $excludedUlids,
    ]);

    postJson("/api/transfers/{$överföring->ulid}/accept", [], $köparHeaders)->assertOk();
}

function strukturKategori(Container $container, string $namn, int $position, ?Category $förälder = null): Category
{
    return Category::factory()->for($container, 'container')->create([
        'name' => $namn,
        'position' => $position,
        'parent_id' => $förälder?->id,
    ]);
}

/**
 * Containerns levande kategorier som namn => [förälderns namn, position].
 *
 * @return array<string, array{0: string|null, 1: int}>
 */
function strukturTrad(Container $container): array
{
    $kategorier = Category::query()->where('container_id', $container->id)->get();

    return $kategorier->mapWithKeys(fn (Category $k): array => [
        $k->name => [$kategorier->firstWhere('id', $k->parent_id)?->name, (int) $k->position],
    ])->sortKeys()->all();
}

it('säljarens nya container får en kopia av det levande kategoriträdet och taggarna, inte det i papperskorgen', function () {
    [$säljarkonto, , $container, $item, $köparkonto, $köparHeaders] = strukturBas();

    $motor = strukturKategori($container, 'Motor', 2);
    $drev = strukturKategori($container, 'Drev', 1, $motor);
    strukturKategori($container, 'Packning', 3, $drev);
    strukturKategori($container, 'Dokument', 1);

    $slangd = strukturKategori($container, 'Slängd', 3);
    $foraldralos = strukturKategori($container, 'Under slängd', 1, $slangd);
    strukturKategori($container, 'Längre ner', 1, $foraldralos);
    $slangd->delete();

    Tag::factory()->for($container, 'container')->create(['name' => 'viktigt', 'color' => '#ff0000']);
    Tag::factory()->for($container, 'container')->create(['name' => 'vinter', 'color' => null]);
    Tag::factory()->for($container, 'container')->create(['name' => 'gammal'])->delete();

    strukturAcceptera($container, $köparkonto, $köparHeaders, [$item->ulid]);

    $behallna = Container::query()->where('account_id', $säljarkonto->id)->sole();

    expect(strukturTrad($behallna))->toBe([
        'Dokument' => [null, 1],
        'Drev' => ['Motor', 1],
        'Motor' => [null, 2],
        'Packning' => ['Drev', 3],
    ]);

    expect(Tag::query()->where('container_id', $behallna->id)->orderBy('name')->pluck('color', 'name')->all())
        ->toBe(['viktigt' => '#ff0000', 'vinter' => null]);
});

it('ett behållet item vars kategori ligger i papperskorgen får ingen kategori', function () {
    [, , $container, $item, $köparkonto, $köparHeaders] = strukturBas();

    $slangd = strukturKategori($container, 'Slängd', 1);
    strukturKategori($container, 'Levande', 2);
    $item->forceFill(['category_id' => $slangd->id])->save();
    $slangd->delete();

    strukturAcceptera($container, $köparkonto, $köparHeaders, [$item->ulid]);

    expect($item->fresh()->category_id)->toBeNull();
});

it('köparens kategorier, taggar och items är oförändrade', function () {
    [$säljarkonto, $säljarUser, $container, $item, $köparkonto, $köparHeaders] = strukturBas();

    $kategori = strukturKategori($container, 'Motor', 1);
    $tagg = Tag::factory()->for($container, 'container')->create(['name' => 'service']);
    $följer = Item::factory()->for($container, 'container')->create([
        'category_id' => $kategori->id,
        'created_by_user_id' => $säljarUser->id,
        'created_by_account_id' => $säljarkonto->id,
    ]);
    $följer->tags()->attach($tagg->id);

    $rader = fn (string $tabell): array => DB::table($tabell)
        ->where('container_id', $container->id)
        ->orderBy('id')
        ->get(['id', 'ulid', 'name'])
        ->map(fn ($rad): array => (array) $rad)
        ->all();
    $förut = [$rader('category'), $rader('tag')];

    strukturAcceptera($container, $köparkonto, $köparHeaders, [$item->ulid]);

    expect([$rader('category'), $rader('tag')])->toBe($förut);
    expect($följer->fresh()->category_id)->toBe($kategori->id);
    expect($följer->tags()->pluck('tag.id')->all())->toBe([$tagg->id]);
});

it('kopiorna bokförs på säljaren, också när kvoten är full', function () {
    [$säljarkonto, , $container, $item, $köparkonto, $köparHeaders] = strukturBas();

    strukturKategori($container, 'Motor', 1);
    Tag::factory()->for($container, 'container')->create(['name' => 'service']);

    $full = 1_000_000_000_000;
    UsageCounter::query()->where('account_id', $säljarkonto->id)->update(['metadata_bytes' => $full]);

    strukturAcceptera($container, $köparkonto, $köparHeaders, [$item->ulid]);

    $behallna = Container::query()->where('account_id', $säljarkonto->id)->sole();

    foreach (['category', 'tag'] as $tabell) {
        expect((int) DB::table($tabell)->where('container_id', $behallna->id)->value('billed_account_id'))
            ->toBe($säljarkonto->id);
    }

    // Originalen och containerraden flyttar till köparen och dras från
    // säljaren; kopiorna väger lika mycket som originalen. Netto försvinner
    // alltså bara containerraden.
    expect((int) UsageCounter::query()->where('account_id', $säljarkonto->id)->value('metadata_bytes'))
        ->toBe($full - CountedRows::containerBytes($container->id));
});

it('utan undantagna items kopieras ingenting', function () {
    [, , $container, , $köparkonto, $köparHeaders] = strukturBas();

    strukturKategori($container, 'Motor', 1);
    Tag::factory()->for($container, 'container')->create(['name' => 'service']);

    strukturAcceptera($container, $köparkonto, $köparHeaders, []);

    expect(DB::table('category')->count())->toBe(1);
    expect(DB::table('tag')->count())->toBe(1);
});

it('antalet frågor växer inte med antalet taggar och kategorier på samma nivå', function () {
    $antalFragor = function (int $antal): int {
        [$säljarkonto, , $container, $item, $köparkonto, $köparHeaders] = strukturBas();

        $rot = strukturKategori($container, 'Rot', 0);

        foreach (range(1, $antal) as $n) {
            $barn = strukturKategori($container, "Barn {$n}", $n, $rot);
            $tagg = Tag::factory()->for($container, 'container')->create(['name' => "tagg {$n}"]);
            $item->tags()->attach($tagg->id);
        }

        $item->forceFill(['category_id' => $barn->id])->save();

        $överföring = skapaÄgarbyteRad($container, [
            'to_account_id' => $köparkonto->id,
            'to_email' => null,
            'excluded_item_ids' => [$item->ulid],
        ]);

        app('auth')->forgetGuards();
        DB::flushQueryLog();
        DB::enableQueryLog();
        postJson("/api/transfers/{$överföring->ulid}/accept", [], $köparHeaders)->assertOk();
        $antalet = count(DB::getQueryLog());
        DB::disableQueryLog();

        $behallna = Container::query()->where('account_id', $säljarkonto->id)->sole();
        expect(Category::query()->where('container_id', $behallna->id)->count())->toBe($antal + 1);
        expect(DB::table('item_tag')->where('item_id', $item->id)->count())->toBe($antal);

        return $antalet;
    };

    expect($antalFragor(12))->toBe($antalFragor(2));
});

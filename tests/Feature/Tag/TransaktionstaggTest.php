<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Tag;
use App\Models\User;
use App\Support\Usage\CountedRows;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2365 · M155 Taggar på transaktioner — kopplingen och skrivningarna,
 * se [[ADR-0124 Taggar på transaktioner]] och App\Actions\Transaction\
 * SyncTransactionTags. Gallringen ligger i tests/Feature/Trash/ och ägarbytet
 * i tests/Feature/Agarbyte/.
 *
 * Hjälparna har prefixet `tt` — Pest lägger alla testfiler i samma namnrymd.
 */

/**
 * Ett konto, en medlem med token, en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item}
 */
function ttMiljo(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $user, $headers, $container, $item];
}

function ttTagg(Container $container): Tag
{
    return Tag::factory()->for($container, 'container')->create();
}

/**
 * Kopplingarnas tagg-id:n, sorterade.
 *
 * @return list<int>
 */
function ttKopplingar(ItemTransaction $transaktion): array
{
    return DB::table('item_transaction_tag')
        ->where('item_transaction_id', $transaktion->getKey())
        ->pluck('tag_id')
        ->map(static fn ($id): int => (int) $id)
        ->sort()
        ->values()
        ->all();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function ttKropp(array $overrides = []): array
{
    return array_merge([
        'incurred_on' => '2026-04-12',
        'amount' => '1200,50',
        'currency' => 'EUR',
        'description' => 'Service',
    ], $overrides);
}

function ttUrl(Container $container, Item $item): string
{
    return "/api/containers/{$container->ulid}/items/{$item->ulid}";
}

it('migrationen skapar tabellen med två kaskadnycklar, ett unikt index, ett omvänt index och bara created_at', function () {
    $nycklar = collect(Schema::getForeignKeys('item_transaction_tag'));
    $transaktion = $nycklar->firstWhere('columns', ['item_transaction_id']);
    $tagg = $nycklar->firstWhere('columns', ['tag_id']);

    expect($transaktion)->not->toBeNull()
        ->and($transaktion['foreign_table'])->toBe('item_transaction')
        ->and($transaktion['on_delete'])->toBe('cascade')
        ->and($tagg)->not->toBeNull()
        ->and($tagg['foreign_table'])->toBe('tag')
        ->and($tagg['on_delete'])->toBe('cascade');

    $index = collect(Schema::getIndexes('item_transaction_tag'));

    expect($index->first(fn (array $i): bool => $i['unique'] === true && $i['columns'] === ['item_transaction_id', 'tag_id']))->not->toBeNull()
        ->and($index->first(fn (array $i): bool => $i['unique'] === false && $i['columns'] === ['tag_id', 'item_transaction_id']))->not->toBeNull()
        ->and(Schema::hasColumn('item_transaction_tag', 'created_at'))->toBeTrue()
        ->and(Schema::hasColumn('item_transaction_tag', 'updated_at'))->toBeFalse()
        ->and(Schema::hasColumn('item_transaction_tag', 'ulid'))->toBeFalse()
        ->and(Schema::hasColumn('item_transaction_tag', 'deleted_at'))->toBeFalse();
});

it('migrationens down() släpper tabellen och up() skapar den igen', function () {
    $migration = require base_path('database/migrations/2026_12_13_000000_create_item_transaction_tag_table.php');

    $migration->down();
    expect(Schema::hasTable('item_transaction_tag'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('item_transaction_tag'))->toBeTrue();
})->skip(
    fn (): bool => DB::getDriverName() !== 'sqlite',
    'DDL i testtransaktionen är bara säkert på SQLite.',
);

it('post transactions med två taggar i containern ger två kopplingar', function () {
    [, , $headers, $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $b = ttTagg($container);

    postJson(ttUrl($container, $item).'/transactions', ttKropp(['tags' => [$a->ulid, $b->ulid]]), $headers)
        ->assertCreated();

    $rad = ItemTransaction::query()->sole();

    expect(ttKopplingar($rad))->toBe([$a->id, $b->id])
        ->and($rad->tags()->count())->toBe(2)
        ->and(DB::table('item_transaction_tag')->whereNull('created_at')->exists())->toBeFalse()
        ->and($a->transactions()->whereKey($rad->id)->exists())->toBeTrue();
});

it('webbens store kopplar taggarna på samma sätt som /transactions', function () {
    withoutVite();

    [, $user, , $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $b = ttTagg($container);

    actingAs($user)
        ->post("/containers/{$container->ulid}/items/{$item->ulid}/costs", ttKropp(['tags' => [$a->ulid, $b->ulid]]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(ttKopplingar(ItemTransaction::query()->sole()))->toBe([$a->id, $b->id]);
});

it('avvisar en tagg som inte är levande i containern med 422 på tags', function (string $slag) {
    [$account, , $headers, $container, $item] = ttMiljo();

    $ulid = match ($slag) {
        'annan-container' => ttTagg(Container::factory()->for($account, 'account')->create())->ulid,
        'papperskorg' => tap(ttTagg($container))->delete()->ulid,
        default => (string) Str::ulid(),
    };

    $svar = postJson(ttUrl($container, $item).'/transactions', ttKropp([
        'tags' => [ttTagg($container)->ulid, $ulid],
    ]), $headers);

    $svar->assertStatus(422);

    expect($svar->json('error.code'))->toBe('validation.failed')
        ->and($svar->json('error.data.fields'))->toHaveKey('tags')
        ->and(ItemTransaction::query()->count())->toBe(0)
        ->and(DB::table('item_transaction_tag')->count())->toBe(0);
})->with(['annan-container', 'papperskorg', 'saknas']);

it('en avvisad patch ändrar varken raden eller kopplingarna', function () {
    [, , $headers, $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id, 'description' => 'Före']);
    $url = ttUrl($container, $item)."/transactions/{$rad->ulid}";

    patchJson($url, ['tags' => [$a->ulid]], $headers)->assertOk();
    patchJson($url, ['description' => 'Efter', 'tags' => [(string) Str::ulid()]], $headers)->assertStatus(422);

    expect($rad->fresh()->description)->toBe('Före')
        ->and(ttKopplingar($rad))->toBe([$a->id]);
});

it('patch utan tags lämnar kopplingarna orörda, en ny lista ersätter och en tom tar bort alla', function () {
    [, , $headers, $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $b = ttTagg($container);
    $c = ttTagg($container);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    $url = ttUrl($container, $item)."/transactions/{$rad->ulid}";

    patchJson($url, ['tags' => [$a->ulid, $b->ulid]], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([$a->id, $b->id]);

    patchJson($url, ['description' => 'Ny beskrivning'], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([$a->id, $b->id]);

    patchJson($url, ['tags' => [$b->ulid, $c->ulid]], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([$b->id, $c->id]);

    patchJson($url, ['tags' => []], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([]);
});

it('en tagg i papperskorgen syns inte och syns igen när den återställs, tills tags skrivs', function () {
    [, , $headers, $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $b = ttTagg($container);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    $url = ttUrl($container, $item)."/transactions/{$rad->ulid}";

    patchJson($url, ['tags' => [$a->ulid, $b->ulid]], $headers)->assertOk();
    $b->delete();

    expect($rad->tags()->pluck('tag.id')->all())->toBe([$a->id]);

    patchJson($url, ['description' => 'Annat fält'], $headers)->assertOk();
    $b->restore();

    expect($rad->tags()->pluck('tag.id')->sort()->values()->all())->toBe([$a->id, $b->id]);

    // En skrivning av `tags` ersätter hela mängden, också papperskorgens.
    $b->delete();
    patchJson($url, ['tags' => [$a->ulid]], $headers)->assertOk();
    $b->restore();

    expect(ttKopplingar($rad))->toBe([$a->id]);
});

it('en användare med create men inte write kan sätta taggar vid skapandet men får 403 på patch', function () {
    [, $user, , $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $b = ttTagg($container);

    $mottagare = User::factory()->create();
    Account::factory()->create(['type' => 'personal'])->users()->attach($mottagare, ['role' => 'owner']);

    ContainerAccess::factory()->create([
        'container_id' => $container->id,
        'item_id' => $item->id,
        'grantee_type' => 'user',
        'grantee_id' => $mottagare->id,
        'level' => 'create',
        'kind' => 'guest',
        'granted_by_user_id' => $user->id,
    ]);

    $headers = ['Authorization' => 'Bearer '.$mottagare->createToken('api')->plainTextToken];
    $bas = ttUrl($container, $item);

    postJson("{$bas}/transactions", ttKropp(['tags' => [$a->ulid]]), $headers)->assertCreated();

    $rad = ItemTransaction::query()->sole();
    expect(ttKopplingar($rad))->toBe([$a->id]);

    patchJson("{$bas}/transactions/{$rad->ulid}", ['tags' => [$b->ulid]], $headers)->assertForbidden();

    expect(ttKopplingar($rad))->toBe([$a->id]);
});

it('costs skapar och tar bort inga taggkopplingar', function () {
    [, , $headers, $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $b = ttTagg($container);
    $bas = ttUrl($container, $item);

    postJson("{$bas}/costs", ttKropp(['tags' => [$a->ulid]]), $headers)->assertCreated();
    expect(DB::table('item_transaction_tag')->count())->toBe(0);

    $rad = ItemTransaction::query()->sole();
    patchJson("{$bas}/transactions/{$rad->ulid}", ['tags' => [$a->ulid]], $headers)->assertOk();

    patchJson("{$bas}/costs/{$rad->ulid}", ['tags' => []], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([$a->id]);

    patchJson("{$bas}/costs/{$rad->ulid}", ['tags' => [$b->ulid]], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([$a->id]);
});

it('taggkopplingar räknas inte mot kvoten', function () {
    [, , $headers, $container, $item] = ttMiljo();
    $a = ttTagg($container);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);

    $fore = CountedRows::bytesPerAccount();

    patchJson(ttUrl($container, $item)."/transactions/{$rad->ulid}", ['tags' => [$a->ulid]], $headers)->assertOk();
    expect(ttKopplingar($rad))->toBe([$a->id]);

    expect(CountedRows::bytesPerAccount())->toBe($fore);
});

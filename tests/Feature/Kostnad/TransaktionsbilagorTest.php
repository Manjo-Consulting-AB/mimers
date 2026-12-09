<?php

use App\Actions\Inbox\ResolveInbox;
use App\Actions\Transaction\SyncTransactionAttachments;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\ContainerAccess;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\User;
use App\Support\Usage\CountedRows;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 570 · M114 Bilagor på transaktioner. Se
 * [[ADR-0109 Bilagor på transaktioner]], [[Items och organisation]]
 * § item_transaction_attachment och App\Actions\Transaction\
 * SyncTransactionAttachments. Varje "Klart när"-punkt i issuen har ett test
 * här; flytt, kopia och gallring ligger i tests/Feature/Bilaga/ respektive
 * tests/Feature/Trash/.
 *
 * Hjälparna har prefixet `tb` — Pest lägger alla testfiler i samma namnrymd
 * när hela sviten körs.
 */

/**
 * Ett konto, en medlem med token, en container och ett item.
 *
 * @return array{0: Account, 1: User, 2: array<string, string>, 3: Container, 4: Item}
 */
function tbMiljo(): array
{
    [$account, $user, $headers] = kontoMedMedlem();
    $container = Container::factory()->for($account, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    return [$account, $user, $headers, $container, $item];
}

/**
 * En levande itembilaga på $item.
 *
 * @param  array<string, mixed>  $attribut
 */
function tbBilaga(Item $item, Account $account, User $user, array $attribut = []): Attachment
{
    return Attachment::factory()->for($item, 'item')->create(array_merge([
        'uploaded_by_user_id' => $user->id,
        'billed_account_id' => $account->id,
    ], $attribut));
}

/**
 * En containerbilaga — `item_id` är null och kan därför aldrig kopplas.
 */
function tbContainerbilaga(Container $container, Account $account, User $user): Attachment
{
    return Attachment::factory()->create([
        'item_id' => null,
        'container_id' => $container->id,
        'uploaded_by_user_id' => $user->id,
        'billed_account_id' => $account->id,
    ]);
}

/**
 * En personbilaga — `item_id` är null och kan därför aldrig kopplas.
 */
function tbPersonbilaga(User $person, Account $account): Attachment
{
    return Attachment::factory()->create([
        'item_id' => null,
        'user_id' => $person->id,
        'uploaded_by_user_id' => $person->id,
        'billed_account_id' => $account->id,
    ]);
}

/**
 * Kopplingarnas bilage-id:n, sorterade, så jämförelsen blir ordningsoberoende.
 *
 * @return list<int>
 */
function tbKopplingar(ItemTransaction $transaktion): array
{
    return DB::table('item_transaction_attachment')
        ->where('item_transaction_id', $transaktion->getKey())
        ->pluck('attachment_id')
        ->map(static fn ($id): int => (int) $id)
        ->sort()
        ->values()
        ->all();
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function tbKropp(array $overrides = []): array
{
    return array_merge([
        'incurred_on' => '2026-04-12',
        'amount' => '1200,50',
        'currency' => 'EUR',
        'description' => 'Vinterplats',
    ], $overrides);
}

function tbUrl(Container $container, Item $item): string
{
    return "/api/containers/{$container->ulid}/items/{$item->ulid}";
}

it('migrationen skapar tabellen med två kaskadnycklar, ett unikt index och bara created_at', function () {
    $nycklar = collect(Schema::getForeignKeys('item_transaction_attachment'));
    $transaktion = $nycklar->firstWhere('columns', ['item_transaction_id']);
    $bilaga = $nycklar->firstWhere('columns', ['attachment_id']);

    expect($transaktion)->not->toBeNull()
        ->and($transaktion['foreign_table'])->toBe('item_transaction')
        ->and($transaktion['on_delete'])->toBe('cascade')
        ->and($bilaga)->not->toBeNull()
        ->and($bilaga['foreign_table'])->toBe('attachment')
        ->and($bilaga['on_delete'])->toBe('cascade');

    $index = collect(Schema::getIndexes('item_transaction_attachment'));

    expect($index->first(fn (array $i): bool => $i['unique'] === true && $i['columns'] === ['item_transaction_id', 'attachment_id']))->not->toBeNull()
        ->and($index->first(fn (array $i): bool => $i['unique'] === false && $i['columns'] === ['attachment_id']))->not->toBeNull()
        ->and(Schema::hasColumn('item_transaction_attachment', 'created_at'))->toBeTrue()
        ->and(Schema::hasColumn('item_transaction_attachment', 'updated_at'))->toBeFalse()
        ->and(Schema::hasColumn('item_transaction_attachment', 'ulid'))->toBeFalse()
        ->and(Schema::hasColumn('item_transaction_attachment', 'deleted_at'))->toBeFalse();
});

it('migrationens down() släpper tabellen och up() skapar den igen', function () {
    $migration = require base_path('database/migrations/2026_12_01_000000_create_item_transaction_attachment_table.php');

    $migration->down();
    expect(Schema::hasTable('item_transaction_attachment'))->toBeFalse();

    $migration->up();
    expect(Schema::hasTable('item_transaction_attachment'))->toBeTrue();
})->skip(
    fn (): bool => DB::getDriverName() !== 'sqlite',
    'DDL i testtransaktionen är bara säkert på SQLite.',
);

it('post transactions med två bilagor på samma item ger två kopplingar', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $b = tbBilaga($item, $account, $user);

    $svar = postJson(tbUrl($container, $item).'/transactions', tbKropp([
        'attachment_ids' => [$a->ulid, $b->ulid],
    ]), $headers);

    $svar->assertCreated();

    $rad = ItemTransaction::query()->where('ulid', $svar->json('data.ulid'))->firstOrFail();

    expect(tbKopplingar($rad))->toBe([$a->id, $b->id])
        ->and($rad->attachments()->count())->toBe(2)
        ->and($a->transactions()->whereKey($rad->id)->exists())->toBeTrue();
});

it('webbens store kopplar bilagorna på samma sätt som /transactions', function () {
    withoutVite();

    [$account, $user, , $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $b = tbBilaga($item, $account, $user);

    actingAs($user)
        ->post("/containers/{$container->ulid}/items/{$item->ulid}/costs", tbKropp([
            'attachment_ids' => [$a->ulid, $b->ulid],
        ]))
        ->assertRedirect();

    $rad = ItemTransaction::query()->sole();

    expect(tbKopplingar($rad))->toBe([$a->id, $b->id]);
});

it('avvisar en bilaga som inte är levande på samma item med 422 på attachment_ids', function (string $slag) {
    [$account, $user, $headers, $container, $item] = tbMiljo();

    $annatItem = Item::factory()->for($container, 'container')->create([
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $account->id,
    ]);

    $bilaga = match ($slag) {
        'annat-item' => tbBilaga($annatItem, $account, $user),
        'container' => tbContainerbilaga($container, $account, $user),
        'person' => tbPersonbilaga($user, $account),
        'papperskorg' => tbBilaga($item, $account, $user),
        'saknas' => null,
        default => null,
    };

    if ($slag === 'papperskorg') {
        $bilaga->delete();
    }

    $ulid = $bilaga === null ? (string) Str::ulid() : $bilaga->ulid;

    $svar = postJson(tbUrl($container, $item).'/transactions', tbKropp([
        'attachment_ids' => [$ulid],
    ]), $headers);

    $svar->assertStatus(422);

    expect($svar->json('error.code'))->toBe('validation.failed')
        ->and($svar->json('error.data.fields'))->toHaveKey('attachment_ids')
        // Ingenting skrivs: varken transaktionen eller en koppling.
        ->and(ItemTransaction::query()->count())->toBe(0)
        ->and(DB::table('item_transaction_attachment')->count())->toBe(0);
})->with(['annat-item', 'container', 'person', 'papperskorg', 'saknas']);

it('avvisar 21 ulid med 422 på attachment_ids och skriver ingenting', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();

    $ulids = array_map(static fn (): string => (string) Str::ulid(), range(1, 21));

    $svar = postJson(tbUrl($container, $item).'/transactions', tbKropp([
        'attachment_ids' => $ulids,
    ]), $headers);

    $svar->assertStatus(422);
    expect($svar->json('error.data.fields'))->toHaveKey('attachment_ids')
        ->and(ItemTransaction::query()->count())->toBe(0)
        ->and(DB::table('item_transaction_attachment')->count())->toBe(0);
});

it('actionen har samma tak på 20, räknat efter dubbletter', function () {
    [$account, $user, , $container, $item] = tbMiljo();
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);

    $ulids = array_map(static fn (): string => (string) Str::ulid(), range(1, 21));

    expect(fn () => app(SyncTransactionAttachments::class)->handle($rad, $ulids))
        ->toThrow(ValidationException::class);

    // 20 unika ULID:er, men 21 poster: dubbletterna räknas en gång, så
    // taket prövas inte — sedan faller de på att de inte finns.
    $tjugo = array_merge(array_slice($ulids, 0, 20), [$ulids[0]]);

    expect(fn () => app(SyncTransactionAttachments::class)->handle($rad, $tjugo))
        ->toThrow(ValidationException::class);
});

it('patch utan attachment_ids lämnar kopplingarna orörda, en ny lista ersätter och en tom tar bort alla', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $b = tbBilaga($item, $account, $user);
    $c = tbBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    $url = tbUrl($container, $item)."/transactions/{$rad->ulid}";

    patchJson($url, ['attachment_ids' => [$a->ulid, $b->ulid]], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([$a->id, $b->id]);

    // Nyckeln saknas: kopplingarna rörs inte.
    patchJson($url, ['description' => 'Ny beskrivning'], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([$a->id, $b->id]);

    // En annan lista ersätter mängden.
    patchJson($url, ['attachment_ids' => [$b->ulid, $c->ulid]], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([$b->id, $c->id]);

    // En tom lista tar bort alla kopplingar till levande bilagor.
    patchJson($url, ['attachment_ids' => []], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([]);
});

it('en koppling till en bilaga i papperskorgen står kvar och syns igen när bilagan återställs', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $b = tbBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    $url = tbUrl($container, $item)."/transactions/{$rad->ulid}";

    patchJson($url, ['attachment_ids' => [$a->ulid, $b->ulid]], $headers)->assertOk();

    $b->delete();

    // Bara den levande bilagan syns i relationen.
    expect($rad->fresh()->attachments->pluck('id')->all())->toBe([$a->id]);

    // Listan nämner inte $b, men kopplingen till den ligger kvar.
    patchJson($url, ['attachment_ids' => [$a->ulid]], $headers)->assertOk();

    expect(DB::table('item_transaction_attachment')
        ->where('item_transaction_id', $rad->id)
        ->where('attachment_id', $b->id)
        ->exists())->toBeTrue();

    $b->restore();

    expect($rad->fresh()->attachments->pluck('id')->sort()->values()->all())->toBe([$a->id, $b->id]);
});

it('en mjukraderad transaktion syns inte i bilagans transaktioner och syns igen när den återställs', function () {
    [$account, $user, , $container, $item] = tbMiljo();
    $bilaga = tbBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);

    app(SyncTransactionAttachments::class)->handle($rad, [$bilaga->ulid]);

    expect($bilaga->transactions()->pluck('item_transaction.id')->all())->toBe([$rad->id]);

    $rad->delete();
    expect($bilaga->transactions()->pluck('item_transaction.id')->all())->toBe([]);

    $rad->restore();
    expect($bilaga->transactions()->pluck('item_transaction.id')->all())->toBe([$rad->id]);
});

it('en användare med create men inte write kan koppla vid skapandet men får 403 på patch', function () {
    [$account, $user, , $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $b = tbBilaga($item, $account, $user);

    // En mottagare som bara har `create` på det här itemet — ingen `write`.
    // Hen behöver ett eget personkonto för tillskrivningen
    // (CreateItemTransaction::attributedAccountId()), men det ger ingen
    // åtkomst till containern.
    $mottagare = User::factory()->create();
    $personligt = Account::factory()->create(['type' => 'personal']);
    $personligt->users()->attach($mottagare, ['role' => 'owner']);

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
    $bas = tbUrl($container, $item);

    $svar = postJson("{$bas}/transactions", tbKropp(['attachment_ids' => [$a->ulid]]), $headers);
    $svar->assertCreated();

    $rad = ItemTransaction::query()->sole();
    expect(tbKopplingar($rad))->toBe([$a->id]);

    patchJson("{$bas}/transactions/{$rad->ulid}", ['attachment_ids' => [$b->ulid]], $headers)
        ->assertForbidden();

    expect(tbKopplingar($rad))->toBe([$a->id]);
});

it('costs skapar och tar bort inga kopplingar', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $b = tbBilaga($item, $account, $user);
    $bas = tbUrl($container, $item);

    // POST /costs med attachment_ids kopplar ingenting.
    postJson("{$bas}/costs", tbKropp(['attachment_ids' => [$a->ulid]]), $headers)->assertCreated();
    $kostnad = ItemTransaction::query()->sole();
    expect(tbKopplingar($kostnad))->toBe([]);

    // En rad som redan har en koppling rörs inte av /costs, varken av en tom
    // lista eller av en annan lista.
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    patchJson("{$bas}/transactions/{$rad->ulid}", ['attachment_ids' => [$a->ulid]], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([$a->id]);

    patchJson("{$bas}/costs/{$rad->ulid}", ['attachment_ids' => []], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([$a->id]);

    patchJson("{$bas}/costs/{$rad->ulid}", ['attachment_ids' => [$b->ulid]], $headers)->assertOk();
    expect(tbKopplingar($rad))->toBe([$a->id]);
});

it('kopplingsrader räknas inte mot kvoten', function () {
    [$account, $user, , $container, $item] = tbMiljo();
    $a = tbBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);

    $fore = CountedRows::bytesPerAccount();

    app(SyncTransactionAttachments::class)->handle($rad, [$a->ulid]);
    expect(tbKopplingar($rad))->toBe([$a->id]);

    expect(CountedRows::bytesPerAccount())->toBe($fore);
});

/*
 * Issue 571 · M114 Bilagor på transaktioner — kopplingen i API-svaren, se
 * [[ADR-0109 Bilagor på transaktioner]] § Riktning 10.
 */

it('transaktionens svar bär bilagorna med ulid, filnamn och slag, sorterade på filnamn', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $zeta = tbBilaga($item, $account, $user, ['filename' => 'zeta.pdf', 'kind' => 'document']);
    $alfa = tbBilaga($item, $account, $user, ['filename' => 'alfa.png', 'kind' => 'image']);

    $svar = postJson(tbUrl($container, $item).'/transactions', tbKropp([
        'attachment_ids' => [$zeta->ulid, $alfa->ulid],
    ]), $headers)->assertCreated();

    $förväntat = [
        ['ulid' => $alfa->ulid, 'filename' => 'alfa.png', 'kind' => 'image'],
        ['ulid' => $zeta->ulid, 'filename' => 'zeta.pdf', 'kind' => 'document'],
    ];

    // POST-svaret bär dem, och listningen likaså.
    expect($svar->json('data.attachments'))->toBe($förväntat);

    $lista = getJson(tbUrl($container, $item).'/transactions', $headers)->assertOk();

    expect($lista->json('data.0.attachments'))->toBe($förväntat);
});

it('transaktionslistan ställer inte en fråga per rad', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $url = tbUrl($container, $item).'/transactions';

    $gör = function (int $antal) use ($account, $user, $container, $item): void {
        foreach (range(1, $antal) as $n) {
            $bilaga = tbBilaga($item, $account, $user, ['filename' => "fil-{$n}.pdf"]);
            $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
            app(SyncTransactionAttachments::class)->handle($rad, [$bilaga->ulid]);
        }
    };

    $gör(2);

    // Frys tiden runt mätningarna så UpdateLastActiveAt skriver
    // deterministiskt, samma mönster som BilagelistaTest.
    Carbon::setTestNow(now());
    getJson($url, $headers)->assertOk(); // värm Sanctum-guarden

    DB::enableQueryLog();
    getJson($url, $headers)->assertOk();
    $frågorMedTvåRader = count(DB::getQueryLog());
    DB::flushQueryLog();

    $gör(3);
    DB::flushQueryLog(); // fabrikernas egna INSERT-frågor före mätningen

    getJson($url, $headers)->assertOk();
    $frågorMedFemRader = count(DB::getQueryLog());
    DB::disableQueryLog();
    Carbon::setTestNow();

    expect($frågorMedFemRader)->toBe($frågorMedTvåRader);
});

it('en bilaga i papperskorgen står inte i transaktionens svar och en transaktion i papperskorgen inte i bilagans', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $levande = tbBilaga($item, $account, $user, ['filename' => 'levande.pdf']);
    $borta = tbBilaga($item, $account, $user, ['filename' => 'borta.pdf']);

    $rad = ItemTransaction::factory()->for($item, 'item')->create(['container_id' => $container->id]);
    app(SyncTransactionAttachments::class)->handle($rad, [$levande->ulid, $borta->ulid]);

    $borta->delete();

    $lista = getJson(tbUrl($container, $item).'/transactions', $headers)->assertOk();
    expect($lista->json('data.0.attachments'))->toBe([
        ['ulid' => $levande->ulid, 'filename' => 'levande.pdf', 'kind' => 'document'],
    ]);

    $rad->delete();

    $bilagor = getJson(tbUrl($container, $item).'/attachments', $headers)->assertOk();
    expect($bilagor->json('data.0.transactions'))->toBe([]);
});

it('bilagans svar i /api bär transaktionerna och inboxens svar bär ingen sådan nyckel', function () {
    [$account, $user, $headers, $container, $item] = tbMiljo();
    $bilaga = tbBilaga($item, $account, $user);
    $rad = ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $container->id,
        'incurred_on' => '2026-04-12',
        'amount' => 12050,
        'currency' => 'EUR',
        'description' => 'Service',
        'kind' => 'expense',
    ]);
    app(SyncTransactionAttachments::class)->handle($rad, [$bilaga->ulid]);

    $bilagor = getJson(tbUrl($container, $item).'/attachments', $headers)->assertOk();

    expect($bilagor->json('data.0.transactions'))->toBe([[
        'ulid' => $rad->ulid,
        'kind' => 'expense',
        'incurred_on' => '2026-04-12',
        'amount' => 12050,
        'currency' => 'EUR',
        'description' => 'Service',
        // Kartan över beskrivningens itemlänkar (M134 · issue 651 ·
        // ADR-0120 § 4): tom när raden inte länkar.
        'item_links' => [],
    ]]);

    // Inboxens bilaga är en itembilaga som alla andra, men svaret från
    // /api/inbox ska inte bära kopplingen.
    $inbox = app(ResolveInbox::class)->handle($user);
    tbBilaga($inbox, $account, $user);

    $inboxSvar = getJson('/api/inbox', $headers)->assertOk();

    expect($inboxSvar->json('data.attachments.0'))->toHaveKey('ulid')
        ->and($inboxSvar->json('data.attachments.0'))->not->toHaveKey('transactions');
});

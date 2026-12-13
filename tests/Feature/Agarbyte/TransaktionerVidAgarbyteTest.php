<?php

use App\Actions\Trash\PurgeContainer;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Plan;
use App\Models\StoredFile;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\Usage\CountedRows;
use App\Support\Usage\MetadataSize;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\getJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2371 · M156 Transaktionerna vid ägarbyte: de items säljaren behåller
 * tar sina transaktioner med sig, och migrationen rättar raderna som blivit
 * fel. kontoMedMedlem() och skapaÄgarbyteRad() ligger i
 * tests/Support/Testhjalpare.php. Hjälparna har prefixet `txbyte`.
 */

/**
 * @return array<string, mixed>
 */
function txbyteScenario(): array
{
    [$säljare, $säljarUser, $säljarHeaders] = kontoMedMedlem();
    [$köpare, $köparUser, $köparHeaders] = kontoMedMedlem();

    foreach ([$säljare, $köpare] as $konto) {
        UsageCounter::factory()->create([
            'account_id' => $konto->id,
            'container_count' => $konto->is($säljare) ? 1 : 0,
            'storage_bytes' => 0,
        ]);
    }

    Subscription::factory()->for($köpare)->for(Plan::where('code', 'pro')->firstOrFail())->create();

    $container = Container::factory()->for($säljare, 'account')->create(['name' => 'Vindil']);

    $behallet = txbyteItem($container, $säljare, $säljarUser, 'Kvittomapp');
    $foljer = txbyteItem($container, $säljare, $säljarUser, 'Drev');

    $dold = txbyteTransaktion($behallet, $säljare, 777700);
    $slängd = txbyteTransaktion($behallet, $säljare, 100);
    $slängd->delete();
    $synlig = txbyteTransaktion($foljer, $säljare, 10000);

    $bilaga = Attachment::factory()->for($behallet, 'item')->create([
        'stored_file_id' => StoredFile::factory()->create(['byte_size' => 10])->id,
        'uploaded_by_user_id' => $säljarUser->id,
        'billed_account_id' => $säljare->id,
    ]);
    DB::table('item_transaction_attachment')->insert([
        'item_transaction_id' => $dold->id,
        'attachment_id' => $bilaga->id,
        'created_at' => now(),
    ]);

    return compact(
        'säljare', 'säljarUser', 'säljarHeaders', 'köpare', 'köparUser', 'köparHeaders',
        'container', 'behallet', 'foljer', 'dold', 'slängd', 'synlig', 'bilaga',
    );
}

function txbyteItem(Container $container, Account $konto, User $user, string $namn): Item
{
    return Item::factory()->for($container, 'container')->create([
        'name' => $namn,
        'created_by_user_id' => $user->id,
        'created_by_account_id' => $konto->id,
    ]);
}

function txbyteTransaktion(Item $item, Account $konto, int $belopp): ItemTransaction
{
    return ItemTransaction::factory()->for($item, 'item')->create([
        'container_id' => $item->container_id,
        'kind' => 'expense',
        'amount' => $belopp,
        'currency' => 'SEK',
        'incurred_on' => now()->toDateString(),
        'billed_account_id' => $konto->id,
    ]);
}

/**
 * @param  array<string, mixed>  $s
 */
function txbyteAcceptera(array $s): Container
{
    $överföring = skapaÄgarbyteRad($s['container'], [
        'to_account_id' => $s['köpare']->id,
        'to_email' => null,
        'excluded_item_ids' => [$s['behallet']->ulid],
    ]);

    postJson("/api/transfers/{$överföring->ulid}/accept", [], $s['köparHeaders'])->assertOk();

    return Container::query()->where('account_id', $s['säljare']->id)->sole();
}

function txbyteRad(ItemTransaction $rad): object
{
    return DB::table('item_transaction')->where('id', $rad->id)->sole();
}

it('flyttar de behållna itemens transaktioner, också mjukraderade, med säljaren som betalare och bilagekopplingen kvar', function () {
    $s = txbyteScenario();

    $behallna = txbyteAcceptera($s);

    foreach ([$s['dold'], $s['slängd']] as $rad) {
        expect((int) txbyteRad($rad)->container_id)->toBe($behallna->id)
            ->and((int) txbyteRad($rad)->billed_account_id)->toBe($s['säljare']->id);
    }

    expect((int) txbyteRad($s['synlig'])->container_id)->toBe($s['container']->id)
        ->and((int) txbyteRad($s['synlig'])->billed_account_id)->toBe($s['köpare']->id)
        ->and(DB::table('item_transaction_attachment')
            ->where('item_transaction_id', $s['dold']->id)
            ->where('attachment_id', $s['bilaga']->id)
            ->exists())->toBeTrue();
});

it('lämnar den behållna transaktionens byte utanför köparens metadata_bytes', function () {
    $s = txbyteScenario();
    // Räknarna fylls från raderna, så att flytten prövas mot riktiga tal.
    foreach (CountedRows::bytesPerAccount() as $kontoId => $bytes) {
        DB::table('usage_counter')->where('account_id', $kontoId)->update(['metadata_bytes' => $bytes]);
    }

    txbyteAcceptera($s);

    // Väntat värde från de rader som ska följa med köparen, pekade ut en och
    // en. CountedRows::bytesPerAccount() efter accepten duger inte: den följer
    // billed_account_id och växer lika mycket som räknaren om raderna flyttas
    // fel. Säljarens nya containerrad bokförs av nattens avstämning.
    $väntat = 0;
    foreach ([
        'container' => $s['container']->id,
        'item' => $s['foljer']->id,
        'item_transaction' => $s['synlig']->id,
    ] as $tabell => $id) {
        $rad = CountedRows::query($tabell)->where("{$tabell}.id", $id)->sole();
        $väntat += MetadataSize::ofAttributes($tabell, (array) $rad);
    }

    expect((int) UsageCounter::query()->where('account_id', $s['köpare']->id)->value('metadata_bytes'))
        ->toBe($väntat);
});

it('håller den behållna kostnaden utanför köparens summeringar och Finances, och räknar den hos säljaren', function () {
    withoutVite();
    $s = txbyteScenario();
    $behallna = txbyteAcceptera($s);

    foreach ([
        "/api/containers/{$s['container']->ulid}/costs/summary",
        "/api/accounts/{$s['köpare']->ulid}/costs/summary",
    ] as $url) {
        $svar = getJson($url, $s['köparHeaders'])->assertOk();

        expect($svar->getContent())->not->toContain('Kvittomapp')
            ->and($svar->getContent())->not->toContain('777700')
            ->and($svar->getContent())->not->toContain('787700')
            ->and($svar->getContent())->toContain('10000');
    }

    actingAs($s['köparUser'])->get("/containers/{$s['container']->ulid}/costs")
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->has('rows.data', 1)
            ->where('rows.data.0.amount', 10000));

    Subscription::factory()->for($s['säljare'])->for(Plan::where('code', 'pro')->firstOrFail())->create();

    actingAs($s['säljarUser'])->get("/containers/{$behallna->ulid}/costs")
        ->assertOk()
        ->assertInertia(fn (Assert $p) => $p
            ->has('rows.data', 1)
            ->where('rows.data.0.amount', 777700)
            ->where('report.period.totals.0.amount', 777700));

    expect(getJson("/api/containers/{$behallna->ulid}/costs/summary", $s['säljarHeaders'])->assertOk()->getContent())
        ->toContain('777700');
});

it('går att gallra köparens container efter accepten', function () {
    $s = txbyteScenario();
    txbyteAcceptera($s);

    app(PurgeContainer::class)->handle($s['container']->fresh());

    expect(Container::withTrashed()->whereKey($s['container']->id)->exists())->toBeFalse()
        ->and(DB::table('item_transaction')->where('id', $s['dold']->id)->exists())->toBeTrue();
});

it('migrationen rättar rader med fel container och betalare, och lämnar övriga orörda', function () {
    $s = txbyteScenario();
    [$gäst] = kontoMedMedlem();

    // Läget före rättelsen: itemet flyttat till säljarens nya container,
    // transaktionerna kvar i den container köparen nu äger.
    $ny = Container::factory()->for($s['säljare'], 'account')->create();
    $gästrad = txbyteTransaktion($s['behallet'], $gäst, 50);
    DB::table('item')->where('id', $s['behallet']->id)->update(['container_id' => $ny->id]);
    DB::table('container')->where('id', $s['container']->id)->update(['account_id' => $s['köpare']->id]);
    DB::table('item_transaction')->whereIn('id', [$s['dold']->id, $s['slängd']->id, $s['synlig']->id])
        ->update(['billed_account_id' => $s['köpare']->id, 'updated_at' => '2026-01-01 00:00:00']);

    $orörd = txbyteRad($s['synlig']);

    (require database_path('migrations/2026_12_13_010000_move_item_transactions_to_their_items_container.php'))->up();

    foreach ([$s['dold'], $s['slängd']] as $rad) {
        expect((int) txbyteRad($rad)->container_id)->toBe($ny->id)
            ->and((int) txbyteRad($rad)->billed_account_id)->toBe($s['säljare']->id);
    }

    expect((int) txbyteRad($gästrad)->container_id)->toBe($ny->id)
        ->and((int) txbyteRad($gästrad)->billed_account_id)->toBe($gäst->id)
        ->and(txbyteRad($s['synlig']))->toEqual($orörd);
});

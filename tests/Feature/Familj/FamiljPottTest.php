<?php

use App\Actions\Plan\ReadPlanUsage;
use App\Console\GeneratesQuotaWarnings;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\Category;
use App\Models\Container;
use App\Models\FamilyMember;
use App\Models\Item;
use App\Models\ItemTransaction;
use App\Models\Loan;
use App\Models\Notification;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\Plan\Entitlements;
use App\Support\Plan\FamilyPool;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\postJson;
use function Pest\Laravel\withoutVite;

/*
 * M177 · Pro+ Familj · issue #2558 (potten och taket). Se
 * [[ADR-0128 Pro+ Familj]] § Utformat av Claude och [[Planer och kvoter]]
 * § family_member.
 *
 * Hjälparna har prefixet familjPott — Pest delar namnrymd över hela sviten.
 */

beforeEach(function () {
    Storage::fake('files');
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * En familj med betalare på Pro+ (50 GB), en medlem och ägare med token.
 *
 * @return array{
 *     0: Account, 1: Account,
 *     2: User, 3: User,
 *     4: array<string, string>, 5: array<string, string>
 * }
 */
function familjPottKontext(?int $tak = null, string $betalarplan = 'pro_plus'): array
{
    $betalare = Account::factory()->create();
    $medlem = Account::factory()->create();

    if ($betalarplan !== '') {
        Subscription::factory()
            ->for($betalare, 'account')
            ->for(Plan::query()->where('code', $betalarplan)->firstOrFail(), 'plan')
            ->create();
    }

    $betalarUser = User::factory()->create();
    $medlemUser = User::factory()->create();
    $betalare->users()->attach($betalarUser, ['role' => 'owner']);
    $medlem->users()->attach($medlemUser, ['role' => 'owner']);

    FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlem, 'account')
        ->create(['storage_cap_bytes' => $tak]);

    return [
        $betalare,
        $medlem,
        $betalarUser,
        $medlemUser,
        ['Authorization' => 'Bearer '.$betalarUser->createToken('api')->plainTextToken],
        ['Authorization' => 'Bearer '.$medlemUser->createToken('api')->plainTextToken],
    ];
}

/**
 * Sätter kontots räknarrad.
 */
function familjPottRaknare(Account $account, int $storage = 0, int $metadata = 0): void
{
    UsageCounter::factory()->create([
        'account_id' => $account->id,
        'storage_bytes' => $storage,
        'metadata_bytes' => $metadata,
        'container_count' => 0,
    ]);
}

/**
 * Fångar felet ur ett anrop.
 */
function familjPottFanga(callable $anrop): ?ApiException
{
    try {
        $anrop();
    } catch (ApiException $e) {
        return $e;
    }

    return null;
}

it('FamilyPool ger betalarens och medlemmarnas id och summan av deras räknare', function () {
    [$betalare, $medlem] = familjPottKontext();
    $medlem2 = Account::factory()->create();
    FamilyMember::factory()
        ->for($betalare, 'payer')
        ->for($medlem2, 'account')
        ->create();

    familjPottRaknare($betalare, 1000, 100);
    familjPottRaknare($medlem, 2000, 200);
    familjPottRaknare($medlem2, 3000, 300);

    $pool = new FamilyPool;
    $betalarIds = $pool->accountIds($betalare);
    $forsta = array_shift($betalarIds);
    sort($betalarIds);

    expect($forsta)->toBe($betalare->id)
        ->and($betalarIds)->toBe([$medlem->id, $medlem2->id])
        ->and($pool->usedBytes($betalare, false))->toBe(6600)
        ->and($pool->usedBytes($medlem, false))->toBe(6600);
});

it('låser betalarens räknarrad först och därefter de övriga i stigande id-ordning', function () {
    // Medlemmarna skapas före betalaren så att betalarens id är större —
    // ordningen kan alltså inte råka sammanfalla med stigande id.
    $medlem1 = Account::factory()->create();
    $medlem2 = Account::factory()->create();
    $betalare = Account::factory()->create();

    Subscription::factory()
        ->for($betalare, 'account')
        ->for(Plan::query()->where('code', 'pro_plus')->firstOrFail(), 'plan')
        ->create();

    FamilyMember::factory()->create(['payer_account_id' => $betalare->id, 'account_id' => $medlem1->id]);
    FamilyMember::factory()->create(['payer_account_id' => $betalare->id, 'account_id' => $medlem2->id]);

    $pool = new FamilyPool;
    $ordning = [$betalare->id, $medlem1->id, $medlem2->id];

    $frågor = [];
    DB::listen(function ($query) use (&$frågor): void {
        if (str_starts_with(strtolower($query->sql), 'select') && str_contains($query->sql, 'usage_counter')) {
            $frågor[] = (int) ($query->bindings[0] ?? 0);
        }
    });

    expect($pool->usedBytes($medlem2, lock: true))->toBe(0)
        ->and($frågor)->toBe($ordning);
});

it('en uppladdning som tar familjens summa över 50 GB nekas för betalaren och medlemmen', function () {
    [$betalare, $medlem, , , $betalarHeaders, $medlemHeaders] = familjPottKontext();
    $gräns = $betalare->currentPlan()->planLimit('storage_bytes');
    expect($gräns)->toBe(50 * 1024 * 1024 * 1024);

    familjPottRaknare($betalare, 30 * 1024 * 1024 * 1024);
    familjPottRaknare($medlem, 20 * 1024 * 1024 * 1024 - 100);

    $entitlements = new Entitlements;

    $betalarFel = familjPottFanga(fn () => $entitlements->assertStorageWithinLimit($betalare, 200));
    expect($betalarFel)->not->toBeNull()
        ->and($betalarFel->errorCode())->toBe('quota.storage_exceeded')
        ->and($betalarFel->data())->toBe([
            'limit_bytes' => $gräns,
            'used_bytes' => 50 * 1024 * 1024 * 1024 - 100,
            'file_bytes' => 200,
        ]);

    $medlemsFel = familjPottFanga(fn () => $entitlements->assertStorageWithinLimit($medlem, 200));
    expect($medlemsFel)->not->toBeNull()
        ->and($medlemsFel->errorCode())->toBe('quota.storage_exceeded')
        ->and($medlemsFel->data())->toBe([
            'limit_bytes' => $gräns,
            'used_bytes' => 50 * 1024 * 1024 * 1024 - 100,
            'file_bytes' => 200,
        ]);

    // Samma sak över /api: en medlems uppladdning nekas med pottens tal.
    $container = Container::factory()->for($medlem, 'account')->create();
    $item = Item::factory()->for($container, 'container')->create();

    $svar = postJson("/api/containers/{$container->ulid}/items/{$item->ulid}/attachments", [
        'file' => UploadedFile::fake()->createWithContent('stor.pdf', str_repeat('a', 200)),
        'account' => $medlem->ulid,
    ], $medlemHeaders);

    $svar->assertStatus(403);
    expect($svar->json('error.code'))->toBe('quota.storage_exceeded')
        ->and($svar->json('error.data.limit_bytes'))->toBe($gräns)
        ->and($svar->json('error.data.used_bytes'))->toBe(50 * 1024 * 1024 * 1024 - 100);
});

it('en växande skrivning som tar potten över gränsen nekas med quota.storage_exceeded', function () {
    [$betalare, $medlem, , , , $medlemHeaders] = familjPottKontext();
    $gräns = $betalare->currentPlan()->planLimit('storage_bytes');
    familjPottRaknare($betalare, $gräns - 100);
    familjPottRaknare($medlem, 0);

    $container = Container::factory()->for($medlem, 'account')->create();

    $svar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'A',
        'account' => $medlem->ulid,
    ], $medlemHeaders);

    $svar->assertStatus(403);
    expect($svar->json('error.code'))->toBe('quota.storage_exceeded')
        ->and($svar->json('error.data.limit_bytes'))->toBe($gräns)
        ->and($svar->json('error.data.used_bytes'))->toBe($gräns - 100)
        ->and($svar->json('error.data.added_bytes'))->toBe(257);
});

it('en medlem med tak nekas med quota.family_cap_exceeded även när potten har plats', function () {
    [$betalare, $medlem, , , , $medlemHeaders] = familjPottKontext(tak: 1000);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 900);

    $entitlements = new Entitlements;

    $filFel = familjPottFanga(fn () => $entitlements->assertStorageWithinLimit($medlem, 200));
    expect($filFel)->not->toBeNull()
        ->and($filFel->errorCode())->toBe('quota.family_cap_exceeded')
        ->and($filFel->data())->toBe([
            'limit_bytes' => 1000,
            'used_bytes' => 900,
            'file_bytes' => 200,
        ]);

    $textFel = familjPottFanga(fn () => $entitlements->assertMetadataWithinLimit($medlem, 200));
    expect($textFel)->not->toBeNull()
        ->and($textFel->errorCode())->toBe('quota.family_cap_exceeded')
        ->and($textFel->data())->toBe([
            'limit_bytes' => 1000,
            'used_bytes' => 900,
            'added_bytes' => 200,
        ]);

    // Över /api, som växande skrivning på medlemmens eget konto.
    $container = Container::factory()->for($medlem, 'account')->create();
    $svar = postJson("/api/containers/{$container->ulid}/items", [
        'name' => 'A',
        'account' => $medlem->ulid,
    ], $medlemHeaders);

    $svar->assertStatus(403);
    expect($svar->json('error.code'))->toBe('quota.family_cap_exceeded')
        ->and($svar->json('error.data'))->toBe([
            'limit_bytes' => 1000,
            'used_bytes' => 900,
            'added_bytes' => 257,
        ]);
});

it('på webben blir familjens tak ett fältfel på name när en kategori byter namn', function () {
    [$betalare, $medlem, , $medlemUser] = familjPottKontext(tak: 1000);
    $container = Container::factory()->for($medlem, 'account')->create(['name' => 'Båten', 'kind' => null]);
    $category = Category::factory()->for($container, 'container')->create([
        'name' => 'A',
        'billed_account_id' => $medlem->id,
    ]);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 900);

    actingAs($medlemUser)
        ->patch("/containers/{$container->ulid}/categories/{$category->ulid}", ['name' => str_repeat('K', 200)])
        ->assertSessionHasErrors([
            'name' => 'Your family payer has set a storage limit for this account. The account has 900 B of 1 KB, and this change adds 199 B.',
        ]);

    expect($category->fresh()->name)->toBe('A');
});

it('på webben blir familjens tak ett fältfel på name när ett item skapas', function () {
    [$betalare, $medlem, , $medlemUser] = familjPottKontext(tak: 1000);
    $container = Container::factory()->for($medlem, 'account')->create(['name' => 'Båten', 'kind' => null]);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 900);

    actingAs($medlemUser)
        ->post("/containers/{$container->ulid}/items", ['name' => 'A', 'account' => $medlem->ulid])
        ->assertSessionHasErrors([
            'name' => 'Your family payer has set a storage limit for this account. The account has 900 B of 1 KB, and this change adds 257 B.',
        ]);

    expect(Item::query()->count())->toBe(0);
});

it('på webben blir familjens tak ett fältfel på borrower_name när ett lån ändras', function () {
    [$betalare, $medlem, , $medlemUser] = familjPottKontext(tak: 1000);
    $container = Container::factory()->for($medlem, 'account')->create(['name' => 'Båten', 'kind' => null]);
    $item = Item::factory()->for($container, 'container')->create(['name' => 'Motor']);
    $loan = Loan::factory()->for($item, 'item')->create([
        'borrower_name' => 'A',
        'lent_at' => '2026-11-01',
        'returned_at' => null,
        'billed_account_id' => $medlem->id,
    ]);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 900);

    actingAs($medlemUser)
        ->patch("/containers/{$container->ulid}/items/{$item->ulid}/loans/{$loan->ulid}", [
            'borrower_name' => str_repeat('K', 200),
        ])
        ->assertSessionHasErrors([
            'borrower_name' => 'Your family payer has set a storage limit for this account. The account has 900 B of 1 KB, and this change adds 199 B.',
        ]);

    expect($loan->fresh()->borrower_name)->toBe('A');
});

it('på webben blir familjens tak ett fältfel på name när en container skapas', function () {
    [$betalare, $medlem, , $medlemUser] = familjPottKontext(tak: 1000);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 900);

    actingAs($medlemUser)
        ->post('/containers', ['name' => 'A', 'account' => $medlem->ulid])
        ->assertSessionHasErrors([
            'name' => 'Your family payer has set a storage limit for this account. The account has 900 B of 1 KB, and this change adds 257 B.',
        ]);

    expect(Container::query()->where('account_id', $medlem->id)->count())->toBe(0);
});

it('på webben blir familjens tak ett fältfel på description när en transaktion skapas', function () {
    [$betalare, $medlem, , $medlemUser] = familjPottKontext(tak: 1000);
    $container = Container::factory()->for($medlem, 'account')->create(['name' => 'Båten', 'kind' => null]);
    $item = Item::factory()->for($container, 'container')->create(['name' => 'Motor']);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 900);

    actingAs($medlemUser)
        ->post("/containers/{$container->ulid}/items/{$item->ulid}/costs", [
            'amount' => '100',
            'currency' => 'SEK',
            'description' => str_repeat('K', 200),
        ])
        ->assertSessionHasErrors([
            'description' => 'Your family payer has set a storage limit for this account. The account has 900 B of 1 KB, and this change adds 456 B.',
        ]);

    expect(ItemTransaction::query()->count())->toBe(0);
});

it('en medlem exakt på taket släpps igenom och taket gäller bara medlemmen', function () {
    [$betalare, $medlem] = familjPottKontext(tak: 1000);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 800);

    $entitlements = new Entitlements;

    expect(fn () => $entitlements->assertStorageWithinLimit($medlem, 200))
        ->not->toThrow(ApiException::class);

    // Betalaren har inget eget tak — bara potten gäller.
    expect(fn () => $entitlements->assertStorageWithinLimit($betalare, 200))
        ->not->toThrow(ApiException::class);
});

it('en medlem utan tak prövas bara mot potten', function () {
    [$betalare, $medlem] = familjPottKontext(tak: null);
    familjPottRaknare($betalare, 0);
    familjPottRaknare($medlem, 5 * 1024 * 1024 * 1024);

    expect(fn () => (new Entitlements)->assertStorageWithinLimit($medlem, 1024))
        ->not->toThrow(ApiException::class);
});

it('ett konto utan familj prövas som före ändringen', function () {
    sättPlangräns('free', 'storage_bytes', 1000);
    $konto = Account::factory()->create();
    familjPottRaknare($konto, 900);

    $pool = new FamilyPool;
    expect($pool->accountIds($konto))->toBe([$konto->id]);

    // Förladdade relationer är det läget de delade propsen ger: ingen egen
    // familjefråga, exakt samma läsning som UsageCounter::usedBytes gjorde.
    $konto->load(['familyMembership', 'familyMembers']);
    $frågor = 0;
    DB::listen(function () use (&$frågor): void {
        $frågor++;
    });

    expect((new FamilyPool)->usedBytes($konto, false))->toBe(900)
        ->and($frågor)->toBe(1);

    $entitlements = new Entitlements;
    $fel = familjPottFanga(fn () => $entitlements->assertStorageWithinLimit($konto, 200));
    expect($fel)->not->toBeNull()
        ->and($fel->errorCode())->toBe('quota.storage_exceeded')
        ->and($fel->data())->toBe([
            'limit_bytes' => 1000,
            'used_bytes' => 900,
            'file_bytes' => 200,
        ]);

    $entitlements->assertStorageWithinLimit($konto, 100);
});

it('ett konto utan familj kostar en extra familjefråga i kvotprövningen — inte samma som före ändringen', function () {
    // Beslut 1 låter currentPlan() läsa familyMembership. För ett konto utan
    // familj och utan förladdade relationer blir det en fråga mer än före
    // ändringen; FamilyPool lägger till en till. Före ändringen var
    // kvotprövningen fyra frågor (subscription, free-plan, upsert, select).
    sättPlangräns('free', 'storage_bytes', 1000);
    $konto = Account::factory()->create();
    familjPottRaknare($konto, 900);

    $frågor = [];
    DB::listen(function ($query) use (&$frågor): void {
        $frågor[] = $query->sql;
    });

    $entitlements = new Entitlements;

    $frågor = [];
    $fel = familjPottFanga(fn () => $entitlements->assertStorageWithinLimit($konto, 200));

    expect($fel)->not->toBeNull()
        ->and($fel->errorCode())->toBe('quota.storage_exceeded')
        ->and($fel->data())->toBe([
            'limit_bytes' => 1000,
            'used_bytes' => 900,
            'file_bytes' => 200,
        ]);

    // +1 family_membership (currentPlan, beslut 1) och +1 free-plan-läsning
    // i FamilyPool::planAllowsFamily — free-planen delas bara per ruttad
    // request, inte i det här konsol-liknande sammanhanget.
    expect($frågor)->toHaveCount(6)
        ->and(collect($frågor)->filter(
            static fn (string $sql): bool => str_contains($sql, 'family_member'),
        )->count())->toBe(1);

    $textkonto = Account::factory()->create();
    familjPottRaknare($textkonto, 900);

    $frågor = [];
    expect(fn () => $entitlements->assertMetadataWithinLimit($textkonto, 100))
        ->not->toThrow(ApiException::class);

    expect($frågor)->toHaveCount(6);

    // En Pro+-betalare utan medlemmar är också ett konto utan familj.
    // Före ändringen fyra frågor; nu +1 family_membership och +1
    // family_member-fråga i FamilyPool::fromPayerQuery.
    $betalare = Account::factory()->create();
    Subscription::factory()
        ->for($betalare, 'account')
        ->for(Plan::query()->where('code', 'pro_plus')->firstOrFail(), 'plan')
        ->create();
    familjPottRaknare($betalare, 900);

    $frågor = [];
    $entitlements->assertStorageWithinLimit($betalare, 100);

    expect($frågor)->toHaveCount(6)
        ->and(collect($frågor)->filter(
            static fn (string $sql): bool => str_contains($sql, 'family_member'),
        )->count())->toBe(2);
});

it('planvyn och de delade propsen visar pottens tal för betalaren och medlemmen', function () {
    withoutVite();

    [$betalare, $medlem, $betalarUser, $medlemUser] = familjPottKontext(tak: 2000);
    familjPottRaknare($betalare, 700, 300);
    familjPottRaknare($medlem, 400, 100);

    $gräns = $betalare->currentPlan()->planLimit('storage_bytes');

    $betalarPlan = actingAs($betalarUser)
        ->get("/settings/plan?account={$betalare->ulid}")
        ->assertOk()
        ->viewData('page')['props'];

    expect($betalarPlan['plan']['code'])->toBe('pro_plus')
        ->and($betalarPlan['usage']['storage']['usedBytes'])->toBe(1500)
        ->and($betalarPlan['usage']['storage']['fileBytes'])->toBe(1100)
        ->and($betalarPlan['usage']['storage']['textBytes'])->toBe(400)
        ->and($betalarPlan['usage']['storage']['limitBytes'])->toBe($gräns)
        ->and($betalarPlan['usage']['storage'])->not->toHaveKey('memberUsedBytes');

    $medlemPlan = actingAs($medlemUser)
        ->get("/settings/plan?account={$medlem->ulid}")
        ->assertOk()
        ->viewData('page')['props'];

    expect($medlemPlan['plan']['code'])->toBe('pro_plus')
        ->and($medlemPlan['usage']['storage']['usedBytes'])->toBe(1500)
        ->and($medlemPlan['usage']['storage']['limitBytes'])->toBe($gräns)
        ->and($medlemPlan['usage']['storage']['memberUsedBytes'])->toBe(500)
        ->and($medlemPlan['usage']['storage']['memberCapBytes'])->toBe(2000);

    foreach ([$betalarUser, $medlemUser] as $anvandare) {
        $delade = actingAs($anvandare)
            ->get('/dashboard')
            ->assertOk()
            ->viewData('page')['props']['storageQuota'];

        expect($delade['usedBytes'])->toBe(1500)
            ->and($delade['fileBytes'])->toBe(1100)
            ->and($delade['textBytes'])->toBe(400)
            ->and($delade['limitBytes'])->toBe($gräns);
    }
});

it('ReadPlanUsage bär memberUsedBytes och memberCapBytes bara för en medlem med tak', function () {
    [, $medlem] = familjPottKontext(tak: null);
    $usage = app(ReadPlanUsage::class)->handle($medlem);

    expect($usage['usage']['storage'])->not->toHaveKey('memberUsedBytes')
        ->and($usage['usage']['storage'])->not->toHaveKey('memberCapBytes');
});

it('ContainerController och ContainerDocumentController visar pottens tal', function () {
    withoutVite();

    [$betalare, $medlem, , $medlemUser] = familjPottKontext();
    familjPottRaknare($betalare, 1000);
    familjPottRaknare($medlem, 500);

    $gräns = $betalare->currentPlan()->planLimit('storage_bytes');
    $container = Container::factory()->for($medlem, 'account')->create(['name' => 'Båten']);

    $översikt = actingAs($medlemUser)
        ->get("/containers/{$container->ulid}")
        ->assertOk()
        ->viewData('page')['props'];

    expect($översikt['details']['storage']['usedBytes'])->toBe(1500)
        ->and($översikt['details']['storage']['limitBytes'])->toBe($gräns);

    $dokument = actingAs($medlemUser)
        ->get("/containers/{$container->ulid}/documents")
        ->assertOk()
        ->viewData('page')['props'];

    expect($dokument['storage']['usedBytes'])->toBe(1500)
        ->and($dokument['storage']['limitBytes'])->toBe($gräns);
});

it('kvotvarningen räknar på potten och varnar betalaren', function () {
    Carbon::setTestNow('2026-12-19 12:00:00');

    [$betalare, $medlem, $betalarUser] = familjPottKontext();
    familjPottRaknare($betalare, 25 * 1024 * 1024 * 1024);
    familjPottRaknare($medlem, 20 * 1024 * 1024 * 1024);

    (new GeneratesQuotaWarnings)->handle();

    $notiser = Notification::query()
        ->where('type', Notification::TYPE_QUOTA_WARNING)
        ->get();

    expect($notiser)->toHaveCount(1)
        ->and($notiser->first()->user_id)->toBe($betalarUser->id)
        ->and($notiser->first()->account_id)->toBe($betalare->id)
        ->and($notiser->first()->payload['used_bytes'])->toBe(45 * 1024 * 1024 * 1024)
        ->and($notiser->first()->payload['limit_bytes'])->toBe(50 * 1024 * 1024 * 1024);
});

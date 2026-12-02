<?php

use App\Actions\Trash\EmptyTrash;
use App\Actions\User\DeleteUser;
use App\Console\DeletesDormantAccounts;
use App\Console\EnforcesDowngrades;
use App\Console\PurgesExpiredTrash;
use App\Exceptions\Api\ApiException;
use App\Jobs\TrimItemVersions;
use App\Models\Account;
use App\Models\Attachment;
use App\Models\Container;
use App\Models\Item;
use App\Models\ItemVersion;
use App\Models\LegalHold;
use App\Models\Plan;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Support\User\UserDeletionBlocked;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;

/*
 * M119 · Ett anmält dödsfall pausar all hårdradering (issue 585). Se
 * App\Models\EstateCase::pauses, [[ADR-0112 Konto efter dödsfall]] § 9 och
 * [[Konton och åtkomst]] § Konto efter dödsfall.
 *
 * Varje jobb som ställer frågan har ett eget prov här: kontot ligger kvar,
 * raden eller versionerna ligger kvar, och nedgraderingen rör varken status
 * eller innehåll. Proven är medvetet formulerade så att de faller om pausen
 * tas bort — det är hela beviset.
 *
 * Hjälparna har prefixet `dodspaus` — Pests funktioner är globala.
 */

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Ett konto med sin enda person, och ett anmält dödsfall.
 *
 * @return array{0: Account, 1: User}
 */
function dodspausKonto(array $attribut = []): array
{
    $konto = Account::factory()->create($attribut);
    $person = User::factory()->create(['last_active_at' => now()]);
    $konto->users()->attach($person, ['role' => 'owner']);

    $konto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $konto->deceased_reported_at = now();
    $konto->save();

    return [$konto, $person];
}

function dodspausContainer(Account $konto): Container
{
    return Container::factory()->for($konto, 'account')->create();
}

it('DeletesDormantAccounts raderar inte ett anmält dödsfall, inte ens efter arton månader', function () {
    Carbon::setTestNow('2024-06-01 12:00:00');

    [$konto] = dodspausKonto([
        'status' => 'closed',
        'read_only_reason' => 'inactivity',
    ]);

    // Kontot har legat orört i 27 månader när jobbet kör.
    Carbon::setTestNow('2026-09-04 12:00:00');

    app(DeletesDormantAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('EnforcesDowngrades raderar inte ett anmält dödsfall', function () {
    Carbon::setTestNow('2026-09-04 12:00:00');
    sättPlangräns('free', 'storage_bytes', 0);

    [$konto] = dodspausKonto([
        'status' => 'read_only',
        'read_only_reason' => 'over_quota',
    ]);

    Subscription::factory()->for($konto, 'account')->create([
        'plan_id' => Plan::factory()->create()->id,
        'status' => 'past_due',
        'grace_until' => now()->subDay(),
    ]);

    $container = dodspausContainer($konto);
    $item = Item::factory()->for($container, 'container')->create([
        'billed_account_id' => $konto->id,
    ]);
    $bilaga = Attachment::factory()->for($item, 'item')->create([
        'billed_account_id' => $konto->id,
    ]);

    UsageCounter::factory()->create([
        'account_id' => $konto->id,
        'storage_bytes' => 100,
        'metadata_bytes' => 0,
        'container_count' => 1,
    ]);

    app(EnforcesDowngrades::class)->handle();

    expect($konto->refresh()->status)->toBe('read_only')
        ->and(Attachment::withTrashed()->whereKey($bilaga->id)->exists())->toBeTrue()
        ->and(Item::withTrashed()->whereKey($item->id)->exists())->toBeTrue();
});

it('PurgesExpiredTrash gallrar inte ett anmält dödsfalls papperskorg', function () {
    Carbon::setTestNow('2026-09-04 12:00:00');
    Storage::fake('files');

    [$konto] = dodspausKonto();
    $container = dodspausContainer($konto);
    $item = Item::factory()->for($container, 'container')->create([
        'billed_account_id' => $konto->id,
    ]);

    $item->deleted_at = now()->subDays(31);
    $item->save();

    app(PurgesExpiredTrash::class)->handle();

    expect(Item::withTrashed()->whereKey($item->id)->exists())->toBeTrue();
});

it('TrimItemVersions trimmar inte ett anmält dödsfall', function () {
    [$konto] = dodspausKonto(['versioning_max_versions' => 1]);
    $container = dodspausContainer($konto);

    $item = Item::factory()->for($container, 'container')->create([
        'billed_account_id' => $konto->id,
    ]);

    ItemVersion::factory()->count(3)->for($item, 'item')->create();

    TrimItemVersions::forAccount($konto->id)->handle();

    expect(ItemVersion::query()->where('item_id', $item->id)->count())->toBe(3);
});

it('EmptyTrash tömmer inte ett anmält dödsfalls papperskorg', function () {
    Storage::fake('files');

    [$konto] = dodspausKonto();
    $container = dodspausContainer($konto);
    $item = Item::factory()->for($container, 'container')->create([
        'billed_account_id' => $konto->id,
    ]);
    $item->deleted_at = now();
    $item->save();

    $fel = null;

    try {
        app(EmptyTrash::class)->handle($container);
    } catch (ApiException $e) {
        $fel = $e;
    }

    expect($fel)->not->toBeNull()
        ->and($fel->errorCode())->toBe('trash.deceased_paused')
        ->and(Item::withTrashed()->whereKey($item->id)->exists())->toBeTrue();
});

it('DeleteUser raderar inte en person vars konto har ett anmält dödsfall', function () {
    [$konto, $person] = dodspausKonto();

    expect(fn () => app(DeleteUser::class)->handle($person))
        ->toThrow(UserDeletionBlocked::class);

    expect(User::query()->whereKey($person->id)->exists())->toBeTrue()
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('ett konto med både rättslig spärr och anmält dödsfall får en spärrrad, inte två', function () {
    [$konto, $person] = dodspausKonto();

    LegalHold::factory()->create(['account_id' => $konto->id]);

    // Samma neutrala kod för båda spärrarna: två rader hade sett ut som två
    // hinder fast det är samma konto och samma besked.
    expect(app(DeleteUser::class)->blockers($person->refresh()))->toHaveCount(1);
});

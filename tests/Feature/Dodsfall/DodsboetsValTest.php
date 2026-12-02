<?php

use App\Actions\Notification\NotifyDeceasedDeletionAhead;
use App\Console\DeletesDeceasedAccounts;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\Export;
use App\Models\LegalHold;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\OwnershipTransfer;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Notifications\EstateExportReadyNotification;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Storage;

/*
 * M119 · Dödsboets val och taket (issue 587). Se
 * App\Actions\Estate\{VerifyAuthority,RequestEstateExport,
 * TransferEstateContainer,DeleteEstateAccount,RecordEstateObjection,
 * LiftEstateObjection,CloseEstateCase}, App\Console\DeletesDeceasedAccounts,
 * App\Actions\Notification\NotifyDeceasedDeletionAhead,
 * App\Notifications\EstateExportReadyNotification,
 * [[ADR-0112 Konto efter dödsfall]] § 7–9, [[Konton och åtkomst]]
 * § ownership_transfer och § Konto efter dödsfall samt [[ADR-0098
 * Kontoexporten]].
 *
 * Varje "Klart när"-punkt i issuen motsvarar ett namngivet prov här.
 * Hjälparna har prefixet `dodsval` — Pests funktioner är globala och hela
 * sviten körs i en process.
 */

beforeEach(function () {
    NotificationFacade::fake();
});

/**
 * Ett konto vars dödsfall är bekräftat, med en container.
 *
 * @return array{0: Account, 1: User, 2: Container}
 */
function dodsvalAvliden(int $manaderSedanBekraftelse = 2): array
{
    $konto = Account::factory()->create();
    $person = User::factory()->create(['email' => 'avliden@example.com']);
    $konto->users()->attach($person, ['role' => 'owner']);

    $konto->deceased_status = Account::DECEASED_STATUS_CONFIRMED;
    $konto->deceased_reported_at = now()->subMonths($manaderSedanBekraftelse + 1);
    $konto->deceased_confirmed_at = now()->subMonths($manaderSedanBekraftelse);
    $konto->save();

    $container = Container::factory()->for($konto, 'account')->create(['name' => 'Båten']);

    return [$konto, $person, $container];
}

/**
 * Ett ärende kopplat till kontot. Dödsfallet är prövat som standard;
 * behörigheten är inte det.
 *
 * @param  array<string, mixed>  $attribut
 */
function dodsvalArende(Account $konto, User $person, array $attribut = []): EstateCase
{
    return EstateCase::factory()->create(array_merge([
        'account_id' => $konto->id,
        'user_id' => $person->id,
        'status' => EstateCase::STATUS_DEATH_VERIFIED,
        'requester_name' => 'Kim Nilsson',
        'requester_email' => 'dodsbo@example.com',
        'death_document' => 'Dödsfallsintyg, Skatteverket, 2026-12-01',
        'death_verified_at' => now()->subMonths(2),
        'authority_verified_at' => null,
    ], $attribut));
}

/**
 * Kör ett estate-kommando med `--by` och returnerar [utgångskod, utdata].
 *
 * @param  array<string, mixed>  $overstyr
 * @return array{0: int, 1: string}
 */
function dodsvalKor(string $kommando, EstateCase $arende, array $overstyr = []): array
{
    $utgang = Artisan::call($kommando, array_merge([
        'reference' => $arende->reference,
        '--by' => 'Anna Handläggare',
    ], $overstyr));

    return [$utgang, Artisan::output()];
}

/**
 * Ger ärendet en prövad behörighet utan att gå genom kommandot.
 */
function dodsvalBehorighet(EstateCase $arende): EstateCase
{
    $arende->authority_document = 'Arvsintyg, Skatteverket, 2026-12-02';
    $arende->authority_verified_at = now()->subDay();
    $arende->status = EstateCase::STATUS_AUTHORITY_VERIFIED;
    $arende->save();

    return $arende;
}

// --- Klart när 1: trappan -------------------------------------------------

it('estate:verify-authority sparar handlingen, landet och skriver en händelse', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    [$utgang] = dodsvalKor('estate:verify-authority', $arende, [
        '--document' => 'Arvsintyg, Skatteverket, 2026-12-02',
        '--jurisdiction' => 'se',
    ]);

    expect($utgang)->toBe(Command::SUCCESS);

    $arende->refresh();

    expect($arende->authority_verified_at)->not->toBeNull()
        ->and($arende->authority_document)->toBe('Arvsintyg, Skatteverket, 2026-12-02')
        ->and($arende->jurisdiction)->toBe('SE')
        ->and($arende->status)->toBe(EstateCase::STATUS_AUTHORITY_VERIFIED)
        ->and($arende->events()->where('type', 'authority_verified')->exists())->toBeTrue();
});

it('estate:verify-authority nekas innan dödsfallet är prövat', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    [$utgang] = dodsvalKor('estate:verify-authority', $arende, [
        '--document' => 'Arvsintyg, Skatteverket, 2026-12-02',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($arende->refresh()->authority_verified_at)->toBeNull()
        ->and($arende->events()->where('type', 'authority_verified')->exists())->toBeFalse();
});

it('estate:export och estate:transfer nekas utan authority_verified_at', function () {
    Storage::fake('files');

    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');

    [$exportUtgang] = dodsvalKor('estate:export', $arende);
    [$transferUtgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => $mottagare->email,
    ]);

    expect($exportUtgang)->toBe(Command::FAILURE)
        ->and($transferUtgang)->toBe(Command::FAILURE)
        ->and(Export::query()->count())->toBe(0)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and($arende->events()->whereIn('type', ['exported', 'transferred'])->exists())->toBeFalse();

    expect($mottagarKonto)->not->toBeNull();
});

it('estate:delete nekas utan death_verified_at', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    [$utgang] = dodsvalKor('estate:delete', $arende);

    expect($utgang)->toBe(Command::FAILURE)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->events()->where('type', 'deleted')->exists())->toBeFalse();
});

// --- Klart när 2: invändningen -------------------------------------------

it('en invändning stoppar export, ägarbyte och radering tills den hävs', function () {
    Storage::fake('files');

    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    [$objectUtgang] = dodsvalKor('estate:object', $arende, ['--note' => 'Delägarna är oense.']);

    expect($objectUtgang)->toBe(Command::SUCCESS);

    $arende->refresh();

    expect($arende->objection_at)->not->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_DISPUTED)
        ->and($arende->events()->where('type', 'objection')->exists())->toBeTrue();

    [$exportUtgang] = dodsvalKor('estate:export', $arende);
    [$transferUtgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);
    [$deleteUtgang] = dodsvalKor('estate:delete', $arende);

    expect($exportUtgang)->toBe(Command::FAILURE)
        ->and($transferUtgang)->toBe(Command::FAILURE)
        ->and($deleteUtgang)->toBe(Command::FAILURE)
        ->and(Export::query()->count())->toBe(0)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue();

    [$liftUtgang] = dodsvalKor('estate:lift-objection', $arende);

    expect($liftUtgang)->toBe(Command::SUCCESS);

    $arende->refresh();

    expect($arende->objection_at)->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_AUTHORITY_VERIFIED)
        ->and($arende->events()->where('type', 'note')->where('note', 'Invändningen hävd.')->exists())->toBeTrue();

    // Nu släpps alla tre: exporten beställs, bytet går igenom och raderingen
    // tar kontot sist.
    [$exportUtgang] = dodsvalKor('estate:export', $arende);
    [$transferUtgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($exportUtgang)->toBe(Command::SUCCESS)
        ->and($transferUtgang)->toBe(Command::SUCCESS)
        ->and($container->refresh()->account_id)->toBe($mottagarKonto->id);

    [$deleteUtgang] = dodsvalKor('estate:delete', $arende);

    expect($deleteUtgang)->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
});

// --- Klart när 3: ägarbytet ----------------------------------------------

it('estate:transfer prövar mottagarens kvot och lämnar ingenting efter sig vid nekande', function () {
    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    // Gratisplanens tak är en container, och mottagaren har redan en.
    Container::factory()->for($mottagarKonto, 'account')->create();
    UsageCounter::factory()->create([
        'account_id' => $mottagarKonto->id,
        'container_count' => 1,
        'storage_bytes' => 0,
    ]);

    [$utgang, $utdata] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($utdata)->toContain('quota.containers_exceeded')
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($arende->events()->where('type', 'transferred')->exists())->toBeFalse();
});

it('estate:transfer byter ägare utan bonus och skriver meta.via = estate_case', function () {
    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    [$utgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($container->refresh()->account_id)->toBe($mottagarKonto->id);

    // Ingen bonus: ingen prenumeration har skapats åt mottagaren, och
    // transferraden bär grants_bonus = false.
    expect(Subscription::query()->where('account_id', $mottagarKonto->id)->count())->toBe(0);

    $transfer = OwnershipTransfer::query()->sole();

    expect($transfer->status)->toBe('accepted')
        ->and($transfer->grants_bonus)->toBeFalse();

    $logg = AuditLog::query()->where('action', AuditLog::ACTION_CONTAINER_TRANSFERRED)->sole();

    expect($logg->container_id)->toBe($container->id)
        ->and($logg->meta['via'])->toBe('estate_case');

    expect($arende->refresh()->events()->where('type', 'transferred')->exists())->toBeTrue();
});

it('estate:transfer nekar en mottagare som saknar konto', function () {
    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$utgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'ingen@example.com',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);
});

// --- Klart när 4: exportlänken -------------------------------------------

it('estate:export skickar länken till requester_email och aldrig till kontots adress', function () {
    Storage::fake('files');

    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$utgang] = dodsvalKor('estate:export', $arende);

    expect($utgang)->toBe(Command::SUCCESS);

    $export = Export::query()->sole();

    expect($export->kind)->toBe(Export::KIND_ACCOUNT)
        ->and($export->account_id)->toBe($konto->id)
        ->and($export->status)->toBe(Export::STATUS_READY);

    // Mejlet går on-demand till ärendets adress.
    NotificationFacade::assertSentOnDemand(
        EstateExportReadyNotification::class,
        function (EstateExportReadyNotification $notis, array $kanaler, $notifiable) use ($export): bool {
            return $notifiable->routes['mail'] === 'dodsbo@example.com'
                && str_contains($notis->url, $export->ulid);
        }
    );

    NotificationFacade::assertSentOnDemandTimes(EstateExportReadyNotification::class, 1);

    expect($arende->refresh()->events()->where('type', 'exported')->exists())->toBeTrue()
        ->and($person->email)->toBe('avliden@example.com');
});

// --- Klart när 5: taket sex månader efter bekräftelsen -------------------

it('jobbet raderar kontot sex månader efter deceased_confirmed_at', function () {
    [$konto, $person, $container] = dodsvalAvliden(6);
    $arende = dodsvalArende($konto, $person);

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and(Container::query()->whereKey($container->id)->exists())->toBeFalse();

    $arende->refresh();

    expect($arende->status)->toBe(EstateCase::STATUS_COMPLETED)
        ->and($arende->closed_at)->not->toBeNull()
        ->and($arende->events()->where('type', 'deleted')->where('by', DeletesDeceasedAccounts::ACTOR)->exists())->toBeTrue();
});

it('jobbet raderar inte kontot under en rättslig spärr', function () {
    [$konto, $person] = dodsvalAvliden(6);
    $arende = dodsvalArende($konto, $person);

    LegalHold::factory()->create(['account_id' => $konto->id, 'lifted_at' => null]);

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->refresh()->closed_at)->toBeNull()
        ->and($arende->events()->where('type', 'deleted')->exists())->toBeFalse();
});

it('jobbet raderar inte kontot medan en invändning är öppen', function () {
    [$konto, $person] = dodsvalAvliden(6);
    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_DISPUTED,
        'objection_at' => now()->subWeek(),
    ]);

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->refresh()->closed_at)->toBeNull()
        ->and($arende->events()->where('type', 'deleted')->exists())->toBeFalse();
});

it('raderingen skickar container.deleted till medlemmarna', function () {
    [$konto, $person, $container] = dodsvalAvliden(6);
    dodsvalArende($konto, $person);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'write', 'guest');

    app(DeletesDeceasedAccounts::class)->handle();

    $notis = Notification::query()
        ->where('type', Notification::TYPE_CONTAINER_DELETED)
        ->where('user_id', $mottagare->id)
        ->sole();

    expect($notis->account_id)->toBe($mottagarKonto->id)
        ->and($notis->payload['container'])->toBe('Båten');
});

// --- Klart när 6: beskedet tre månader före, en gång --------------------

it('medlemmarna får beskedet tre månader före raderingen, bara en gång', function () {
    [$konto, $person, $container] = dodsvalAvliden(4);
    dodsvalArende($konto, $person);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'read', 'guest');

    app(DeletesDeceasedAccounts::class)->handle();
    app(DeletesDeceasedAccounts::class)->handle();

    $notiser = Notification::query()
        ->where('type', NotifyDeceasedDeletionAhead::TYPE)
        ->where('user_id', $mottagare->id)
        ->get();

    expect($notiser)->toHaveCount(1)
        ->and($notiser->sole()->account_id)->toBe($mottagarKonto->id)
        ->and($notiser->sole()->payload['container'])->toBe('Båten');

    $kanaler = NotificationDelivery::query()
        ->where('notification_id', $notiser->sole()->id)
        ->pluck('channel')
        ->sort()
        ->values()
        ->all();

    expect($kanaler)->toBe([NotificationDelivery::CHANNEL_EMAIL, NotificationDelivery::CHANNEL_IN_APP]);

    // Kontot raderas inte före sexmånaderstaket.
    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('beskedet går inte till kontots egna medlemmar', function () {
    [$konto, $person, $container] = dodsvalAvliden(4);
    dodsvalArende($konto, $person);

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Notification::query()
        ->where('type', NotifyDeceasedDeletionAhead::TYPE)
        ->where('user_id', $person->id)
        ->exists())->toBeFalse();
});

// --- Klart när 7: varje kommando skriver en händelse ---------------------

it('estate:close stänger ett anmält ärende och släpper pausen', function () {
    $konto = Account::factory()->create();
    $person = User::factory()->create();
    $konto->users()->attach($person, ['role' => 'owner']);
    $konto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $konto->deceased_reported_at = now()->subMonth();
    $konto->save();

    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    [$utgang] = dodsvalKor('estate:close', $arende);

    expect($utgang)->toBe(Command::SUCCESS);

    $konto->refresh();
    $arende->refresh();

    expect($konto->deceased_status)->toBeNull()
        ->and($konto->deceased_reported_at)->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_CLOSED)
        ->and($arende->closed_at)->not->toBeNull()
        ->and($arende->events()->where('type', 'closed')->exists())->toBeTrue()
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue();
});

it('estate:close raderar det som är kvar av ett bekräftat konto', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    [$utgang] = dodsvalKor('estate:close', $arende);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse();

    $arende->refresh();

    expect($arende->status)->toBe(EstateCase::STATUS_CLOSED)
        ->and($arende->closed_at)->not->toBeNull()
        ->and($arende->events()->where('type', 'deleted')->exists())->toBeTrue()
        ->and($arende->events()->where('type', 'closed')->exists())->toBeTrue();
});

it('estate:close nekas medan en invändning är öppen', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_DISPUTED,
        'objection_at' => now()->subWeek(),
    ]);

    [$utgang] = dodsvalKor('estate:close', $arende);

    expect($utgang)->toBe(Command::FAILURE)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->refresh()->closed_at)->toBeNull();
});

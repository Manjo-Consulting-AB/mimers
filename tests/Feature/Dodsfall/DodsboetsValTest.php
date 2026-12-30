<?php

use App\Actions\Account\DeleteAccount;
use App\Actions\Estate\CloseEstateCase;
use App\Actions\Notification\NotifyDeceasedDeletionAhead;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Console\DeletesDeceasedAccounts;
use App\Exceptions\Api\ApiException;
use App\Mail\NotificationMail;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\Export;
use App\Models\LegalHold;
use App\Models\Notification;
use App\Models\NotificationDelivery;
use App\Models\NotificationPreference;
use App\Models\OwnershipTransfer;
use App\Models\Subscription;
use App\Models\UsageCounter;
use App\Models\User;
use App\Notifications\EstateExportReadyNotification;
use App\Support\Notification\NotificationPreferences;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification as NotificationFacade;
use Illuminate\Support\Facades\Storage;

use function Pest\Laravel\artisan;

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

const DODSVAL_REFERENSFRAGA = 'Skriv ärendets referens för att radera kontot';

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
    // Raderingen frågar efter referensen (issue 2962), så den körs med svar.
    if ($kommando === 'estate:delete') {
        return [dodsvalRadera($arende, $arende->reference), ''];
    }

    $utgang = Artisan::call($kommando, array_merge([
        'reference' => $arende->reference,
        '--by' => 'Anna Handläggare',
    ], $overstyr));

    return [$utgang, Artisan::output()];
}

/**
 * Kör estate:close och svarar på frågan den ställer (issue 2972).
 */
function dodsvalStang(EstateCase $arende, string $fraga, string|bool $svar): int
{
    return artisan('estate:close', ['reference' => $arende->reference, '--by' => 'Anna Handläggare'])
        ->expectsQuestion($fraga, $svar)
        ->run();
}

/**
 * Kör estate:delete och svarar på bekräftelsen.
 */
function dodsvalRadera(EstateCase $arende, string $svar): int
{
    return artisan('estate:delete', ['reference' => $arende->reference, '--by' => 'Anna Handläggare'])
        ->expectsQuestion(DODSVAL_REFERENSFRAGA, $svar)
        ->run();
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

it('estate:verify-authority behåller disputed medan invändningen gäller', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_DISPUTED,
        'objection_at' => now()->subDay(),
    ]);

    [$utgang] = dodsvalKor('estate:verify-authority', $arende, [
        '--document' => 'Arvsintyg, Skatteverket, 2026-12-02',
    ]);

    $arende->refresh();

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($arende->authority_verified_at)->not->toBeNull()
        ->and($arende->status)->toBe(EstateCase::STATUS_DISPUTED)
        ->and($arende->events()->where('type', 'authority_verified')->exists())->toBeTrue();
});

it('estate:verify-authority, estate:object och estate:lift-objection nekar ett stängt ärende', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_DISPUTED,
        'objection_at' => now()->subDay(),
        'closed_at' => now()->subDay(),
    ]);

    [$verifyUtgang] = dodsvalKor('estate:verify-authority', $arende, [
        '--document' => 'Arvsintyg, Skatteverket, 2026-12-02',
    ]);
    [$objectUtgang] = dodsvalKor('estate:object', $arende, ['--note' => 'Invändning.']);
    [$liftUtgang] = dodsvalKor('estate:lift-objection', $arende);

    $arende->refresh();

    expect($verifyUtgang)->toBe(Command::FAILURE)
        ->and($objectUtgang)->toBe(Command::FAILURE)
        ->and($liftUtgang)->toBe(Command::FAILURE)
        ->and($arende->authority_verified_at)->toBeNull()
        ->and($arende->objection_at)->not->toBeNull()
        ->and($arende->events()->whereIn('type', ['authority_verified', 'objection'])->exists())->toBeFalse();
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

it('efter estate:revert nekas både export och ägarbyte', function () {
    Storage::fake('files');

    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    $utgang = Artisan::call('estate:revert', [
        'reference' => $arende->reference,
        '--by' => 'Anna Handläggare',
    ]);

    expect($utgang)->toBe(Command::SUCCESS);

    $arende->refresh();

    // Behörigheten byggde på dödsfallet och faller med det.
    expect($arende->death_verified_at)->toBeNull()
        ->and($arende->authority_verified_at)->toBeNull()
        ->and($arende->authority_document)->toBeNull();

    [$exportUtgang] = dodsvalKor('estate:export', $arende);
    [$transferUtgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($exportUtgang)->toBe(Command::FAILURE)
        ->and($transferUtgang)->toBe(Command::FAILURE)
        ->and(Export::query()->count())->toBe(0)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and($arende->events()->whereIn('type', ['exported', 'transferred'])->exists())->toBeFalse();

    expect($mottagarKonto)->not->toBeNull();
});

it('estate:export och estate:transfer nekas på ett stängt ärende', function () {
    Storage::fake('files');

    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person, [
        'closed_at' => now()->subDay(),
    ]));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    [$exportUtgang] = dodsvalKor('estate:export', $arende);
    [$transferUtgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($exportUtgang)->toBe(Command::FAILURE)
        ->and($transferUtgang)->toBe(Command::FAILURE)
        ->and(Export::query()->count())->toBe(0)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($container->refresh()->account_id)->toBe($konto->id);

    expect($mottagarKonto)->not->toBeNull();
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
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and($arende->refresh()->events()->where('type', 'deleted')->where('by', 'Anna Handläggare')->exists())->toBeTrue();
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

it('estate:transfer nekar en mottagare som inte har bekräftat sin adress', function () {
    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill([
        'email' => 'obekraftad@example.com',
        'email_verified_at' => null,
    ])->save();

    [$utgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'obekraftad@example.com',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($arende->refresh()->events()->where('type', 'transferred')->exists())->toBeFalse();

    expect($mottagarKonto)->not->toBeNull();
});

it('estate:transfer nekar en mottagare med bekräftat dödsfall', function () {
    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    $mottagarKonto->deceased_status = Account::DECEASED_STATUS_CONFIRMED;
    $mottagarKonto->deceased_reported_at = now()->subMonths(2);
    $mottagarKonto->deceased_confirmed_at = now()->subMonth();
    $mottagarKonto->save();

    [$utgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($container->refresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0)
        ->and($arende->refresh()->events()->where('type', 'transferred')->exists())->toBeFalse();
});

it('estate:transfer nekar en inbox', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    $inbox = Container::factory()->for($konto, 'account')->create([
        'inbox_user_id' => $person->id,
    ]);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    [$utgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $inbox->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($inbox->refresh()->account_id)->toBe($konto->id)
        ->and(OwnershipTransfer::query()->count())->toBe(0);

    expect($mottagarKonto)->not->toBeNull();
});

it('estate:transfer återkallar ett väntande ägarbyte på containern', function () {
    [$konto, $person, $container] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

    [$tredjeKonto] = kontoMedMedlem('owner');

    $väntande = OwnershipTransfer::factory()->create([
        'container_id' => $container->id,
        'from_account_id' => $konto->id,
        'to_account_id' => $tredjeKonto->id,
        'status' => 'pending',
    ]);

    [$utgang] = dodsvalKor('estate:transfer', $arende, [
        '--container' => $container->ulid,
        '--to' => 'mottagare@example.com',
    ]);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($väntande->refresh()->status)->toBe('revoked')
        ->and($container->refresh()->account_id)->toBe($mottagarKonto->id);
});

it('AcceptOwnershipTransfer nekar en rad vars container redan bytt ägare', function () {
    [$konto, $person, $container] = dodsvalAvliden();

    [$mottagarKonto] = kontoMedMedlem('owner');
    [$nyAgare] = kontoMedMedlem('owner');

    $transfer = OwnershipTransfer::factory()->create([
        'container_id' => $container->id,
        'from_account_id' => $konto->id,
        'to_account_id' => $mottagarKonto->id,
        'status' => 'pending',
    ]);

    // Containern har flyttats efter att raden skapades.
    $container->account_id = $nyAgare->id;
    $container->save();

    $fel = null;

    try {
        app(AcceptOwnershipTransfer::class)->handle($transfer, $mottagarKonto);
    } catch (ApiException $e) {
        $fel = $e;
    }

    expect($fel?->errorCode())->toBe('transfer.not_pending')
        ->and($transfer->refresh()->status)->toBe('pending')
        ->and($container->refresh()->account_id)->toBe($nyAgare->id);

    expect($person)->not->toBeNull();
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

it('estate:export nekas när requester_email är kontots egen adress', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person, [
        'requester_email' => 'Avliden@Example.com',
    ]));

    [$utgang] = dodsvalKor('estate:export', $arende);

    expect($utgang)->toBe(Command::FAILURE)
        ->and(Export::query()->where('account_id', $konto->id)->exists())->toBeFalse()
        ->and($arende->events()->where('type', 'exported')->exists())->toBeFalse();

    NotificationFacade::assertNothingSent();
});

it('exporten skickas inte om ett syskonärende får en invändning medan den byggs', function () {
    Storage::fake('files');

    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));
    $syskon = dodsvalArende($konto, $person);

    // Invändningen skrivs när exporten blir `ready` — alltså efter att
    // beställningen prövats men innan mejlet går iväg.
    Export::saved(function (Export $export) use ($syskon): void {
        if ($export->status !== Export::STATUS_READY) {
            return;
        }

        $syskon->objection_at = now();
        $syskon->save();
    });

    [$utgang] = dodsvalKor('estate:export', $arende);

    expect($utgang)->toBe(Command::FAILURE)
        ->and(Export::query()->sole()->status)->toBe(Export::STATUS_READY)
        ->and($arende->refresh()->events()->where('type', 'exported')->exists())->toBeFalse();

    NotificationFacade::assertSentOnDemandTimes(EstateExportReadyNotification::class, 0);

    expect($person)->not->toBeNull();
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

it('jobbet väljer det dödsverifierade ärendet när kontot har flera', function () {
    [$konto, $person] = dodsvalAvliden(6);
    $verifierat = dodsvalArende($konto, $person);

    // Ett nyare syskonärende som aldrig prövades. Det får varken väljas av
    // jobbet eller bli det som stängs.
    $oprovat = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and($verifierat->refresh()->closed_at)->not->toBeNull()
        ->and($verifierat->events()->where('type', 'deleted')->exists())->toBeTrue()
        ->and($oprovat->refresh()->closed_at)->toBeNull()
        ->and($oprovat->events()->where('type', 'deleted')->exists())->toBeFalse();
});

it('en invändning i ett syskonärende stoppar export, ägarbyte och radering', function () {
    Storage::fake('files');

    [$konto, $person, $container] = dodsvalAvliden(6);
    $arende = dodsvalBehorighet(dodsvalArende($konto, $person));

    $syskon = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_DISPUTED,
        'objection_at' => now()->subDay(),
    ]);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    $mottagare->forceFill(['email' => 'mottagare@example.com'])->save();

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
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue();

    // Jobbet ser samma invändning och rör inte kontot.
    app(DeletesDeceasedAccounts::class)->handle();

    expect(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($syskon->refresh()->objection_at)->not->toBeNull()
        ->and($arende->refresh()->closed_at)->toBeNull();

    expect($mottagarKonto)->not->toBeNull();
});

it('estate:delete väljer det dödsverifierade syskonärendet', function () {
    [$konto, $person] = dodsvalAvliden();
    $verifierat = dodsvalArende($konto, $person);

    $oprovat = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    [$utgang] = dodsvalKor('estate:delete', $oprovat);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and($verifierat->refresh()->closed_at)->not->toBeNull()
        ->and($verifierat->events()->where('type', 'deleted')->exists())->toBeTrue()
        ->and($oprovat->refresh()->closed_at)->toBeNull();
});

it('estate:delete raderar inget när referensen är fel', function (string $svar) {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    expect(dodsvalRadera($arende, $svar))->toBe(Command::FAILURE)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->events()->where('type', 'deleted')->exists())->toBeFalse()
        ->and($arende->refresh()->closed_at)->toBeNull();
})->with(['', 'ja', 'EC-FEL']);

it('estate:delete godtar referensen med gemener och mellanslag', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    expect(dodsvalRadera($arende, ' '.strtolower($arende->reference).' '))->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse();
});

it('estate:delete raderar inget utan terminal', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    $utgang = Artisan::call('estate:delete', [
        'reference' => $arende->reference,
        '--by' => 'Anna Handläggare',
        '--no-interaction' => true,
    ]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and(Artisan::output())->toContain('Referensen stämmer inte. Inget ändrat.')
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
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
        ->and($notis->payload['container'])->toBe('Båten')
        ->and($notis->payload['reason'])->toBe(DeleteAccount::REASON_OWNER_UNAVAILABLE);
});

/*
 * Arkitektsvaret: skälet `owner_unavailable` når medlemmarna med samma mening
 * i notislistan som i mejlet, och NotificationRow.vue känner igen skälet.
 * Utan det i DELETED_REASONS hade raden fallit tillbaka på reservtexten trots
 * att katalogen hade en mening — därför prövas båda ytorna här.
 *
 * Komponentens källkod läses med kommentarerna borta, som i NotislistavyTest:
 * filen är full av svensk prosa, och en mening i ett docblock ska inte kunna
 * nöja kontrollen.
 */
it('ger owner_unavailable samma mening i notislistan som i mejlet, och känner skälet', function () {
    /** @var array<string, mixed> $ui */
    $ui = require lang_path('en/ui.php');
    /** @var array<string, mixed> $mejl */
    $mejl = require lang_path('en/notiser.php');

    $mening = $ui['notifications']['list']['type']['container']['deleted']['owner_unavailable'] ?? '';

    expect($mening)->not->toBe('')
        ->and($mening)->toBe($mejl['container_deleted']['line_owner_unavailable'] ?? '')
        ->and($mening)->toContain(':container');

    $kod = File::get(resource_path('js/components/NotificationRow.vue'));
    $kod = (string) preg_replace('#/\*.*?\*/#s', '', $kod);
    $kod = (string) preg_replace('#^[ \t]*//.*$#m', '', $kod);

    expect($kod)->toContain("'owner_unavailable'");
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

it('beskedet går inte ut före tre månader efter bekräftelsen', function () {
    [$konto, $person, $container] = dodsvalAvliden(2);
    dodsvalArende($konto, $person);

    [$mottagarKonto, $mottagare] = kontoMedMedlem('owner');
    beviljaAccess($container, $mottagare, 'read', 'guest');

    app(DeletesDeceasedAccounts::class)->handle();

    expect(Notification::query()
        ->where('type', NotifyDeceasedDeletionAhead::TYPE)
        ->where('user_id', $mottagare->id)
        ->exists())->toBeFalse()
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue();

    expect($mottagarKonto)->not->toBeNull();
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

it('beskedet om radering kan inte stängas av och bär ingen avregistreringslänk', function () {
    $user = User::factory()->create();

    // En sparad rad med båda kanalerna avstängda biter inte.
    foreach ([
        NotificationDelivery::CHANNEL_EMAIL,
        NotificationDelivery::CHANNEL_IN_APP,
    ] as $kanal) {
        NotificationPreference::factory()->create([
            'user_id' => $user->id,
            'type' => NotifyDeceasedDeletionAhead::TYPE,
            'channel' => $kanal,
            'enabled' => false,
            'digest' => false,
        ]);
    }

    $preferenser = app(NotificationPreferences::class);

    expect($preferenser->channelsFor($user, NotifyDeceasedDeletionAhead::TYPE))
        ->toBe([
            NotificationDelivery::CHANNEL_EMAIL,
            NotificationDelivery::CHANNEL_IN_APP,
        ])
        ->and($preferenser->isMandatoryEmail(NotifyDeceasedDeletionAhead::TYPE))->toBeTrue()
        ->and($preferenser->isMandatoryInApp(NotifyDeceasedDeletionAhead::TYPE))->toBeTrue();

    $html = (new NotificationMail($user, NotifyDeceasedDeletionAhead::TYPE, [
        'container' => 'Båten',
    ]))->render();

    expect($html)->not->toContain('/notifications/unsubscribe/');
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

    $utgang = dodsvalStang($arende, 'Stänga ärendet?', true);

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

it('estate:close lämnar pausen när kontot har ett annat öppet ärende', function () {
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

    $syskon = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    $utgang = dodsvalStang($arende, 'Stänga ärendet?', true);

    expect($utgang)->toBe(Command::SUCCESS);

    $arende->refresh();
    $konto->refresh();

    expect($arende->closed_at)->not->toBeNull()
        ->and($konto->deceased_status)->toBe(Account::DECEASED_STATUS_REPORTED)
        ->and($konto->deceased_reported_at)->not->toBeNull()
        ->and($syskon->refresh()->closed_at)->toBeNull();
});

it('estate:close raderar det som är kvar av ett bekräftat konto', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    $utgang = dodsvalStang($arende, DODSVAL_REFERENSFRAGA, $arende->reference);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse();

    $arende->refresh();

    expect($arende->status)->toBe(EstateCase::STATUS_CLOSED)
        ->and($arende->closed_at)->not->toBeNull()
        ->and($arende->events()->where('type', 'deleted')->exists())->toBeTrue()
        ->and($arende->events()->where('type', 'closed')->exists())->toBeTrue();
});

it('estate:close stänger en dubblett utan att röra kontot eller det dödsverifierade ärendet', function () {
    [$konto, $person] = dodsvalAvliden();
    $verifierat = dodsvalArende($konto, $person);
    $dubblett = dodsvalArende($konto, $person, [
        'status' => EstateCase::STATUS_RECEIVED,
        'death_verified_at' => null,
    ]);

    // Dubbletten saknar prövningen; det andra öppna ärendet bär den.
    // Stängningen får då inte radera kontot.
    $utgang = dodsvalStang($dubblett, 'Stänga ärendet?', true);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue();

    $dubblett->refresh();
    $verifierat->refresh();

    expect($dubblett->status)->toBe(EstateCase::STATUS_CLOSED)
        ->and($dubblett->closed_at)->not->toBeNull()
        ->and($dubblett->events()->where('type', 'closed')->exists())->toBeTrue()
        ->and($dubblett->events()->where('type', 'deleted')->exists())->toBeFalse()
        ->and($verifierat->closed_at)->toBeNull();

    // Stängning av det dödsverifierade ärendet raderar fortfarande kontot.
    $slutUtgang = dodsvalStang($verifierat, DODSVAL_REFERENSFRAGA, $verifierat->reference);

    expect($slutUtgang)->toBe(Command::SUCCESS)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeFalse()
        ->and($verifierat->refresh()->events()->where('type', 'deleted')->exists())->toBeTrue();
});

it('estate:close ändrar inget när referensen är fel', function (string $svar) {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    expect(dodsvalStang($arende, DODSVAL_REFERENSFRAGA, $svar))->toBe(Command::FAILURE)
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->refresh()->closed_at)->toBeNull()
        ->and($arende->events()->count())->toBe(0);
})->with(['', 'ja', 'EC-FEL']);

it('estate:close ändrar inget när svaret är nej', function () {
    $arende = EstateCase::factory()->create();

    expect(dodsvalStang($arende, 'Stänga ärendet?', false))->toBe(Command::FAILURE)
        ->and($arende->refresh()->closed_at)->toBeNull()
        ->and($arende->events()->count())->toBe(0);
});

it('estate:close ändrar inget utan terminal', function (bool $bekraftat) {
    [$konto, $person] = dodsvalAvliden();
    $arende = $bekraftat ? dodsvalArende($konto, $person) : EstateCase::factory()->create();

    [$utgang, $text] = dodsvalKor('estate:close', $arende, ['--no-interaction' => true]);

    expect($utgang)->toBe(Command::FAILURE)
        ->and($text)->toContain($bekraftat ? 'Kontot raderas. Det går inte att ångra.' : 'Kontot raderas inte.')
        ->and($text)->toContain('Inget ändrat.')
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->refresh()->closed_at)->toBeNull();
})->with([true, false]);

it('CloseEstateCase raderar inte kontot utan bekräftelse', function () {
    [$konto, $person] = dodsvalAvliden();
    $arende = dodsvalArende($konto, $person);

    expect(fn () => app(CloseEstateCase::class)->handle($arende, 'Anna Handläggare'))
        ->toThrow(InvalidArgumentException::class, 'inte bekräftat')
        ->and(Account::query()->whereKey($konto->id)->exists())->toBeTrue()
        ->and($arende->refresh()->closed_at)->toBeNull()
        ->and($arende->events()->count())->toBe(0);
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

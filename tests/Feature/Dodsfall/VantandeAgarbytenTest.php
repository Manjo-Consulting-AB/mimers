<?php

use App\Actions\Estate\ConfirmDeath;
use App\Actions\OwnershipTransfer\AcceptOwnershipTransfer;
use App\Actions\Security\RecordSecurityEvent;
use App\Exceptions\Api\ApiException;
use App\Models\Account;
use App\Models\AuditLog;
use App\Models\Container;
use App\Models\EstateCase;
use App\Models\OwnershipTransfer;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Notification as NotificationFacade;

/*
 * M119 · Väntande ägarbyten dras tillbaka vid bekräftelsen (issue 608). Se
 * App\Actions\Estate\ConfirmDeath,
 * [[ADR-0112 Konto efter dödsfall]] § Tillägg 2026-12-02: ägarbyten som
 * väntar och [[Konton och åtkomst]] § ownership_transfer.
 *
 * Varje "Klart när"-punkt i issuen motsvarar ett namngivet test här.
 * Hjälparna har prefixet `agarbyte` — Pests funktioner är globala och hela
 * sviten körs i en process.
 */

beforeEach(function () {
    NotificationFacade::fake();
});

/**
 * Ett konto med sin enda person.
 *
 * @return array{0: Account, 1: User}
 */
function agarbyteKonto(string $epost = 'avliden@example.com'): array
{
    $konto = Account::factory()->create();
    $person = User::factory()->create(['email' => $epost]);
    $konto->users()->attach($person, ['role' => 'owner']);

    return [$konto, $person];
}

/**
 * Ett ärende kopplat till kontot och ett anmält dödsfall.
 */
function agarbyteArende(Account $konto, User $person): EstateCase
{
    $arende = EstateCase::factory()->create([
        'account_id' => $konto->id,
        'user_id' => $person->id,
    ]);

    $konto->deceased_status = Account::DECEASED_STATUS_REPORTED;
    $konto->deceased_reported_at = now();
    $konto->save();

    return $arende;
}

/**
 * Kör `estate:confirm-death` med intagets obligatoriska värden.
 *
 * @return array{0: int, 1: string}
 */
function agarbyteBekrafta(EstateCase $arende): array
{
    $utgang = Artisan::call('estate:confirm-death', [
        'reference' => $arende->reference,
        '--document' => 'Dödsfallsintyg, Skatteverket, 2026-12-01',
        '--by' => 'Anna Handläggare',
    ]);

    return [$utgang, Artisan::output()];
}

/**
 * Ett väntande ägarbyte från kontot.
 */
function agarbyteVantande(Container $container, Account $fran, Account $till, User $person): OwnershipTransfer
{
    return OwnershipTransfer::factory()->create([
        'container_id' => $container->id,
        'from_account_id' => $fran->id,
        'to_account_id' => $till->id,
        'status' => 'pending',
        'initiated_by_user_id' => $person->id,
    ]);
}

// --- Klart när 1 och 2: återkallelsen och den senare accepten -------------

it('återkallar kontots väntande ägarbyte så att en senare accept nekas', function () {
    [$konto, $person] = agarbyteKonto();
    $arende = agarbyteArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    [$mottagarKonto] = kontoMedMedlem('owner');

    $transfer = agarbyteVantande($container, $konto, $mottagarKonto, $person);

    [$utgang] = agarbyteBekrafta($arende);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($transfer->refresh()->status)->toBe('revoked');

    // Accepten faller på den villkorade UPDATE:n — bytet är inte längre
    // pending — och containern blir kvar hos det bekräftade kontot.
    $fel = null;

    try {
        app(AcceptOwnershipTransfer::class)->handle($transfer, $mottagarKonto);
    } catch (ApiException $e) {
        $fel = $e;
    }

    expect($fel?->errorCode())->toBe('transfer.not_pending')
        ->and($transfer->refresh()->status)->toBe('revoked')
        ->and($container->refresh()->account_id)->toBe($konto->id);
});

it('återkallar också ett utgånget byte som står kvar på pending', function () {
    [$konto, $person] = agarbyteKonto();
    $arende = agarbyteArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    [$mottagarKonto] = kontoMedMedlem('owner');

    $transfer = agarbyteVantande($container, $konto, $mottagarKonto, $person);

    // Utgången härleds ur created_at; status står kvar på pending.
    $transfer->forceFill([
        'created_at' => now()->subDays(OwnershipTransfer::TTL_DAYS + 1),
    ])->save();

    expect($transfer->refresh()->isExpired())->toBeTrue()
        ->and($transfer->status)->toBe('pending');

    [$utgang] = agarbyteBekrafta($arende);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($transfer->refresh()->status)->toBe('revoked');
});

// --- Klart när 3: loggraden ----------------------------------------------

it('skriver en ownership_transfer.revoked per återkallat byte med user_id NULL och tom meta', function () {
    [$konto, $person] = agarbyteKonto();
    $arende = agarbyteArende($konto, $person);

    $forstaContainern = Container::factory()->for($konto, 'account')->create();
    $andraContainern = Container::factory()->for($konto, 'account')->create();

    [$mottagarKonto] = kontoMedMedlem('owner');

    $forsta = agarbyteVantande($forstaContainern, $konto, $mottagarKonto, $person);
    $andra = agarbyteVantande($andraContainern, $konto, $mottagarKonto, $person);

    [$utgang] = agarbyteBekrafta($arende);

    expect($utgang)->toBe(Command::SUCCESS);

    $rader = AuditLog::query()
        ->where('action', AuditLog::ACTION_OWNERSHIP_TRANSFER_REVOKED)
        ->orderBy('id')
        ->get();

    expect($rader)->toHaveCount(2)
        ->and($rader->pluck('subject_id')->all())->toBe([$forsta->ulid, $andra->ulid])
        ->and($rader->pluck('container_id')->all())->toBe([$forstaContainern->id, $andraContainern->id]);

    foreach ($rader as $rad) {
        expect($rad->account_id)->toBe($konto->id)
            ->and($rad->user_id)->toBeNull()
            ->and($rad->subject_type)->toBe('ownership_transfer')
            ->and($rad->meta)->toBe([]);
    }
});

// --- Klart när 4: andra kontons byten rörs inte --------------------------

it('lämnar byten från andra konton och byten till kontot kvar som pending', function () {
    [$konto, $person] = agarbyteKonto();
    $arende = agarbyteArende($konto, $person);

    // Ett byte från ett annat konto.
    [$annatKonto, $annansPerson] = kontoMedMedlem('owner');
    $annansContainer = Container::factory()->for($annatKonto, 'account')->create();
    [$tredjeKonto] = kontoMedMedlem('owner');
    $franAnnatKonto = agarbyteVantande($annansContainer, $annatKonto, $tredjeKonto, $annansPerson);

    // Ett byte TILL det bekräftade kontot.
    $transferTillKontot = agarbyteVantande($annansContainer, $annatKonto, $konto, $annansPerson);

    [$utgang] = agarbyteBekrafta($arende);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($franAnnatKonto->refresh()->status)->toBe('pending')
        ->and($transferTillKontot->refresh()->status)->toBe('pending')
        ->and(AuditLog::query()
            ->where('action', AuditLog::ACTION_OWNERSHIP_TRANSFER_REVOKED)
            ->count())->toBe(0);
});

// --- Klart när 5: estate:revert återställer dem inte ---------------------

it('behåller ett återkallat byte som revoked efter estate:revert', function () {
    [$konto, $person] = agarbyteKonto();
    $arende = agarbyteArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    [$mottagarKonto] = kontoMedMedlem('owner');

    $transfer = agarbyteVantande($container, $konto, $mottagarKonto, $person);

    [$utgang] = agarbyteBekrafta($arende);
    expect($utgang)->toBe(Command::SUCCESS)
        ->and($transfer->refresh()->status)->toBe('revoked');

    $utgang = Artisan::call('estate:revert', [
        'reference' => $arende->reference,
        '--by' => 'Bo Handläggare',
    ]);

    expect($utgang)->toBe(Command::SUCCESS)
        ->and($konto->refresh()->deceased_status)->toBeNull()
        ->and($transfer->refresh()->status)->toBe('revoked');
});

// --- Klart när 6: en rullad bekräftelse rullar tillbaka återkallelsen ----

it('lämnar bytet som pending när bekräftelsen faller i transaktionen', function () {
    [$konto, $person] = agarbyteKonto();
    $arende = agarbyteArende($konto, $person);
    $container = Container::factory()->for($konto, 'account')->create();

    [$mottagarKonto] = kontoMedMedlem('owner');

    $transfer = agarbyteVantande($container, $konto, $mottagarKonto, $person);

    // Säkerhetsloggen skrivs efter återkallelsen och inne i samma
    // transaktion; ett fel där rullar tillbaka båda.
    $sakerhetsloggen = Mockery::mock(RecordSecurityEvent::class);
    $sakerhetsloggen->shouldReceive('handle')->andThrow(new RuntimeException('avbrott'));
    app()->instance(RecordSecurityEvent::class, $sakerhetsloggen);

    expect(fn () => app(ConfirmDeath::class)->handle(
        $arende,
        'Dödsfallsintyg, Skatteverket, 2026-12-01',
        'Anna Handläggare',
    ))->toThrow(RuntimeException::class);

    expect($transfer->refresh()->status)->toBe('pending')
        ->and($konto->refresh()->deceased_status)->not->toBe(Account::DECEASED_STATUS_CONFIRMED)
        ->and(AuditLog::query()
            ->where('action', AuditLog::ACTION_OWNERSHIP_TRANSFER_REVOKED)
            ->count())->toBe(0);
});

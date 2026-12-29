<?php

use App\Models\Account;
use App\Models\Container;
use App\Models\EmailSuppression;
use App\Models\Item;
use App\Models\Passkey;
use App\Models\PendingRegistration;
use App\Models\Plan;
use App\Models\SecurityLog;
use App\Models\Subscription;
use App\Models\TotpRecoveryCode;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Schema;

/*
 * Issue 904 · `support:show`, se [[ADR-0140 Supportens kommandon]] § 1.
 *
 * Utskriften är kontraktet, så proven kör kommandot genom Artisan och läser
 * texten.
 */

/**
 * @return array{int, string}
 */
function supportVisa(string $adress): array
{
    $kod = Artisan::call('support:show', ['email' => $adress]);

    return [$kod, Artisan::output()];
}

/**
 * En användare med ett konto som betalar Pro genom Paddle.
 *
 * @return array{User, Account}
 */
function supportProKund(): array
{
    $user = User::factory()->create(['email' => 'kund@example.com', 'name' => 'Kundens Namn', 'locale' => 'sv_SE']);
    $account = Account::factory()->create(['name' => 'Hemligt Kontonamn']);
    $account->users()->attach($user, ['role' => 'owner']);
    $account->forceFill(['paddle_customer_id' => 'ctm_123', 'founder_price_until' => '2027-06-01 00:00:00'])->save();

    Subscription::factory()->paid()->create([
        'account_id' => $account->id,
        'plan_id' => Plan::query()->where('code', 'pro')->firstOrFail()->id,
        'current_period_end' => '2030-01-02 03:04:00',
        'external_ref' => 'sub_abc123',
    ]);

    return [$user, $account];
}

/**
 * Varje rad i varje tabell.
 *
 * @return array<string, string>
 */
function supportDatabasen(): array
{
    $bild = [];

    foreach (Schema::getTableListing(schemaQualified: false) as $tabell) {
        $bild[$tabell] = DB::table($tabell)->get()->toJson(JSON_INVALID_UTF8_SUBSTITUTE);
    }

    return $bild;
}

it('visar en Pro-kund från Paddle med plan, källa, status och referens', function () {
    [$user, $account] = supportProKund();

    [$kod, $ut] = supportVisa('kund@example.com');

    expect($kod)->toBe(0)
        ->and($ut)->toContain("ulid: {$user->ulid}")
        ->toContain('Valt språk: sv_SE')
        ->toContain('Adressen bekräftad: ja, ')
        ->toContain("Konto {$account->ulid}")
        ->toContain('Roll: owner')
        ->toContain('  Status: active')
        ->toContain('Plan: pro')
        ->toContain('Abonnemangets källa: paid')
        ->toContain('Abonnemangets status: active')
        ->toContain('Perioden slutar: 2030-01-02 03:04 UTC')
        ->toContain('Paddles abonnemang: sub_abc123')
        ->toContain('Paddles kund-id: ctm_123')
        ->toContain('Grundarpris till: 2027-06-01 00:00 UTC')
        ->toContain('Utrymme: 0 B av ')
        ->toContain('Containrar: 0 av ')
        ->toContain('Spärrad för mejl: nej');
});

it('visar inte en referens som inte är ett Paddle-abonnemang', function () {
    [, $account] = supportProKund();
    DB::table('subscription')->where('account_id', $account->id)->update(['external_ref' => 'txn_hemlig']);

    [, $ut] = supportVisa('kund@example.com');

    expect($ut)->toContain('Paddles abonnemang: —')->not->toContain('txn_hemlig');
});

it('visar inloggningen med de fem senaste raderna', function () {
    [$user] = supportProKund();
    $user->forceFill(['totp_confirmed_at' => '2026-03-04 05:06:00'])->save();

    TotpRecoveryCode::query()->create(['user_id' => $user->id, 'code_hash' => 'a', 'used_at' => null]);
    TotpRecoveryCode::query()->create(['user_id' => $user->id, 'code_hash' => 'b', 'used_at' => now()]);
    Passkey::factory()->count(2)->create(['user_id' => $user->id]);

    foreach ([0 => 'aktiv', 1000 => 'utgången'] as $dagar => $id) {
        DB::table(config('session.table'))->insert([
            'id' => $id,
            'user_id' => $user->id,
            'payload' => '',
            'last_activity' => now()->subDays($dagar)->getTimestamp(),
        ]);
    }

    foreach (range(1, 6) as $dag) {
        SecurityLog::factory()->create([
            'user_id' => $user->id,
            'action' => $dag === 6 ? SecurityLog::ACTION_LOGIN_FAILED : SecurityLog::ACTION_LOGIN,
            'device_name' => "Enhet {$dag}",
            'created_at' => "2026-05-0{$dag} 10:00:00",
        ]);
    }

    SecurityLog::factory()->create(['user_id' => $user->id, 'action' => SecurityLog::ACTION_PASSWORD_CHANGED, 'device_name' => 'Annan händelse']);

    [, $ut] = supportVisa('kund@example.com');

    expect($ut)->toContain('Tvåfaktor: på sedan 2026-03-04 05:06 UTC')
        ->toContain('Oanvända återställningskoder: 1')
        ->toContain('Passkeys: 2')
        ->toContain('Aktiva webbsessioner: 1')
        ->toContain('2026-05-06 10:00 UTC · misslyckad · Enhet 6')
        ->toContain('2026-05-02 10:00 UTC · lyckad · Enhet 2')
        ->not->toContain('Enhet 1')
        ->not->toContain('Annan händelse');
});

it('ger samma svar för versaler och blanksteg i adressen', function () {
    supportProKund();

    expect(supportVisa('  KUND@Example.COM '))->toBe(supportVisa('kund@example.com'));
});

it('avvisar ett argument utan snabel-a', function () {
    [$kod, $ut] = supportVisa('kund');

    expect($kod)->toBe(1)->and($ut)->toContain('Ange en e-postadress.');
});

it('säger att en okänd adress saknar användare', function () {
    [$kod, $ut] = supportVisa('ingen@example.com');

    expect($kod)->toBe(1)
        ->and($ut)->toContain('Ingen användare med den adressen.')
        ->toContain('Spärrad för mejl: nej')
        ->not->toContain('registrering');
});

it('nämner en väntande registrering och spärren', function () {
    PendingRegistration::factory()->create(['email' => 'ny@example.com', 'name' => 'Väntande Namn', 'expires_at' => '2030-02-03 04:05:00']);
    EmailSuppression::factory()->create(['email' => 'ny@example.com', 'reason' => EmailSuppression::REASON_SPAM_COMPLAINT]);

    [$kod, $ut] = supportVisa('Ny@example.com');

    expect($kod)->toBe(1)
        ->and($ut)->toContain('En registrering väntar på bekräftelse och går ut 2030-02-03 04:05 UTC.')
        ->toContain('Spärrad för mejl: ja, spam_complaint, ')
        ->not->toContain('Väntande Namn');
});

it('nämner inte en registrering som gått ut', function () {
    PendingRegistration::factory()->create(['email' => 'sen@example.com', 'expires_at' => now()->subMinute()]);

    [$kod, $ut] = supportVisa('sen@example.com');

    expect($kod)->toBe(1)->and($ut)->not->toContain('registrering');
});

it('visar en spärrad adress med skäl och datum', function () {
    supportProKund();
    EmailSuppression::factory()->create(['email' => 'kund@example.com', 'created_at' => '2026-07-08 09:10:00']);

    [, $ut] = supportVisa('kund@example.com');

    expect($ut)->toContain('Spärrad för mejl: ja, hard_bounce, 2026-07-08 09:10 UTC');
});

it('visar aldrig namn, hemligheter eller ip_group', function () {
    [$user, $account] = supportProKund();
    $user->forceFill(['totp_secret' => 'HEMLIGTOTP', 'totp_confirmed_at' => now()])->save();

    $annan = User::factory()->create(['name' => 'Andra Medlemmen', 'email' => 'annan@example.com']);
    $account->users()->attach($annan, ['role' => 'member']);

    $container = Container::factory()->create(['account_id' => $account->id, 'name' => 'Hemlig Container']);
    Item::factory()->create(['container_id' => $container->id, 'name' => 'Hemligt Objekt']);

    $rad = SecurityLog::factory()->create(['user_id' => $user->id]);

    [, $ut] = supportVisa('kund@example.com');

    foreach ([
        'Hemlig Container', 'Hemligt Objekt', 'Hemligt Kontonamn', 'Andra Medlemmen', 'annan@example.com',
        'Kundens Namn', 'HEMLIGTOTP', (string) $user->getRawOriginal('totp_secret'),
        (string) $user->password_hash, (string) $rad->ip_group,
    ] as $hemlighet) {
        expect($hemlighet)->not->toBe('')
            ->and($ut)->not->toContain($hemlighet);
    }
});

it('lämnar databasen oförändrad och gör inga anrop utåt', function () {
    supportProKund();
    EmailSuppression::factory()->create(['email' => 'kund@example.com']);
    PendingRegistration::factory()->create(['email' => 'ny@example.com']);

    Http::preventStrayRequests();
    Http::fake();
    Mail::fake();
    Notification::fake();
    Queue::fake();

    $före = supportDatabasen();

    supportVisa('kund@example.com');
    supportVisa('ny@example.com');

    expect(supportDatabasen())->toBe($före);

    Http::assertNothingSent();
    Mail::assertNothingOutgoing();
    Notification::assertNothingSent();
    Queue::assertNothingPushed();
});

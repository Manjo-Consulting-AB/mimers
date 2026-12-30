<?php

use App\Actions\Voucher\GenerateVoucher;
use App\Console\Menu\CommandRunner;
use App\Models\Account;
use App\Models\Plan;
use App\Models\User;
use App\Models\Voucher;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\PendingCommand;
use Tests\Feature\Menu\CommandRecorder;

use function Pest\Laravel\artisan;

/*
 * Issue 2961 · `php artisan mimers`, se [[ADR-0142 Menyn i terminalen]].
 *
 * De flesta proven byter ut CommandRunner mot en som bara antecknar. Det som
 * prövas är vilket kommando menyn kör och med vad; kommandona har egna prov.
 */

const MENY_START = 'Vad vill du göra?';

const MENY_EPOST = 'kund@example.com';

function menyInspelare(): CommandRecorder
{
    $inspelare = new CommandRecorder;
    app()->instance(CommandRunner::class, $inspelare);

    return $inspelare;
}

function menyInbjudningskod(): Voucher
{
    return app(GenerateVoucher::class)->handle('pro', 30, 1, true, 'Mässan', null)['voucher'];
}

/**
 * Öppnar menyn, svarar i tur och ordning och avslutar.
 *
 * @param  list<array{0: string, 1: mixed}>  $svar
 */
function menyKor(array $svar): PendingCommand
{
    $kommando = artisan('mimers', ['--by' => 'Kim Handläggare']);

    foreach ([...$svar, [MENY_START, 'avsluta']] as [$fraga, $varde]) {
        $kommando->expectsQuestion($fraga, $varde);
    }

    return $kommando->assertExitCode(0);
}

it('kör rätt kommando för kunden', function (array $val, array $vantat) {
    $inspelare = menyInspelare();

    menyKor([
        [MENY_START, 'kund'],
        ['Kundens e-postadress', MENY_EPOST],
        ...$val,
        ['Kund: '.MENY_EPOST, 'tillbaka'],
    ])->run();

    expect($inspelare->calls)->toBe([['support:show', ['email' => MENY_EPOST]], $vantat]);
})->with([
    'visa' => [
        [['Kund: '.MENY_EPOST, 'visa']],
        ['support:show', ['email' => MENY_EPOST]],
    ],
    'släpp' => [
        [['Kund: '.MENY_EPOST, 'slapp']],
        ['support:release-email', ['email' => MENY_EPOST]],
    ],
    'tvåfaktor' => [
        [['Kund: '.MENY_EPOST, 'tvafaktor'], ['Ta också bort personens passkeys?', false]],
        ['support:reset-two-factor', ['email' => MENY_EPOST, '--by' => 'Kim Handläggare']],
    ],
    'tvåfaktor och passkeys' => [
        [['Kund: '.MENY_EPOST, 'tvafaktor'], ['Ta också bort personens passkeys?', true]],
        ['support:reset-two-factor', ['email' => MENY_EPOST, '--by' => 'Kim Handläggare', '--passkeys' => true]],
    ],
]);

it('byter kund utan att gå tillbaka', function () {
    $inspelare = menyInspelare();

    menyKor([
        [MENY_START, 'kund'],
        ['Kundens e-postadress', MENY_EPOST],
        ['Kund: '.MENY_EPOST, 'annan'],
        ['Kundens e-postadress', 'ny@example.com'],
        ['Kund: ny@example.com', 'tillbaka'],
    ])->run();

    expect($inspelare->calls)->toBe([
        ['support:show', ['email' => MENY_EPOST]],
        ['support:show', ['email' => 'ny@example.com']],
    ]);
});

it('listar och skapar inbjudningskoder', function () {
    $plan = Plan::query()->firstOrFail();
    $inspelare = menyInspelare();

    menyKor([
        [MENY_START, 'koder'],
        ['Inbjudningskoder', 'lista'],
        ['Inbjudningskoder', 'skapa'],
        ['Vem eller vad är koden till?', 'Mässan'],
        ['Plan', $plan->code],
        ['Antal dagar planen gäller', '30'],
        ['Hur många konton får lösa in koden?', '5'],
        ['Sista dag att lösa in koden (ÅÅÅÅ-MM-DD)', '2027-02-01'],
        ['Ska koden släppa in nya när registreringen är stängd?', false],
        ['Inbjudningskoder', 'tillbaka'],
    ])->run();

    expect($inspelare->calls)->toBe([
        ['voucher:list', []],
        ['voucher:create', [
            '--label' => 'Mässan',
            '--plan' => $plan->code,
            '--days' => '30',
            '--uses' => '5',
            '--expires' => '2027-02-01',
            '--no-registration' => true,
        ]],
    ]);
});

it('återkallar bara en kod som valts och bekräftats', function (bool $svar) {
    $kod = menyInbjudningskod();
    $inspelare = menyInspelare();

    menyKor([
        [MENY_START, 'koder'],
        ['Inbjudningskoder', 'aterkalla'],
        ['Vilken kod ska återkallas?', $kod->ulid],
        ['Återkalla koden?', $svar],
        ['Inbjudningskoder', 'tillbaka'],
    ])->run();

    expect($inspelare->calls)->toBe($svar ? [['voucher:revoke', ['voucher' => $kod->ulid]]] : []);
})->with([true, false]);

it('erbjuder inte en kod som redan är återkallad', function () {
    menyInbjudningskod()->forceFill(['revoked_at' => now()])->save();
    menyInspelare();

    menyKor([
        [MENY_START, 'koder'],
        ['Inbjudningskoder', 'aterkalla'],
        ['Inbjudningskoder', 'tillbaka'],
    ])->expectsOutputToContain('Det finns ingen kod att återkalla.')->run();
});

it('kör driftens kommandon', function () {
    $inspelare = menyInspelare();

    menyKor([
        [MENY_START, 'drift'],
        ['Drift', 'paddle'],
        ['Drift', 'hjalp'],
        ['Antal dygn bakåt', '14'],
        ['Drift', 'valutor'],
        ['Drift', 'tillbaka'],
    ])->run();

    expect($inspelare->calls)->toBe([
        ['paddle:check', []],
        ['help:feedback', ['--days' => '14']],
        ['costs:report-invalid-currencies', []],
    ]);
});

it('nekar ett ogiltigt namn', function (string $namn) {
    artisan('mimers')
        ->expectsQuestion('Ditt namn', $namn)
        ->expectsOutputToContain('Ange handläggarens namn')
        ->assertExitCode(1);
})->with(['', 'kim@example.com', str_repeat('a', 61)]);

it('visar miljön och namnet', function (string $miljo, string $text) {
    config(['app.env' => $miljo]);

    menyKor([])->expectsOutputToContain($text)->run();
})->with([
    ['production', 'PRODUKTION'],
    ['staging', 'STAGING'],
    ['staging', 'Kim Handläggare'],
]);

it('kommer tillbaka till menyn när ett kommando misslyckas', function () {
    menyInspelare()->exitCode = 1;

    menyKor([
        [MENY_START, 'drift'],
        ['Drift', 'paddle'],
        ['Drift', 'tillbaka'],
    ])->expectsOutputToContain('paddle:check gick inte igenom.')->run();
});

it('kommer tillbaka till menyn när ett kommando kastar', function () {
    Exceptions::fake();
    menyInspelare()->throws = new RuntimeException('Paddle svarar inte');

    menyKor([
        [MENY_START, 'drift'],
        ['Drift', 'paddle'],
        ['Drift', 'tillbaka'],
    ])->expectsOutputToContain('Paddle svarar inte')->run();

    Exceptions::assertReported(RuntimeException::class);
});

it('låter kommandot ställa sin egen fråga', function () {
    $person = User::factory()->create(['email' => MENY_EPOST]);
    Account::factory()->create()->users()->attach($person, ['role' => 'owner']);
    $person->forceFill(['totp_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP', 'totp_confirmed_at' => now()])->save();

    menyKor([
        [MENY_START, 'kund'],
        ['Kundens e-postadress', MENY_EPOST],
        ['Kund: '.MENY_EPOST, 'tvafaktor'],
        ['Ta också bort personens passkeys?', false],
        ['Skriv personens hela e-postadress för att stänga av tvåfaktorn', 'fel@example.com'],
        ['Kund: '.MENY_EPOST, 'tillbaka'],
    ])->run();

    expect($person->refresh()->totp_confirmed_at)->not->toBeNull();
});

it('kräver en terminal', function () {
    expect(Artisan::call('mimers', ['--no-interaction' => true]))->toBe(1)
        ->and(Artisan::output())->toContain('Menyn kräver en terminal.');
});

it('når aldrig kommandon som ska köras för hand, och skickar aldrig --force', function () {
    $kod = collect([app_path('Console/Commands/MimersMenu.php'), ...glob(app_path('Console/Menu/*.php')) ?: []])
        ->map(fn (string $fil): string => (string) file_get_contents($fil))
        ->implode("\n");

    expect($kod)->not->toContain('security:revoke-all')
        ->not->toContain('owners:notify')
        ->not->toContain('changelog:announce')
        ->not->toContain('testkonto:skapa')
        ->not->toContain('--force');
});

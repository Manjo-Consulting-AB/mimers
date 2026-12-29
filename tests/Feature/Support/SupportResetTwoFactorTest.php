<?php

use App\Models\Account;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\TotpRecoveryCode;
use App\Models\User;
use App\Notifications\TwoFactorResetNotification;
use App\Support\Auth\RecoveryCodeBroker;
use Illuminate\Contracts\Notifications\Dispatcher;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

use function Pest\Laravel\artisan;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\post;

/*
 * Issue 2928 · `support:reset-two-factor`, se [[ADR-0140 Supportens kommandon]]
 * § 3 och § 4.
 */

const SUPPORTATERSTALL_FRAGA = 'Skriv personens hela e-postadress för att stänga av tvåfaktorn';

const SUPPORTATERSTALL_VARNING = 'Varning: adressen eller lösenordet är nyligen bytt. Det kan vara någon annan som skriver.';

/**
 * En ägare med bekräftad tvåfaktor, återställningskoder, en passkey, en
 * session och en remember-token.
 */
function supportaterstallPerson(string $epost = 'kund@example.com', string $locale = 'en_GB'): User
{
    $user = User::factory()->create(['email' => $epost, 'locale' => $locale]);
    Account::factory()->create()->users()->attach($user, ['role' => 'owner']);
    $user->forceFill([
        'totp_secret' => 'JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP',
        'totp_confirmed_at' => now(),
        'remember_token' => Str::random(60),
    ])->save();
    RecoveryCodeBroker::generate($user);
    Passkey::factory()->create(['user_id' => $user->id]);

    DB::table('sessions')->insert([
        'id' => Str::random(40),
        'user_id' => $user->id,
        'payload' => '',
        'last_activity' => time(),
    ]);

    return $user;
}

/** @return array<string, mixed> */
function supportaterstallLage(User $user): array
{
    return [
        'user' => (array) DB::table('user')->where('id', $user->id)->first(),
        'koder' => TotpRecoveryCode::query()->where('user_id', $user->id)->count(),
        'passkeys' => Passkey::query()->where('user_id', $user->id)->count(),
        'sessioner' => DB::table('sessions')->where('user_id', $user->id)->count(),
        'logg' => SecurityLog::query()->count(),
    ];
}

/** Kör kommandot med rätt bekräftelse. */
function supportaterstallKor(string $epost = 'kund@example.com', bool $passkeys = false): void
{
    artisan('support:reset-two-factor', ['email' => $epost, '--by' => 'Kim Handläggare', '--passkeys' => $passkeys])
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, $epost)
        ->assertExitCode(0);
}

beforeEach(fn () => Notification::fake());

it('låter personen logga in med lösenord utan kod och tar bort de gamla koderna', function () {
    $user = supportaterstallPerson();

    supportaterstallKor();

    $user->refresh();
    expect($user->totp_secret)->toBeNull()
        ->and($user->totp_confirmed_at)->toBeNull()
        ->and(TotpRecoveryCode::query()->where('user_id', $user->id)->count())->toBe(0);

    post('/login', ['email' => 'kund@example.com', 'password' => 'password'])->assertSessionHasNoErrors();
    assertAuthenticatedAs($user);
});

it('tar bort personens sessioner och remember_token men inte en annans', function () {
    $user = supportaterstallPerson();
    $annan = supportaterstallPerson('annan@example.com');
    $fore = supportaterstallLage($annan);

    supportaterstallKor();

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0)
        ->and($user->fresh()->remember_token)->toBeNull()
        ->and(supportaterstallLage($annan))->toBe([...$fore, 'logg' => 1]);
});

it('behåller passkeys utan --passkeys och raderar dem med', function (bool $flagga, int $kvar) {
    $user = supportaterstallPerson();

    supportaterstallKor(passkeys: $flagga);

    expect($user->passkeys()->count())->toBe($kvar)
        ->and(SecurityLog::query()->sole()->meta['passkeys_removed'])->toBe(1 - $kvar);
})->with([
    'utan' => [false, 1],
    'med' => [true, 0],
]);

it('tar bort passkeys för den som har passkey men ingen tvåfaktor', function () {
    $user = supportaterstallPerson();
    $user->forceFill(['totp_secret' => null, 'totp_confirmed_at' => null])->save();

    supportaterstallKor(passkeys: true);

    expect($user->passkeys()->count())->toBe(0);
});

it('skriver en enda loggrad med handläggarens namn och utan adress', function () {
    $user = supportaterstallPerson();

    supportaterstallKor();

    $rad = SecurityLog::query()->sole();
    expect($rad->action)->toBe('auth.two_factor_reset')
        ->and($rad->user_id)->toBe($user->id)
        ->and($rad->meta)->toBe(['by' => 'Kim Handläggare', 'passkeys_removed' => 0])
        ->and($rad->toJson())->not->toContain('@');
});

it('slår upp adressen trimmad och i gemener', function () {
    $user = supportaterstallPerson();

    artisan('support:reset-two-factor', ['email' => '  Kund@Example.COM ', '--by' => 'Kim'])
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, 'kund@example.com')
        ->assertExitCode(0);

    expect($user->fresh()->totp_confirmed_at)->toBeNull();
});

it('visar personen före frågan och säger vad som inte ändrats efteråt', function () {
    $user = supportaterstallPerson();

    artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => 'Kim'])
        ->expectsOutput("ulid: {$user->ulid}")
        ->expectsOutput('Passkeys: 1')
        ->expectsOutput('Kommandot kan inte kontrollera vem personen är. Fortsätt bara när identiteten är styrkt.')
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, 'kund@example.com')
        ->expectsOutput('En delad container som kräver tvåfaktor når personen inte förrän tvåfaktorn är på igen, eller vid inloggning med passkey.')
        ->expectsOutput('API-token och anslutna agenter är inte ändrade.')
        ->assertExitCode(0);
});

it('skickar mejlet till personens adress på personens språk med tabellens texter', function (string $locale, string $amne, string $rad, string $inteDu) {
    config(['support.address' => 'hjalp@example.com']);
    $user = supportaterstallPerson(locale: $locale);

    supportaterstallKor();

    Notification::assertSentToTimes($user, TwoFactorResetNotification::class, 1);
    Notification::assertSentTo($user, TwoFactorResetNotification::class, function ($notis, array $kanaler, User $till, ?string $sprak) use ($amne, $rad, $inteDu) {
        app()->setLocale($sprak ?? $till->preferredLocale());
        $mejl = $notis->toMail($till);

        return $kanaler === ['mail']
            && $till->routeNotificationFor('mail') === 'kund@example.com'
            && $mejl->subject === $amne
            && $mejl->introLines === [$rad, $inteDu];
    });
})->with([
    'engelska' => [
        'en_GB',
        'Two-factor authentication was turned off by support',
        'At your request, Mimers Support turned off two-factor authentication for your account. You have been logged out everywhere. Log in and turn it on again under Settings → Security.',
        'If you did not ask for this, write to hjalp@example.com right away and change your password.',
    ],
    'svenska' => [
        'sv_SE',
        'Supporten har stängt av din tvåfaktorsinloggning',
        'På din begäran har Mimers support stängt av tvåfaktorsinloggningen för ditt konto. Du är utloggad överallt. Logga in och slå på den igen under Inställningar → Säkerhet.',
        'Om du inte har bett om detta, skriv till hjalp@example.com direkt och byt lösenord.',
    ],
]);

it('ändrar inget vid fel adress i bekräftelsen', function (string $svar) {
    $user = supportaterstallPerson();
    $fore = supportaterstallLage($user);

    artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => 'Kim', '--passkeys' => true])
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, $svar)
        ->assertExitCode(1);

    expect(supportaterstallLage($user))->toBe($fore);
    Notification::assertNothingSent();
})->with(['annan@example.com', 'ja', '']);

it('ändrar inget utan ett giltigt --by', function (?string $by) {
    $user = supportaterstallPerson();
    $fore = supportaterstallLage($user);

    artisan('support:reset-two-factor', array_filter(['email' => 'kund@example.com', '--by' => $by], fn ($v) => $v !== null))
        ->assertExitCode(1);

    expect(supportaterstallLage($user))->toBe($fore);
    Notification::assertNothingSent();
})->with([
    'saknas' => [null],
    'blankt' => ['   '],
    'för långt' => [str_repeat('å', 61)],
    'adress' => ['kim@example.com'],
]);

it('tar emot ett --by på 60 tecken', function () {
    supportaterstallPerson();

    artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => str_repeat('å', 60)])
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, 'kund@example.com')
        ->assertExitCode(0);
});

it('ger exit 1 för en okänd adress', function () {
    $user = supportaterstallPerson();
    $fore = supportaterstallLage($user);

    artisan('support:reset-two-factor', ['email' => 'ingen@example.com', '--by' => 'Kim'])
        ->assertExitCode(1);

    expect(supportaterstallLage($user))->toBe($fore);
    Notification::assertNothingSent();
});

it('vägrar när tvåfaktorn inte är bekräftad', function (bool $flagga) {
    $user = supportaterstallPerson();
    // Med flaggan krävs dessutom att passkey saknas för att det ska vägras.
    $user->forceFill(['totp_confirmed_at' => null])->save();
    if ($flagga) {
        $user->passkeys()->delete();
    }
    $fore = supportaterstallLage($user);

    artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => 'Kim', '--passkeys' => $flagga])
        ->assertExitCode(1);

    expect(supportaterstallLage($user))->toBe($fore);
    Notification::assertNothingSent();
})->with([false, true]);

it('vägrar när ett dödsfall är anmält på ett konto personen äger', function (string $status) {
    $user = supportaterstallPerson();
    $user->accounts()->firstOrFail()->forceFill(['deceased_status' => $status])->save();
    $fore = supportaterstallLage($user);

    artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => 'Kim'])
        ->assertExitCode(1);

    expect(supportaterstallLage($user))->toBe($fore);
    Notification::assertNothingSent();
})->with([Account::DECEASED_STATUS_REPORTED, Account::DECEASED_STATUS_CONFIRMED]);

it('varnar bara när adressen eller lösenordet är bytt inom 30 dagar', function (?string $handelse, int $dagar, bool $varnar) {
    $user = supportaterstallPerson();

    if ($handelse !== null) {
        SecurityLog::factory()->create(['user_id' => $user->id, 'action' => $handelse, 'created_at' => now()->subDays($dagar)]);
    }

    $korning = artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => 'Kim'])
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, 'nej');

    $varnar
        ? $korning->expectsOutput(SUPPORTATERSTALL_VARNING)
        : $korning->doesntExpectOutput(SUPPORTATERSTALL_VARNING);

    $korning->assertExitCode(1);
})->with([
    'ny adress' => [SecurityLog::ACTION_EMAIL_CHANGED, 29, true],
    'nytt lösenord' => [SecurityLog::ACTION_PASSWORD_CHANGED, 1, true],
    'gammal adress' => [SecurityLog::ACTION_EMAIL_CHANGED, 31, false],
    'gammalt lösenord' => [SecurityLog::ACTION_PASSWORD_CHANGED, 31, false],
    'inget byte' => [null, 0, false],
]);

it('låter ändringen stå och säger till när mejlet inte går iväg', function () {
    Exceptions::fake();
    $user = supportaterstallPerson();

    $avsandare = Mockery::mock(Dispatcher::class);
    $avsandare->shouldReceive('send')->andThrow(new RuntimeException('smtp nere'));
    app()->instance(Dispatcher::class, $avsandare);
    Notification::swap($avsandare);

    artisan('support:reset-two-factor', ['email' => 'kund@example.com', '--by' => 'Kim'])
        ->expectsQuestion(SUPPORTATERSTALL_FRAGA, 'kund@example.com')
        ->expectsOutput('Mejlet gick inte iväg. Ändringen står kvar.')
        ->assertExitCode(0);

    expect($user->fresh()->totp_confirmed_at)->toBeNull()
        ->and(SecurityLog::query()->count())->toBe(1);
    Exceptions::assertReported(RuntimeException::class);
});

it('nås inte av någon rutt', function () {
    foreach (Route::getRoutes()->getRoutes() as $rutt) {
        expect($rutt->getActionName())->not->toContain('ResetTwoFactor');
    }

    $anropare = collect(File::allFiles(app_path('Http')))
        ->filter(fn ($fil) => preg_match('/ResetTwoFactor|reset-two-factor/', $fil->getContents()) === 1);

    expect($anropare)->toBeEmpty();
});

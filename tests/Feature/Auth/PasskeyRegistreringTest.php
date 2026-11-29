<?php

use App\Actions\Auth\Passkey\BeginPasskeyRegistration;
use App\Actions\Privacy\CollectPersonData;
use App\Actions\User\DeleteUser;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\PasskeyAddedNotification;
use Illuminate\Support\Facades\Notification;
use PragmaRX\Google2FA\Google2FA;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\deleteJson;
use function Pest\Laravel\get;
use function Pest\Laravel\patchJson;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;

/*
 * Issue 549 · Passkeys på säkerhetssidan, se [[ADR-0105 Passkeys]] § 1 och § 4,
 * App\Http\Controllers\Settings\PasskeyController och
 * App\Actions\Auth\Passkey\*.
 *
 * Varje "Klart när"-punkt i issuen motsvaras av ett namngivet test här.
 *
 * **Mjukvaruautentiseraren.** Proven kör hela ceremonin mot
 * `web-auth/webauthn-lib` utan webbläsare: `passkeySvar()` bygger det en
 * enhet svarar med — clientDataJSON och ett attestationsobjekt med formatet
 * `none` — från en fast P-256-nyckel (koordinaterna nedan). Bibliotekets
 * kontroller är alltså de riktiga; det som är påhittat är bara enheten.
 *
 * Hjälparna heter passkey* — Pests funktioner är globala och hela sviten körs
 * i en process.
 */

const PASSKEY_X = 'f768aa20d4be44c1d50866867c89902802145619dbce23d60fe34862fb1f1c02';
const PASSKEY_Y = '3f9643e5ed234a332875936f446830458f70f5215d63a77e6cce11061b2c759e';

function passkeyB64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function passkeyUnB64(string $text): string
{
    return base64_decode(strtr($text, '-_', '+/'));
}

/** CBOR: längdhuvud för major type $major. */
function passkeyCborHuvud(int $major, int $length): string
{
    return match (true) {
        $length < 24 => chr(($major << 5) | $length),
        $length < 256 => chr(($major << 5) | 24).chr($length),
        default => chr(($major << 5) | 25).pack('n', $length),
    };
}

function passkeyCborInt(int $value): string
{
    return $value >= 0
        ? passkeyCborHuvud(0, $value)
        : passkeyCborHuvud(1, -1 - $value);
}

function passkeyCborBytes(string $bytes): string
{
    return passkeyCborHuvud(2, strlen($bytes)).$bytes;
}

function passkeyCborText(string $text): string
{
    return passkeyCborHuvud(3, strlen($text)).$text;
}

/**
 * Det en enhet svarar med.
 *
 * @param  array<string, mixed>  $options  Svaret från /options.
 * @param  array<string, mixed>  $avvikelse  Vad provet vill göra fel: `challenge`,
 *                                           `origin`, `flags` (bitar att sätta), `credentialId`.
 * @return array<string, mixed>
 */
function passkeySvar(array $options, array $avvikelse = []): array
{
    $credentialId = $avvikelse['credentialId'] ?? str_repeat("\x07", 32);
    $flags = $avvikelse['flags'] ?? (0x01 | 0x04 | 0x40);

    $cose = chr(0xA5)
        .passkeyCborInt(1).passkeyCborInt(2)
        .passkeyCborInt(3).passkeyCborInt(-7)
        .passkeyCborInt(-1).passkeyCborInt(1)
        .passkeyCborInt(-2).passkeyCborBytes(hex2bin(PASSKEY_X))
        .passkeyCborInt(-3).passkeyCborBytes(hex2bin(PASSKEY_Y));

    $authData = hash('sha256', parse_url((string) config('app.url'), PHP_URL_HOST), true)
        .chr($flags)
        .pack('N', 0)
        .str_repeat("\x00", 16)
        .pack('n', strlen($credentialId))
        .$credentialId
        .$cose;

    $attestation = chr(0xA3)
        .passkeyCborText('fmt').passkeyCborText('none')
        .passkeyCborText('attStmt').chr(0xA0)
        .passkeyCborText('authData').passkeyCborBytes($authData);

    $clientData = json_encode([
        'type' => 'webauthn.create',
        'challenge' => $avvikelse['challenge'] ?? $options['challenge'],
        'origin' => $avvikelse['origin'] ?? rtrim((string) config('app.url'), '/'),
        'crossOrigin' => false,
    ]);

    return [
        'id' => passkeyB64($credentialId),
        'rawId' => passkeyB64($credentialId),
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => passkeyB64($clientData),
            'attestationObject' => passkeyB64($attestation),
            'transports' => ['internal'],
        ],
        'clientExtensionResults' => (object) [],
    ];
}

/** Begär alternativ som `$user` och returnerar dem. @return array<string, mixed> */
function passkeyAlternativ(User $user, array $body = []): array
{
    actingAs($user);

    return postJson('/settings/security/passkeys/options', $body)->assertOk()->json();
}

function passkeySpara(array $svar, string $namn = 'Bärbar dator')
{
    return postJson('/settings/security/passkeys', ['name' => $namn, 'credential' => $svar]);
}

// --- Att lägga till ------------------------------------------------------

it('kör hela ceremonin med en mjukvaruautentiserare och sparar raden', function () {
    Notification::fake();
    $user = User::factory()->create();

    $options = passkeyAlternativ($user);

    expect($options['authenticatorSelection']['residentKey'])->toBe('required')
        ->and($options['authenticatorSelection']['userVerification'])->toBe('required')
        ->and($options['rp']['id'])->toBe(parse_url((string) config('app.url'), PHP_URL_HOST));

    passkeySpara(passkeySvar($options))->assertCreated();

    $rad = Passkey::query()->where('user_id', $user->id)->sole();

    expect($rad->name)->toBe('Bärbar dator')
        ->and($rad->credential_id)->toBe(passkeyB64(str_repeat("\x07", 32)))
        ->and($rad->public_key)->not->toBe('')
        ->and($rad->sign_count)->toBe(0)
        ->and($rad->transports)->toBe(['internal'])
        ->and(strlen($rad->ulid))->toBe(26);
});

it('avvisar ett svar med fel challenge och sparar ingenting', function () {
    Notification::fake();
    $user = User::factory()->create();
    $options = passkeyAlternativ($user);

    passkeySpara(passkeySvar($options, ['challenge' => passkeyB64(random_bytes(32))]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.registration_failed');

    expect(Passkey::query()->count())->toBe(0);
    Notification::assertNothingSent();
});

it('avvisar ett svar med fel origin och sparar ingenting', function () {
    $user = User::factory()->create();
    $options = passkeyAlternativ($user);

    passkeySpara(passkeySvar($options, ['origin' => 'https://staging.example.org']))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.registration_failed');

    expect(Passkey::query()->count())->toBe(0);
});

it('avvisar ett svar utan användarverifiering och sparar ingenting', function () {
    $user = User::factory()->create();
    $options = passkeyAlternativ($user);

    // Närvaro och attesterad data, men inte UV-biten (0x04).
    passkeySpara(passkeySvar($options, ['flags' => 0x01 | 0x40]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.registration_failed');

    expect(Passkey::query()->count())->toBe(0);
});

it('avvisar ett svar när challengen har gått ut och sparar ingenting', function () {
    $user = User::factory()->create();
    $options = passkeyAlternativ($user);

    travel(6)->minutes();

    passkeySpara(passkeySvar($options))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.challenge_expired');

    expect(Passkey::query()->count())->toBe(0);
});

it('en challenge går bara att använda en gång', function () {
    $user = User::factory()->create();
    $options = passkeyAlternativ($user);
    $svar = passkeySvar($options);

    passkeySpara($svar)->assertCreated();

    passkeySpara(passkeySvar($options, ['credentialId' => str_repeat("\x08", 32)]))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.challenge_missing');

    expect(Passkey::query()->count())->toBe(1);
});

it('har kontot TOTP avvisas en begäran om alternativ utan giltig kod', function () {
    [$user, $secret] = [null, null];
    $user = User::factory()->create();
    $secret = (new Google2FA)->generateSecretKey();
    $user->totp_secret = $secret;
    $user->totp_confirmed_at = now();
    $user->save();
    actingAs($user);

    postJson('/settings/security/passkeys/options')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'auth.totp_required');

    postJson('/settings/security/passkeys/options', ['code' => '000000'])
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'auth.totp_invalid');

    expect(session()->has(BeginPasskeyRegistration::SESSION_KEY))->toBeFalse();

    postJson('/settings/security/passkeys/options', ['code' => totpKodFör($secret)])->assertOk();
});

it('avvisar den elfte passkeyn', function () {
    $user = User::factory()->create();
    Passkey::factory()->count(10)->for($user)->create();
    actingAs($user);

    postJson('/settings/security/passkeys/options')
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.limit_reached');

    expect(Passkey::query()->where('user_id', $user->id)->count())->toBe(10);
});

it('taket prövas också när svaret kommer, så att två flikar inte tar sig förbi', function () {
    $user = User::factory()->create();
    Passkey::factory()->count(9)->for($user)->create();
    $options = passkeyAlternativ($user);

    Passkey::factory()->for($user)->create();

    passkeySpara(passkeySvar($options))
        ->assertStatus(422)
        ->assertJsonPath('error.code', 'passkey.limit_reached');

    expect(Passkey::query()->where('user_id', $user->id)->count())->toBe(10);
});

// --- Ta bort och byta namn ----------------------------------------------

it('byter namn på en egen passkey', function () {
    $user = User::factory()->create();
    $passkey = Passkey::factory()->for($user)->create(['name' => 'Gammalt']);
    actingAs($user);

    patchJson("/settings/security/passkeys/{$passkey->ulid}", ['name' => 'Nytt'])
        ->assertOk()
        ->assertJsonPath('passkey.name', 'Nytt');

    expect($passkey->fresh()->name)->toBe('Nytt');
});

it('avvisar ett namn över 60 tecken', function () {
    $user = User::factory()->create();
    $passkey = Passkey::factory()->for($user)->create(['name' => 'Gammalt']);
    actingAs($user);

    patchJson("/settings/security/passkeys/{$passkey->ulid}", ['name' => str_repeat('a', 61)])
        ->assertStatus(422);

    expect($passkey->fresh()->name)->toBe('Gammalt');
});

it('tar bort en egen passkey och skriver auth.passkey_removed utan nyckelmaterial', function () {
    $user = User::factory()->create();
    $passkey = Passkey::factory()->for($user)->create(['name' => 'Telefonen']);
    actingAs($user);

    deleteJson("/settings/security/passkeys/{$passkey->ulid}")->assertNoContent();

    expect(Passkey::query()->count())->toBe(0);

    $logg = SecurityLog::query()->where('action', 'auth.passkey_removed')->sole();

    expect($logg->user_id)->toBe($user->id)
        ->and($logg->meta)->toBe(['name' => 'Telefonen'])
        ->and(json_encode($logg->getAttributes()))->not->toContain($passkey->credential_id);
});

it('ger 404 när någon byter namn på eller tar bort en annans passkey', function () {
    $ägare = User::factory()->create();
    $främling = User::factory()->create();
    $passkey = Passkey::factory()->for($ägare)->create(['name' => 'Hennes']);
    actingAs($främling);

    patchJson("/settings/security/passkeys/{$passkey->ulid}", ['name' => 'Min'])->assertNotFound();
    deleteJson("/settings/security/passkeys/{$passkey->ulid}")->assertNotFound();

    expect($passkey->fresh()->name)->toBe('Hennes')
        ->and(SecurityLog::query()->where('action', 'auth.passkey_removed')->count())->toBe(0);
});

// --- Spåren --------------------------------------------------------------

it('skriver auth.passkey_added med namnet och skickar mejlet', function () {
    Notification::fake();
    $user = User::factory()->create();
    $options = passkeyAlternativ($user);

    passkeySpara(passkeySvar($options), 'Kontorets nyckel')->assertCreated();

    $logg = SecurityLog::query()->where('action', 'auth.passkey_added')->sole();

    expect($logg->user_id)->toBe($user->id)
        ->and($logg->meta)->toBe(['name' => 'Kontorets nyckel'])
        ->and(json_encode($logg->getAttributes()))->not->toContain(passkeyB64(str_repeat("\x07", 32)));

    Notification::assertSentTo($user, PasskeyAddedNotification::class, function (PasskeyAddedNotification $n) use ($user) {
        $mejl = $n->toMail($user);

        return $n->via($user) === ['mail']
            && str_contains(implode(' ', $mejl->introLines), 'Kontorets nyckel');
    });
});

// --- Kontots livscykel ---------------------------------------------------

it('DeleteUser raderar personens passkeys', function () {
    $user = User::factory()->create();
    $annan = User::factory()->create();
    Passkey::factory()->count(2)->for($user)->create();
    $kvar = Passkey::factory()->for($annan)->create();

    app(DeleteUser::class)->handle($user, confirmedWarnings: true);

    expect(Passkey::query()->where('user_id', $user->id)->count())->toBe(0)
        ->and(Passkey::query()->whereKey($kvar->id)->exists())->toBeTrue();
});

it('CollectPersonData tar med namn och tider men inte nyckelmaterialet', function () {
    $user = User::factory()->create();
    $passkey = Passkey::factory()->for($user)->create(['name' => 'Telefonen', 'last_used_at' => now()]);

    $data = app(CollectPersonData::class)->collect($user->id);

    expect($data['passkey'])->toHaveCount(1)
        ->and(array_keys($data['passkey'][0]))->toBe(['name', 'created_at', 'last_used_at'])
        ->and($data['passkey'][0]['name'])->toBe('Telefonen')
        ->and(json_encode($data))->not->toContain($passkey->credential_id)
        ->and(json_encode($data))->not->toContain($passkey->aaguid);
});

it('säkerhetssidan listar personens passkeys utan nyckelmaterial', function () {
    $user = User::factory()->create();
    $passkey = Passkey::factory()->for($user)->create(['name' => 'Telefonen']);
    Passkey::factory()->create(['name' => 'Främlingens']);
    actingAs($user);

    $svar = get('/settings/security')->assertOk();
    $props = $svar->viewData('page')['props'];

    expect($props['passkeys'])->toHaveCount(1)
        ->and($props['passkeys'][0]['name'])->toBe('Telefonen')
        ->and(array_keys($props['passkeys'][0]))->toBe(['ulid', 'name', 'created_at', 'last_used_at'])
        ->and(json_encode($props['passkeys']))->not->toContain($passkey->credential_id);
});

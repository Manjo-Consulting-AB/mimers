<?php

use App\Actions\Security\RecordSecurityEvent;
use App\Models\Passkey;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\NewSignInNotification;
use App\Support\Security\DeviceCookie;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use PragmaRX\Google2FA\Google2FA;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\postJson;
use function Pest\Laravel\travel;
use function Pest\Laravel\withCredentials;

/*
 * Issue 550 · Inloggning med passkey, se [[ADR-0105 Passkeys]] § 2,
 * App\Http\Controllers\Auth\PasskeyLoginController och
 * App\Actions\Auth\Passkey\*.
 *
 * **Mjukvaruautentiseraren.** Som i PasskeyRegistreringTest (issue 549) kör
 * proven den riktiga ceremonin mot `web-auth/webauthn-lib` utan webbläsare.
 * Där räckte en publik nyckel; en inloggning måste signeras, så här skapas en
 * egen P-256-nyckel per prov och passkeyn läggs in med dess COSE-kodade
 * publika del. Hjälparna heter inloggPasskey* — Pests funktioner är globala.
 */

function inloggPasskeyB64(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function inloggPasskeyCbor(int $major, int $length): string
{
    return match (true) {
        $length < 24 => chr(($major << 5) | $length),
        $length < 256 => chr(($major << 5) | 24).chr($length),
        default => chr(($major << 5) | 25).pack('n', $length),
    };
}

function inloggPasskeyInt(int $value): string
{
    return $value >= 0 ? inloggPasskeyCbor(0, $value) : inloggPasskeyCbor(1, -1 - $value);
}

function inloggPasskeyBytes(string $bytes): string
{
    return inloggPasskeyCbor(2, strlen($bytes)).$bytes;
}

/**
 * En "enhet": nyckeln och passkeyn som hör till den.
 *
 * @return array{key: OpenSSLAsymmetricKey, credentialId: string, passkey: Passkey}
 */
function inloggPasskeyEnhet(?User $user = null, int $signCount = 0): array
{
    $user ??= User::factory()->create();
    $key = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($key)['ec'];

    $cose = chr(0xA5)
        .inloggPasskeyInt(1).inloggPasskeyInt(2)
        .inloggPasskeyInt(3).inloggPasskeyInt(-7)
        .inloggPasskeyInt(-1).inloggPasskeyInt(1)
        .inloggPasskeyInt(-2).inloggPasskeyBytes(str_pad($details['x'], 32, "\0", STR_PAD_LEFT))
        .inloggPasskeyInt(-3).inloggPasskeyBytes(str_pad($details['y'], 32, "\0", STR_PAD_LEFT));

    $credentialId = random_bytes(32);

    $passkey = Passkey::factory()->create([
        'user_id' => $user->id,
        'credential_id' => inloggPasskeyB64($credentialId),
        'public_key' => $cose,
        'sign_count' => $signCount,
    ]);

    return ['key' => $key, 'credentialId' => $credentialId, 'passkey' => $passkey];
}

/** Alternativen, som en besökare utan konto i sessionen ber om dem. @return array<string, mixed> */
function inloggPasskeyAlternativ(): array
{
    return postJson('/login/passkey/options')->assertOk()->json();
}

/**
 * Det enheten svarar med.
 *
 * @param  array{key: OpenSSLAsymmetricKey, credentialId: string, passkey: Passkey}  $enhet
 * @param  array<string, mixed>  $options
 * @param  array<string, mixed>  $avvikelse  `challenge`, `origin`, `counter`, `flags`, `credentialId`.
 * @return array<string, mixed>
 */
function inloggPasskeySvar(array $enhet, array $options, array $avvikelse = []): array
{
    $user = User::query()->findOrFail($enhet['passkey']->user_id);

    $authData = hash('sha256', parse_url((string) config('app.url'), PHP_URL_HOST), true)
        .chr($avvikelse['flags'] ?? (0x01 | 0x04))
        .pack('N', $avvikelse['counter'] ?? 1);

    $clientData = json_encode([
        'type' => 'webauthn.get',
        'challenge' => $avvikelse['challenge'] ?? $options['challenge'],
        'origin' => $avvikelse['origin'] ?? rtrim((string) config('app.url'), '/'),
        'crossOrigin' => false,
    ]);

    openssl_sign($authData.hash('sha256', $clientData, true), $signature, $enhet['key'], OPENSSL_ALGO_SHA256);

    $id = $avvikelse['credentialId'] ?? $enhet['credentialId'];

    return [
        'id' => inloggPasskeyB64($id),
        'rawId' => inloggPasskeyB64($id),
        'type' => 'public-key',
        'response' => [
            'clientDataJSON' => inloggPasskeyB64($clientData),
            'authenticatorData' => inloggPasskeyB64($authData),
            'signature' => inloggPasskeyB64($signature),
            'userHandle' => inloggPasskeyB64($user->ulid),
        ],
        'clientExtensionResults' => (object) [],
    ];
}

function inloggPasskeyLogga(array $svar)
{
    return postJson('/login/passkey', ['credential' => $svar]);
}

// --- Lyckad inloggning -----------------------------------------------------

it('loggar in rätt användare utan TOTP, även när kontot har TOTP', function () {
    $user = User::factory()->create(['password_hash' => 'ratt-losenord']);
    $google = new Google2FA;
    $user->forceFill([
        'totp_secret' => $google->generateSecretKey(),
        'totp_confirmed_at' => now(),
    ])->save();
    $enhet = inloggPasskeyEnhet($user);
    $andra = inloggPasskeyEnhet();

    $options = inloggPasskeyAlternativ();

    expect($options['allowCredentials'] ?? [])->toBe([])
        ->and($options['userVerification'])->toBe('required');

    inloggPasskeyLogga(inloggPasskeySvar($enhet, $options))
        ->assertOk()
        ->assertJsonPath('redirect', route('dashboard'));

    assertAuthenticatedAs($user);
    expect($andra['passkey']->fresh()->last_used_at)->toBeNull();
});

it('markerar sessionen med auth.method = passkey och uppdaterar last_used_at och sign_count', function () {
    $enhet = inloggPasskeyEnhet(signCount: 3);

    $options = inloggPasskeyAlternativ();

    inloggPasskeyLogga(inloggPasskeySvar($enhet, $options, ['counter' => 9]))->assertOk();

    expect(session('auth.method'))->toBe('passkey');

    $rad = $enhet['passkey']->fresh();
    expect($rad->sign_count)->toBe(9)
        ->and($rad->last_used_at)->not->toBeNull();
});

it('regenererar sessionen vid inloggningen', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();
    $före = session()->getId();

    inloggPasskeyLogga(inloggPasskeySvar($enhet, $options))->assertOk();

    expect(session()->getId())->not->toBe($före);
});

/*
 * M126 · 623 · [[ADR-0116 Känd webbläsare och Kom ihåg mig]] § 4–§ 5:
 * *Remember me* gäller också passkey-vägen, och kakan lever i 30 dygn.
 */
it('sätter en remember-kaka i 30 dagar när remember skickas med', function () {
    $enhet = inloggPasskeyEnhet();
    $user = User::query()->findOrFail($enhet['passkey']->user_id);
    $options = inloggPasskeyAlternativ();

    $response = postJson('/login/passkey', [
        'credential' => inloggPasskeySvar($enhet, $options),
        'remember' => true,
    ])->assertOk();

    $namn = 'remember_web_'.sha1(SessionGuard::class);
    $kaka = $response->getCookie($namn);

    expect($response->getCookie($namn, false))->not->toBeNull()
        ->and($kaka)->not->toBeNull()
        ->and(config('auth.guards.web.remember'))->toBe(43200)
        ->and($user->fresh()->remember_token)->not->toBeNull();

    $förväntad = now()->addMinutes(43200)->getTimestamp();
    expect(abs($kaka->getExpiresTime() - $förväntad))->toBeLessThan(120);
});

it('sätter ingen remember-kaka utan remember', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    $response = postJson('/login/passkey', ['credential' => inloggPasskeySvar($enhet, $options)])->assertOk();

    expect($response->getCookie('remember_web_'.sha1(SessionGuard::class), false))->toBeNull();
});

it('skriver auth.login med sättet passkey och anropar NotifyNewSignIn', function () {
    Notification::fake();
    $enhet = inloggPasskeyEnhet();
    $user = User::query()->findOrFail($enhet['passkey']->user_id);
    // En tidigare inloggning från en annan enhet, så att mejlet ska gå.
    app(RecordSecurityEvent::class)
        ->handle(SecurityLog::ACTION_LOGIN, null, $user, '198.51.100.7', 'Mozilla/5.0 (Windows NT 10.0) Chrome/120.0 Safari/537.36');

    $options = inloggPasskeyAlternativ();
    inloggPasskeyLogga(inloggPasskeySvar($enhet, $options))->assertOk();

    $rad = SecurityLog::query()->where('user_id', $user->id)->where('action', SecurityLog::ACTION_LOGIN)->latest('id')->first();
    expect($rad->meta['method'])->toBe('passkey');

    Notification::assertSentTo($user, NewSignInNotification::class, fn ($n) => $n->method === 'passkey');
});

it('sätter enhetskakan vid inloggning med passkey', function () {
    $enhet = inloggPasskeyEnhet();
    $user = User::query()->findOrFail($enhet['passkey']->user_id);
    $options = inloggPasskeyAlternativ();

    $response = inloggPasskeyLogga(inloggPasskeySvar($enhet, $options))->assertOk();

    $kaka = $response->getCookie(DeviceCookie::NAME);

    expect($kaka)->not->toBeNull()
        ->and($kaka->getValue())->toHaveLength(DeviceCookie::VALUE_LENGTH)
        ->and($kaka->isHttpOnly())->toBeTrue();

    $rad = SecurityLog::query()
        ->where('user_id', $user->id)
        ->where('action', SecurityLog::ACTION_LOGIN)
        ->latest('id')
        ->first();

    expect($rad->device_key)->toBe(DeviceCookie::key($kaka->getValue()));
});

it('behåller ett befintligt kakvärde vid inloggning med passkey', function () {
    $enhet = inloggPasskeyEnhet();
    $befintlig = 'befintligt-kakvarde-1234567890123456789012';
    $options = inloggPasskeyAlternativ();

    $response = withCredentials()
        ->withCookie(DeviceCookie::NAME, $befintlig)
        ->postJson('/login/passkey', ['credential' => inloggPasskeySvar($enhet, $options)])
        ->assertOk();

    expect($response->getCookie(DeviceCookie::NAME)->getValue())->toBe($befintlig);
});

// --- Avvisade svar ---------------------------------------------------------

function inloggPasskeyAvvisas(array $svar): void
{
    inloggPasskeyLogga($svar)
        ->assertStatus(422)
        ->assertExactJson(['message' => 'That passkey could not be used.']);

    assertGuest();
}

it('avvisar fel challenge', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, $options, ['challenge' => inloggPasskeyB64(random_bytes(32))]));
});

it('avvisar en utgången challenge', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    travel(6)->minutes();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, $options));
});

it('avvisar en challenge som redan är förbrukad', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();
    $svar = inloggPasskeySvar($enhet, $options, ['counter' => 5]);

    inloggPasskeyLogga($svar)->assertOk();
    auth()->guard('web')->logout();

    inloggPasskeyAvvisas($svar);
});

it('avvisar ett okänt credential_id', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, $options, ['credentialId' => random_bytes(32)]));
});

it('avvisar fel origin', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, $options, ['origin' => 'https://evil.example']));
});

it('avvisar en sjunkande sign_count när båda är över noll', function () {
    $enhet = inloggPasskeyEnhet(signCount: 10);
    $options = inloggPasskeyAlternativ();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, $options, ['counter' => 4]));

    expect($enhet['passkey']->fresh()->sign_count)->toBe(10);
});

it('avvisar ett svar utan användarverifiering', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, $options, ['flags' => 0x01]));
});

it('avvisar ett svar utan att någon challenge begärts', function () {
    $enhet = inloggPasskeyEnhet();

    inloggPasskeyAvvisas(inloggPasskeySvar($enhet, ['challenge' => inloggPasskeyB64(random_bytes(32))]));
});

// --- Takgräns och logg -----------------------------------------------------

it('skriver auth.login_failed med användaren när nyckeln är känd och utan när den är okänd', function () {
    $enhet = inloggPasskeyEnhet();
    $options = inloggPasskeyAlternativ();

    inloggPasskeyLogga(inloggPasskeySvar($enhet, $options, ['origin' => 'https://evil.example']))->assertStatus(422);
    inloggPasskeyLogga(inloggPasskeySvar($enhet, inloggPasskeyAlternativ(), ['credentialId' => random_bytes(32)]))->assertStatus(422);

    $rader = SecurityLog::query()->where('action', SecurityLog::ACTION_LOGIN_FAILED)->orderBy('id')->get();

    expect($rader)->toHaveCount(2)
        ->and($rader[0]->user_id)->toBe($enhet['passkey']->user_id)
        ->and($rader[1]->user_id)->toBeNull();
});

it('ger det generiska felet och en loggrad när credential saknas eller inte är en lista', function () {
    postJson('/login/passkey', [])
        ->assertStatus(422)
        ->assertExactJson(['message' => 'That passkey could not be used.']);
    postJson('/login/passkey', ['credential' => 'x'])
        ->assertStatus(422)
        ->assertExactJson(['message' => 'That passkey could not be used.']);

    expect(SecurityLog::query()->where('action', SecurityLog::ACTION_LOGIN_FAILED)->whereNull('user_id')->count())->toBe(2);
});

it('stoppar försöken på lösenordsinloggningens IP-tak', function () {
    RateLimiter::clear(md5('login'.'login-ip:127.0.0.1'));
    $enhet = inloggPasskeyEnhet();

    for ($i = 0; $i < 10; $i++) {
        inloggPasskeyLogga(inloggPasskeySvar($enhet, ['challenge' => 'x']))->assertStatus(422);
    }

    inloggPasskeyLogga(inloggPasskeySvar($enhet, ['challenge' => 'x']))->assertStatus(429);
});

// --- Sidan -----------------------------------------------------------------

it('ritar knappen bara bakom webbläsarstödet', function () {
    $vue = file_get_contents(resource_path('js/pages/Auth/Login.vue'));
    $js = file_get_contents(resource_path('js/composables/usePasskey.js'));

    expect($vue)->toContain('v-if="passkey.supported"')
        ->and($js)->toContain('window.PublicKeyCredential');
});

it('har ingen passkey-inloggning under /api', function () {
    postJson('/api/login/passkey')->assertNotFound();
    postJson('/api/login/passkey/options')->assertNotFound();
});

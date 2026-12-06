<?php

use App\Actions\Security\RecordSecurityEvent;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\NewSignInNotification;
use App\Support\Security\DeviceCookie;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\post;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withCredentials;

/*
 * Kakan `mimers_device` och regeln om känd webbläsare — se [[ADR-0116 Känd
 * webbläsare och Kom ihåg mig]] § 1–3, App\Support\Security\DeviceCookie och
 * App\Actions\Security\NotifyNewSignIn.
 */

const KAND_FIREFOX = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:120.0) Gecko/20100101 Firefox/120.0';
const KAND_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

/**
 * Lösenordsinloggning på webben, med eller utan en kaka från webbläsaren.
 */
function kandLoggaIn(User $user, ?string $kaka = null, string $ua = KAND_FIREFOX, string $ip = '203.0.113.5')
{
    if ($kaka !== null) {
        withCookie(DeviceCookie::NAME, $kaka);
    }

    return post('/login', [
        'email' => $user->email,
        'password' => 'ratt-losenord',
    ], [
        'User-Agent' => $ua,
        'REMOTE_ADDR' => $ip,
        'Accept' => 'application/json',
    ]);
}

/**
 * En tidigare lyckad inloggning utan kaka, skriven genom den enda vägen in.
 */
function kandTidigareInloggning(User $user, string $ua = KAND_FIREFOX, string $ip = '203.0.113.5'): SecurityLog
{
    return app(RecordSecurityEvent::class)->handle(SecurityLog::ACTION_LOGIN, null, $user, $ip, $ua);
}

function kandAnvandare(): User
{
    return User::factory()->create(['password_hash' => 'ratt-losenord']);
}

it('sätter en krypterad, HttpOnly-kaka med tolv månaders livslängd', function () {
    $user = kandAnvandare();

    $response = kandLoggaIn($user)->assertRedirect();

    $raw = $response->getCookie(DeviceCookie::NAME, false);
    $kaka = $response->getCookie(DeviceCookie::NAME);

    expect($raw)->not->toBeNull()
        ->and($kaka)->not->toBeNull()
        ->and($kaka->getValue())->toHaveLength(DeviceCookie::VALUE_LENGTH)
        ->and($kaka->isHttpOnly())->toBeTrue()
        ->and($kaka->isSecure())->toBe((bool) config('session.secure'))
        ->and($kaka->getSameSite())->toBe('lax')
        // Krypterad av EncryptCookies: det råa värdet är inte kakans värde.
        ->and($raw->getValue())->not->toBe($kaka->getValue())
        ->and($raw->getValue())->not->toContain($kaka->getValue());

    $förväntad = now()->addMinutes(DeviceCookie::LIFETIME_MINUTES)->getTimestamp();

    expect(abs($kaka->getExpiresTime() - $förväntad))->toBeLessThan(120);
});

it('behåller ett befintligt kakvärde och förnyar livslängden', function () {
    $user = kandAnvandare();
    $befintlig = 'befintligt-kakvarde-1234567890123456789012';

    $response = kandLoggaIn($user, $befintlig)->assertRedirect();

    expect($response->getCookie(DeviceCookie::NAME)->getValue())->toBe($befintlig);
});

it('skriver device_key som HMAC-prefixet och aldrig kakans värde', function () {
    $user = kandAnvandare();

    $response = kandLoggaIn($user)->assertRedirect();
    $värde = $response->getCookie(DeviceCookie::NAME)->getValue();

    $rad = SecurityLog::query()
        ->where('user_id', $user->id)
        ->where('action', SecurityLog::ACTION_LOGIN)
        ->sole();

    expect($rad->device_key)->toBe(DeviceCookie::key($värde))
        ->and($rad->device_key)->toBe(substr(hash_hmac('sha256', $värde, (string) config('app.key')), 0, 16))
        ->and($rad->device_key)->toHaveLength(16);

    // Värdet finns inte i någon kolumn och inte i `meta`.
    expect(json_encode($rad->toArray()))->not->toContain($värde)
        ->and(json_encode($rad->meta))->not->toContain($värde);
});

it('ger inget mejl vid andra inloggningen med samma kaka men ny IP', function () {
    Notification::fake();

    $user = kandAnvandare();

    $första = kandLoggaIn($user, null, KAND_FIREFOX, '203.0.113.5')->assertRedirect();
    $värde = $första->getCookie(DeviceCookie::NAME)->getValue();

    // Testklienten behåller guardens användare mellan anrop i samma test;
    // utan den här raden hade `guest`-middlewared stoppat den andra
    // inloggningen och provet passerat tomt.
    Auth::guard('web')->logout();
    Auth::forgetGuards();

    kandLoggaIn($user, $värde, KAND_FIREFOX, '198.51.100.9')->assertRedirect();

    Notification::assertNothingSent();
});

it('skickar mejlet när kakan är ny och enhetsnamnet nytt', function () {
    $user = kandAnvandare();
    kandTidigareInloggning($user, KAND_FIREFOX);
    Notification::fake();

    kandLoggaIn($user, null, KAND_CHROME)->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar mejlet när kakan är ny och IP-gruppen ny', function () {
    $user = kandAnvandare();
    kandTidigareInloggning($user, KAND_FIREFOX, '203.0.113.5');
    Notification::fake();

    kandLoggaIn($user, null, KAND_FIREFOX, '198.51.100.9')->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('ger inget mejl utan kaka med samma enhetsnamn och IP-grupp', function () {
    $user = kandAnvandare();
    kandTidigareInloggning($user, KAND_FIREFOX, '203.0.113.5');
    Notification::fake();

    kandLoggaIn($user, null, KAND_FIREFOX, '203.0.113.5')->assertRedirect();

    Notification::assertNothingSent();
});

it('räknar inte en kaka som användare A loggat in med som känd för användare B', function () {
    Notification::fake();

    $a = kandAnvandare();
    $b = kandAnvandare();

    $första = kandLoggaIn($a, null, KAND_FIREFOX, '203.0.113.5')->assertRedirect();
    $värde = $första->getCookie(DeviceCookie::NAME)->getValue();

    // A:s inloggning lämnar guardens användare kvar i testappens minne; B
    // måste mötas av en utloggad guard, som i en ny webbläsare.
    Auth::guard('web')->logout();
    Auth::forgetGuards();

    // B har en tidigare inloggning från en annan enhet, så den första
    // inloggningen-regeln är inte det som avgör.
    kandTidigareInloggning($b, KAND_CHROME, '198.51.100.7');

    kandLoggaIn($b, $värde, KAND_FIREFOX, '198.51.100.9')->assertRedirect();

    Notification::assertSentTo($b, NewSignInNotification::class);
    Notification::assertNotSentTo($a, NewSignInNotification::class);
});

it('sätter ingen kaka och skriver device_key NULL vid API-tokeninloggning', function () {
    $user = kandAnvandare();

    $response = withCredentials()
        ->withCookie(DeviceCookie::NAME, 'en-kaka-fran-webblasaren')
        ->postJson('/api/login', [
            'email' => $user->email,
            'password' => 'ratt-losenord',
        ])
        ->assertOk();

    expect($response->getCookie(DeviceCookie::NAME, false))->toBeNull();

    $rad = SecurityLog::query()
        ->where('user_id', $user->id)
        ->where('action', SecurityLog::ACTION_LOGIN)
        ->sole();

    expect($rad->device_key)->toBeNull();
});

it('sätter ingen kaka och skriver ingen nyckel vid en misslyckad inloggning', function () {
    $user = kandAnvandare();

    $response = post('/login', [
        'email' => $user->email,
        'password' => 'fel-losenord',
    ], [
        'User-Agent' => KAND_FIREFOX,
        'REMOTE_ADDR' => '203.0.113.5',
        'Accept' => 'application/json',
    ])->assertStatus(422);

    expect($response->getCookie(DeviceCookie::NAME, false))->toBeNull();

    $rad = SecurityLog::query()
        ->where('user_id', $user->id)
        ->where('action', SecurityLog::ACTION_LOGIN_FAILED)
        ->sole();

    expect($rad->device_key)->toBeNull();
});

it('tar inte bort kakan vid utloggning', function () {
    $user = kandAnvandare();

    // Utloggningen svarar med en ny session men aldrig med en rensad
    // `mimers_device`.
    $response = actingAs($user)->post('/logout')->assertRedirect();

    expect($response->getCookie(DeviceCookie::NAME, false))->toBeNull();
});

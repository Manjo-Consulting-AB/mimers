<?php

use App\Actions\TrustedContact\RecentLogin;
use App\Models\SecurityLog;
use App\Models\User;
use App\Support\Security\DeviceCookie;
use Illuminate\Auth\SessionGuard;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\post;
use function Pest\Laravel\withCookie;
use function Pest\Laravel\withoutVite;

/*
 * M126 · 623 · *Remember me*, se [[ADR-0116 Känd webbläsare och Kom ihåg
 * mig]] § 4–§ 7.
 *
 * Här prövas vägen in (lösenordet) och den återställda sessionen. Passkeyns
 * kaka prövas i tests/Feature/Auth/PasskeyInloggningTest.php och den magiska
 * länkens båda steg i tests/Feature/Auth/MagicLinkTest.php. De fem vägarna
 * som glömmer en ihågkommen webbläsare prövas där de bor: RevokeSession och
 * *Sign out everywhere else* i tests/Feature/Settings/AktivaSessionerTest.php,
 * lösenordsbytet i tests/Feature/Auth/LosenordsbyteTest.php, dödsfallet i
 * tests/Feature/Dodsfall/DodsfallsBekraftelsenTest.php och
 * `security:revoke-all` i tests/Feature/Drift/RevokeAllTest.php.
 *
 * Hjälparna heter komIhag* — Pests funktioner är globala.
 */

const KOM_IHAG_LOSENORD = 'ratt-losenord';

/** Laravels recaller-kaka: `remember_web_<sha1(SessionGuard::class)>`. */
function komIhagKakan(): string
{
    return 'remember_web_'.sha1(SessionGuard::class);
}

function komIhagAnvandare(): User
{
    return User::factory()->create(['password_hash' => KOM_IHAG_LOSENORD]);
}

function komIhagLoggaIn(User $user, bool $remember)
{
    return post('/login', [
        'email' => $user->email,
        'password' => KOM_IHAG_LOSENORD,
        'remember' => $remember,
    ]);
}

/**
 * Glömmer sessionen och vakten mellan två anrop — testprocessen är en och
 * samma applikation, och en riktig webbläsare möter en ny process. Ingen
 * `logout()`: den skulle byta remember-token och förstöra provet.
 */
function komIhagGlomSessionen(): void
{
    Auth::forgetGuards();
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
}

it('sätter en remember-kaka i 30 dagar när rutan är ikryssad', function () {
    $user = komIhagAnvandare();

    $svar = komIhagLoggaIn($user, true)->assertRedirect();

    $kaka = $svar->getCookie(komIhagKakan());

    expect($svar->getCookie(komIhagKakan(), false))->not->toBeNull()
        ->and($kaka)->not->toBeNull()
        ->and(config('auth.guards.web.remember'))->toBe(43200)
        ->and($user->fresh()->remember_token)->not->toBeNull();

    $förväntad = now()->addMinutes(43200)->getTimestamp();

    expect(abs($kaka->getExpiresTime() - $förväntad))->toBeLessThan(120);
});

it('sätter ingen remember-kaka när rutan är urkryssad', function () {
    $user = komIhagAnvandare();

    $svar = komIhagLoggaIn($user, false)->assertRedirect();

    expect($svar->getCookie(komIhagKakan(), false))->toBeNull()
        ->and($user->fresh()->remember_token)->toBeNull();
});

/*
 * "Klart när": med remember-kakan och en utgången session är användaren
 * inloggad igen utan att skriva något — men det är ingen ny inloggning.
 * Ingen rad i säkerhetsloggen, inget mejl, ingen stämpel från
 * RecordSessionLogin och ingen `auth.method`.
 */
it('återställer en utgången session ur remember-kakan utan inloggningsrad, mejl eller stämpel', function () {
    withoutVite();

    $user = komIhagAnvandare();

    $inloggning = komIhagLoggaIn($user, true)->assertRedirect();
    // Den dekrypterade kakans värde; `withCookie()` krypterar det igen, som
    // EncryptCookies gjorde när webbläsaren fick det.
    $kakaVarde = $inloggning->getCookie(komIhagKakan())->getValue();

    // Den enda raden är lösenordsinloggningens.
    expect(SecurityLog::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_LOGIN)->count())->toBe(1);

    komIhagGlomSessionen();
    Notification::fake();

    // Ingen sessionskaka följer med: sessionen är utgången, och det som
    // återstår är remember-kakan — som i en webbläsare som varit stängd.
    withCookie(komIhagKakan(), $kakaVarde)->get('/settings/security')->assertOk();

    assertAuthenticatedAs($user);

    expect(SecurityLog::query()->where('user_id', $user->id)->count())->toBe(1)
        ->and(SecurityLog::query()->where('action', SecurityLog::ACTION_LOGIN)->count())->toBe(1)
        // Ingen stämpel från RecordSessionLogin, och inget passkey-märke.
        ->and(session(RecentLogin::SESSION_KEY))->toBeNull()
        ->and(session('auth.method'))->toBeNull();

    Notification::assertNothingSent();
});

it('byter remember-token vid utloggning, så en gammal kaka inte loggar in', function () {
    withoutVite();

    $user = komIhagAnvandare();

    $inloggning = komIhagLoggaIn($user, true)->assertRedirect();
    $kakaVarde = $inloggning->getCookie(komIhagKakan())->getValue();
    $tokenFöre = $user->fresh()->remember_token;

    komIhagGlomSessionen();

    actingAs($user->fresh())->post('/logout')->assertRedirect();

    expect($user->fresh()->remember_token)->not->toBe($tokenFöre)
        ->and($user->fresh()->remember_token)->not->toBeNull();

    komIhagGlomSessionen();
    withCookie(komIhagKakan(), $kakaVarde)->get('/settings/security')->assertRedirect('/login');
});

/*
 * Rutan: samma text på alla tre sidorna, urkryssad från början, och
 * passkey-anropet läser värdet när svaret skickas.
 */
it('har rutan Remember me urkryssad från början på alla tre sidorna', function () {
    foreach (['Auth/Login.vue', 'Auth/MagicLinkConfirm.vue', 'Auth/MagicLinkCode.vue'] as $fil) {
        $kod = File::get(resource_path('js/pages/'.$fil));

        expect($kod)->toContain("t('auth.login.remember')")
            ->and($kod)->toContain('v-model="form.remember"')
            ->and($kod)->toMatch('/remember:\s*false/');
    }

    expect(trans('ui.auth.login.remember', [], 'en'))->toBe('Remember me');
});

it('läser remember först när passkey-svaret skickas, genom en getter', function () {
    $kod = File::get(resource_path('js/composables/usePasskey.js'));

    expect($kod)->toContain('remember = () => false')
        ->and($kod)->toContain('credential, remember: Boolean(remember())');

    $login = File::get(resource_path('js/pages/Auth/Login.vue'));

    expect($login)->toContain('usePasskey({ remember: () => form.remember })');
});

/*
 * /security-sidan säger samma sak som koden gör (ADR-0116 § 5).
 */
it('säger på /security att Remember me håller webbläsaren inloggad i 30 dagar', function () {
    $md = File::get(lang_path('en/pages/security.md'));

    expect($md)->toContain(
        'Web sessions expire after 2 hours of inactivity, unless you tick Remember me when you sign in. Then that browser stays signed in for 30 days. Deleting a session, signing out everywhere else or changing your password signs out every remembered browser.'
    );
});

it('sätter ingen remember-kaka vid API-tokeninloggning', function () {
    $user = komIhagAnvandare();

    $svar = withCookie(DeviceCookie::NAME, 'en-kaka-fran-webblasaren')
        ->postJson('/api/login', [
            'email' => $user->email,
            'password' => KOM_IHAG_LOSENORD,
            'remember' => true,
        ])
        ->assertOk();

    expect($svar->getCookie(komIhagKakan(), false))->toBeNull()
        ->and($user->fresh()->remember_token)->toBeNull();
});

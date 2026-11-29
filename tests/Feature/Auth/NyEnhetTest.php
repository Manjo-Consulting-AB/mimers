<?php

use App\Actions\Security\RecordSecurityEvent;
use App\Models\SecurityLog;
use App\Models\User;
use App\Notifications\MagicLinkNotification;
use App\Notifications\NewSignInNotification;
use App\Support\Auth\MagicLinkBroker;
use App\Support\Security\IpGroup;
use Illuminate\Notifications\Events\NotificationSending;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;

use function Pest\Laravel\assertAuthenticatedAs;
use function Pest\Laravel\call;

/*
 * Mejlet vid inloggning från en ny enhet, se [[ADR-0104 Säkerhetslöften]]
 * § 10 och App\Actions\Security\NotifyNewSignIn.
 */

const NYENHET_FIREFOX = 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10.15; rv:120.0) Gecko/20100101 Firefox/120.0';
const NYENHET_CHROME = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0 Safari/537.36';

/**
 * En tidigare lyckad inloggning, skriven på samma väg som produktionen.
 */
function nyEnhetTidigare(User $user, string $ua = NYENHET_FIREFOX, string $ip = '203.0.113.5', string $action = SecurityLog::ACTION_LOGIN): SecurityLog
{
    return app(RecordSecurityEvent::class)->handle($action, null, $user, $ip, $ua);
}

/**
 * Lösenordsinloggning på webben från given enhet och adress.
 */
function nyEnhetLogin(User $user, string $ua = NYENHET_FIREFOX, string $ip = '203.0.113.5', string $password = 'ratt-losenord')
{
    return nyEnhetPost('/login', ['email' => $user->email, 'password' => $password], $ua, $ip);
}

/**
 * POST med given enhet och adress. `call()` i stället för `postJson()`:
 * REMOTE_ADDR går bara att sätta som serverparameter.
 *
 * @param  array<string, mixed>  $data
 */
function nyEnhetPost(string $uri, array $data, string $ua = NYENHET_FIREFOX, string $ip = '203.0.113.5')
{
    return call('POST', $uri, $data, [], [], [
        'REMOTE_ADDR' => $ip,
        'HTTP_USER_AGENT' => $ua,
        'HTTP_ACCEPT' => 'application/json',
    ]);
}

function nyEnhetAnvandare(): User
{
    return User::factory()->create(['password_hash' => 'ratt-losenord']);
}

it('skickar inget mejl när enhet och IP-grupp redan finns i loggen', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetLogin($user)->assertRedirect();

    Notification::assertNothingSent();
});

it('skickar mejlet från samma enhet med ny IP-grupp', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetLogin($user, NYENHET_FIREFOX, '198.51.100.9')->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar mejlet från ny enhet med samma IP-grupp', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetLogin($user, NYENHET_CHROME)->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('räknar inte en rad som är äldre än tolv månader', function () {
    $user = nyEnhetAnvandare();
    Carbon::setTestNow(now()->subMonths(13));
    nyEnhetTidigare($user);
    Carbon::setTestNow();
    // En färsk rad från en annan enhet, så att det finns en tidigare
    // inloggning alls och bara åldern avgör.
    nyEnhetTidigare($user, NYENHET_CHROME, '198.51.100.9');
    Notification::fake();

    nyEnhetLogin($user)->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar inget vid den första inloggningen någonsin', function () {
    $user = nyEnhetAnvandare();
    Notification::fake();

    nyEnhetLogin($user)->assertRedirect();

    Notification::assertNothingSent();
});

it('skickar inget när bara raden är äldre än tolv månader (ingen tidigare inloggning inom fönstret)', function () {
    $user = nyEnhetAnvandare();
    Carbon::setTestNow(now()->subMonths(13));
    nyEnhetTidigare($user);
    Carbon::setTestNow();
    Notification::fake();

    nyEnhetLogin($user)->assertRedirect();

    Notification::assertNothingSent();
});

it('skickar mejlet vid lösenordsinloggning med TOTP', function () {
    [$user, $secret] = användareMedBekräftadTotp();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetPost('/login', [
        'email' => $user->email,
        'password' => 'ratt-losenord',
        'code' => totpKodFör($secret),
    ], NYENHET_FIREFOX, '198.51.100.9')->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar mejlet vid magic link på webben', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);

    Notification::fake();
    MagicLinkBroker::issue($user->email);
    $url = null;
    Notification::assertSentTo($user, MagicLinkNotification::class, function (MagicLinkNotification $n) use (&$url) {
        $url = $n->url;

        return true;
    });
    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

    nyEnhetPost('/login/magic-link/confirm', $params, NYENHET_FIREFOX, '198.51.100.9');

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar mejlet vid magic link på /api', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);

    Notification::fake();
    MagicLinkBroker::issue($user->email);
    $url = null;
    Notification::assertSentTo($user, MagicLinkNotification::class, function (MagicLinkNotification $n) use (&$url) {
        $url = $n->url;

        return true;
    });
    parse_str((string) parse_url($url, PHP_URL_QUERY), $params);

    nyEnhetPost('/api/login/magic-link/consume', $params, NYENHET_FIREFOX, '198.51.100.9')->assertOk();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar mejlet vid tokeninloggning på /api', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetPost('/api/login', ['email' => $user->email, 'password' => 'ratt-losenord'], NYENHET_FIREFOX, '198.51.100.9')
        ->assertOk();

    Notification::assertSentTo($user, NewSignInNotification::class);
});

it('skickar aldrig mejlet vid en misslyckad inloggning', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetLogin($user, NYENHET_CHROME, '198.51.100.9', 'fel-losenord')->assertStatus(422);

    Notification::assertNothingSent();
});

it('låter inloggningen lyckas även när mejlutskicket kastar', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Event::listen(
        NotificationSending::class,
        function () {
            throw new RuntimeException('SMTP nere');
        },
    );

    nyEnhetLogin($user, NYENHET_CHROME)->assertRedirect();

    assertAuthenticatedAs($user);
});

it('innehåller enhet, IP-grupp och länk men inte hela adressen eller webbläsarsträngen', function () {
    $user = nyEnhetAnvandare();
    nyEnhetTidigare($user);
    Notification::fake();

    nyEnhetLogin($user, NYENHET_CHROME, '198.51.100.9')->assertRedirect();

    Notification::assertSentTo($user, NewSignInNotification::class, function (NewSignInNotification $n) use ($user) {
        $mail = $n->toMail($user);
        $text = implode("\n", array_merge($mail->introLines, [$mail->actionUrl, $mail->subject]));

        expect($mail->subject)->toBe('New sign-in to Mimers');
        expect($text)->toContain('Chrome · Windows')
            ->toContain(IpGroup::from('198.51.100.9'))
            ->toContain('/settings/security');
        expect(str_contains($text, '198.51.100.9'))->toBeFalse();
        expect(str_contains($text, 'Mozilla'))->toBeFalse();
        expect(str_contains($text, 'AppleWebKit'))->toBeFalse();

        return true;
    });
});

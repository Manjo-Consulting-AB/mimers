<?php

use App\Models\PendingRegistration;
use App\Models\User;
use App\Notifications\ConfirmRegistrationNotification;
use App\Notifications\RegistrationAttemptNotification;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\assertGuest;
use function Pest\Laravel\flushSession;
use function Pest\Laravel\get;
use function Pest\Laravel\post;
use function Pest\Laravel\withoutVite;

/*
 * M193 · issue #2870: den som registrerar sig på svenska får mejlet och kontot
 * på svenska, [[ADR-0133 Svenska som andra språk]] § Tillägg 2026-12-26.
 *
 * Hjälparna har prefixet `vagenInSvenska`.
 */

beforeEach(function () {
    config([
        'konton.registration' => 'open',
        'pricing.landing_enabled' => true,
        'pricing.landing_swedish' => true,
    ]);
    withoutVite();
    Notification::fake();
});

/** @param  array<string, mixed>  $extra */
function vagenInSvenskaRegistrera(string $epost, array $extra = []): void
{
    post('/register', array_merge([
        'name' => 'Ny Person',
        'email' => $epost,
        'password' => 'giltigt-losenord',
        'terms_accepted' => true,
    ], $extra))->assertRedirect('/register/confirm')->assertSessionHasNoErrors();
}

/**
 * Det senaste bekräftelsemejlet: språket, adressen i knappen och tokenet.
 *
 * @return array{locale: ?string, url: string, token: string}
 */
function vagenInSvenskaMejl(): array
{
    $mejl = null;

    Notification::assertSentOnDemand(
        ConfirmRegistrationNotification::class,
        function (ConfirmRegistrationNotification $notis, array $kanaler, object $mottagare, ?string $locale) use (&$mejl): bool {
            $mejl = [
                'locale' => $locale,
                'url' => $notis->url,
                'token' => basename((string) parse_url($notis->url, PHP_URL_PATH)),
            ];

            return true;
        },
    );

    return $mejl;
}

it('ger en gäst från /sv mejlet på svenska och kontot user.locale sv_SE', function () {
    get('/sv')->assertOk();
    vagenInSvenskaRegistrera('svensk@example.com');

    $mejl = vagenInSvenskaMejl();
    expect($mejl['locale'])->toBe('sv')
        ->and($mejl['url'])->toEndWith('/register/confirm/'.$mejl['token'].'?lang=sv')
        ->and(PendingRegistration::query()->firstOrFail()->locale)->toBe('sv_SE');

    flushSession();
    post('/register/confirm/'.$mejl['token'])->assertRedirect(route('start'));

    $anvandare = User::query()->where('email', 'svensk@example.com')->firstOrFail();
    // Kontot får alltid en_GB; språket följer användaren (issue #2692).
    expect($anvandare->locale)->toBe('sv_SE')
        ->and($anvandare->accounts()->firstOrFail()->locale)->toBe('en_GB');

    // Appen är på svenska efter inloggningen.
    actingAs($anvandare)->get('/dashboard')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('locale', 'sv'));
});

it('ger en gäst utan val allt som i dag, med user.locale null', function () {
    vagenInSvenskaRegistrera('utan@example.com');

    $mejl = vagenInSvenskaMejl();
    expect($mejl['locale'])->toBe('en')
        ->and($mejl['url'])->not->toContain('?')
        ->and(PendingRegistration::query()->firstOrFail()->locale)->toBeNull();

    post('/register/confirm/'.$mejl['token'])->assertRedirect(route('start'));

    expect(User::query()->where('email', 'utan@example.com')->firstOrFail()->locale)->toBeNull();
});

it('skriver ett nytt mejl på radens språk, också sedan sessionen bytt språk', function () {
    get('/sv')->assertOk();
    vagenInSvenskaRegistrera('igen@example.com');
    get('/')->assertOk();

    Notification::fake();
    Carbon::setTestNow(now()->addSeconds(61));
    post('/register/confirm/resend')->assertRedirect('/register/confirm');

    $mejl = vagenInSvenskaMejl();
    expect($mejl['locale'])->toBe('sv')->and($mejl['url'])->toEndWith('?lang=sv');
});

it('skriver mejlet till en upptagen adress på kontots språk och svarar som för en ny', function (string $besok, string $kontots, string $forvantat) {
    $befintlig = User::factory()->create(['email' => 'finns@example.com', 'locale' => $kontots]);

    get($besok)->assertOk();
    vagenInSvenskaRegistrera('finns@example.com');

    Notification::assertSentTo(
        $befintlig,
        RegistrationAttemptNotification::class,
        fn (RegistrationAttemptNotification $notis, array $kanaler, User $mottagare, ?string $locale): bool => $locale === $forvantat,
    );
    Notification::assertNotSentTo(new AnonymousNotifiable, ConfirmRegistrationNotification::class);

    expect(PendingRegistration::query()->count())->toBe(1)
        ->and($befintlig->fresh()?->locale)->toBe($kontots);

    get('/register/confirm')->assertOk();
})->with([
    'svensk besökare, engelskt konto' => ['/sv', 'en_GB', 'en'],
    'engelsk besökare, svenskt konto' => ['/', 'sv_SE', 'sv'],
]);

it('visar länksidan på svenska med ?lang=sv utan session och behåller valet vid felet', function () {
    $token = str_repeat('a', 64);

    get('/register/confirm/'.$token.'?lang=sv')->assertOk()
        ->assertSee('<html lang="sv"', false)
        ->assertInertia(fn (AssertableInertia $page) => $page->where('locale', 'sv'));

    post('/register/confirm/'.$token)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('invalid', true)->where('locale', 'sv'));
    assertGuest();
});

it('visar länksidan på engelska med flaggan av eller ett annat värde', function (string $flagga, bool $pa, string $fraga) {
    config([$flagga => $pa]);

    get('/register/confirm/'.str_repeat('a', 64).$fraga)->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('locale', 'en'));
})->with([
    'svenskan av' => ['pricing.landing_swedish', false, '?lang=sv'],
    'startsidan av' => ['pricing.landing_enabled', false, '?lang=sv'],
    'versaler' => ['pricing.landing_swedish', true, '?lang=SV'],
    'locale-sträng' => ['pricing.landing_swedish', true, '?lang=sv_SE'],
    'lista' => ['pricing.landing_swedish', true, '?lang[]=sv'],
]);

it('bryr sig inte om locale i formuläret', function (string $besok, ?string $forvantat) {
    get($besok)->assertOk();
    vagenInSvenskaRegistrera('form@example.com', ['locale' => $forvantat === null ? 'sv_SE' : 'de_DE']);

    expect(PendingRegistration::query()->firstOrFail()->locale)->toBe($forvantat);
})->with([
    'engelsk besökare' => ['/', null],
    'svensk besökare' => ['/sv', 'sv_SE'],
]);

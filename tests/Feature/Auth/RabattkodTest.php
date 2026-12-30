<?php

use App\Models\PendingRegistration;
use App\Models\User;
use App\Notifications\ConfirmRegistrationNotification;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\flushSession;
use function Pest\Laravel\get;
use function Pest\Laravel\post;

/*
 * M197 · Rabattkoden följer med in (#2987). `?discount=KOD` går från sessionen
 * till den väntande registreringen och vidare till kontot, se
 * [[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-30.
 *
 * Hjälparna har prefixet `rabattkod`.
 */

beforeEach(function () {
    config([
        'konton.registration' => 'open',
        'pricing.landing_enabled' => true,
        'pricing.landing_swedish' => true,
    ]);
});

/**
 * Registrerar och returnerar [token, kod] ur mejlet.
 *
 * @return array{0: string, 1: string}
 */
function rabattkodRegistrera(string $email): array
{
    Notification::fake();

    post('/register', [
        'name' => 'Ny Person',
        'email' => $email,
        'password' => 'giltigt-losenord',
        'terms_accepted' => true,
    ])->assertRedirect('/register/confirm');

    $skickat = ['', ''];
    Notification::assertSentOnDemand(ConfirmRegistrationNotification::class, function ($n) use (&$skickat) {
        $skickat = [basename((string) parse_url($n->url, PHP_URL_PATH)), $n->code];

        return true;
    });

    return $skickat;
}

function rabattkodPaKontot(string $email): ?string
{
    return User::query()->where('email', $email)->firstOrFail()->accounts()->firstOrFail()->discount_code;
}

it('för koden från /sv till kontot i samma webbläsare och glömmer den i sessionen', function () {
    get('/sv?discount=Sommar26')->assertOk();
    [, $kod] = rabattkodRegistrera('samma@example.com');

    expect(PendingRegistration::query()->firstOrFail()->discount_code)->toBe('Sommar26')
        ->and(PendingRegistration::query()->firstOrFail()->voucher_code)->toBeNull();

    post('/register/confirm', ['code' => $kod])
        ->assertRedirect(route('start'))
        ->assertSessionMissing('discount_code');

    expect(rabattkodPaKontot('samma@example.com'))->toBe('Sommar26');
});

it('för koden till kontot när länken i mejlet öppnas i en annan session', function () {
    get('/?discount=Sommar26')->assertOk();
    [$token] = rabattkodRegistrera('annan@example.com');
    flushSession();

    post('/register/confirm/'.$token)->assertRedirect(route('start'));

    expect(rabattkodPaKontot('annan@example.com'))->toBe('Sommar26');
});

it('lämnar kontot utan kod när ingen länk bar någon', function () {
    [$token] = rabattkodRegistrera('utan@example.com');

    post('/register/confirm/'.$token);

    expect(rabattkodPaKontot('utan@example.com'))->toBeNull();
});

it('sparar koden från var och en av adresserna', function (string $adress) {
    get($adress.'?discount=Kod123')->assertOk()->assertSessionHas('discount_code', 'Kod123');
})->with(['/', '/sv', '/pricing', '/sv/pricing', '/register']);

it('ersätter en gammal kod med en ny giltig', function () {
    get('/?discount=GAMMAL');
    get('/pricing?discount=NY')->assertSessionHas('discount_code', 'NY');
});

it('ignorerar en ogiltig kod och svarar 200', function (string $adress, string $fraga) {
    get($adress.'?'.$fraga)->assertOk()->assertSessionMissing('discount_code');
})->with(['/', '/sv', '/pricing', '/sv/pricing', '/register'])->with([
    'tom' => ['discount='],
    '33 tecken' => ['discount='.str_repeat('a', 33)],
    'bindestreck' => ['discount=SOMMAR-26'],
    'HTML' => ['discount=%3Cscript%3E'],
    'radbrytning mitt i' => ['discount=ab%0Acd'],
    'array' => ['discount[]=SOMMAR'],
]);

it('tar 32 tecken och behåller den sparade koden när en ogiltig följer', function () {
    $lang = str_repeat('a', 32);

    get('/?discount='.$lang)->assertSessionHas('discount_code', $lang);
    get('/?discount=fel-kod')->assertSessionHas('discount_code', $lang);
});

it('svarar likadant på registreringen för en ny och en befintlig adress med kod', function () {
    Notification::fake();
    User::factory()->create(['email' => 'finns@example.com']);
    get('/?discount=Sommar26');

    $svar = [];

    foreach (['ny@example.com', 'finns@example.com'] as $email) {
        $r = post('/register', [
            'name' => 'Ny Person',
            'email' => $email,
            'password' => 'giltigt-losenord',
            'terms_accepted' => true,
        ]);
        $r->assertSessionHasNoErrors()->assertSessionHas('discount_code', 'Sommar26');
        $svar[] = [$r->getStatusCode(), $r->headers->get('Location')];
    }

    expect($svar[0])->toBe($svar[1])
        ->and(PendingRegistration::query()->pluck('discount_code')->unique()->all())->toBe(['Sommar26']);
});

it('skickar en inloggad med kod till plansidan, och utan kod till dashboarden', function (string $adress) {
    actingAs(User::factory()->create());

    get($adress.'?discount=Sommar26')
        ->assertRedirect(route('settings.plan', ['discount' => 'Sommar26']))
        ->assertSessionMissing('discount_code');
    get($adress)->assertRedirect(route('dashboard'));
    get($adress.'?discount=fel-kod')->assertRedirect(route('dashboard'));
})->with(['/', '/sv']);

it('ändrar inte /pricing och /register för en inloggad', function () {
    actingAs(User::factory()->create());

    get('/pricing?discount=Sommar26')->assertOk()->assertSessionMissing('discount_code')
        ->assertInertia(fn (AssertableInertia $page) => $page->where('discount_saved', false));

    $utan = get('/register');
    get('/register?discount=Sommar26')
        ->assertStatus($utan->getStatusCode())
        ->assertRedirect((string) $utan->headers->get('Location'))
        ->assertSessionMissing('discount_code');
});

it('säger att koden är sparad utan att skicka den, på båda språken', function (string $adress, string $sprak) {
    get($adress)->assertInertia(fn (AssertableInertia $page) => $page->where('discount_saved', false));

    $svar = get($adress.'?discount=HEMLIG77');

    $svar->assertInertia(fn (AssertableInertia $page) => $page->where('discount_saved', true)->where('locale', $sprak));

    $sida = $svar->viewData('page');
    expect(json_encode($sida['props']))->not->toContain('HEMLIG77')
        ->and((string) $svar->getContent())->not->toMatch('/rel="(canonical|alternate)"[^>]*discount=/');

    // Raden står kvar på nästa sida, utan kod i adressen.
    get($adress)->assertInertia(fn (AssertableInertia $page) => $page->where('discount_saved', true));
})->with([
    ['/', 'en'],
    ['/sv', 'sv'],
    ['/pricing', 'en'],
    ['/sv/pricing', 'sv'],
]);

it('säger att koden är sparad på /register, på båda språken', function (string $start, string $sprak) {
    get('/register')->assertInertia(fn (AssertableInertia $page) => $page->where('discount_saved', false));

    get($start.'?discount=HEMLIG77');

    $svar = get('/register');
    $svar->assertInertia(fn (AssertableInertia $page) => $page->where('discount_saved', true)->where('locale', $sprak));

    expect(json_encode($svar->viewData('page')['props']))->not->toContain('HEMLIG77');
})->with([['/', 'en'], ['/sv', 'sv']]);

it('har texterna på båda språken och visar raden ur useDiscountOffer', function () {
    expect(__('ui.common.discount_saved', locale: 'en'))->toBe('Your discount code is saved. You will see the discounted price when your account is ready.')
        ->and(__('ui.common.discount_saved', locale: 'sv'))->toBe('Rabattkoden är sparad. Priset med rabatt ser du när kontot är klart.')
        ->and(__('ui.start.discount_saved', locale: 'sv'))->toBe('Rabattkoden är sparad.')
        ->and(__('ui.start.discount_link', locale: 'sv'))->toBe('Se priset med rabatt');

    foreach (['Welcome', 'Pricing', 'Auth/Register'] as $vy) {
        expect((string) file_get_contents(resource_path("js/pages/{$vy}.vue")))
            ->toContain('<p v-if="notice" role="status"')
            ->toContain('useDiscountOffer(props, currency)');
    }
});

it('frågar aldrig Paddle från de öppna sidorna', function () {
    Http::fake();

    foreach (['/', '/sv', '/pricing', '/sv/pricing', '/register'] as $adress) {
        get($adress.'?discount=Sommar26')->assertOk();
    }
    [$token] = rabattkodRegistrera('paddle@example.com');
    post('/register/confirm/'.$token);

    Http::assertNothingSent();
});

it('visar raden på /start bara när kontot har en kod', function (?string $kod) {
    [$token] = rabattkodRegistrera('start@example.com');
    post('/register/confirm/'.$token);
    $ny = User::query()->where('email', 'start@example.com')->firstOrFail();
    $ny->accounts()->firstOrFail()->forceFill(['discount_code' => $kod])->save();

    get('/start')->assertInertia(fn (AssertableInertia $page) => $page
        ->component('Start')
        ->where('discount_saved', $kod !== null));

    expect((string) file_get_contents(resource_path('js/pages/Start.vue')))
        ->toContain('<p v-if="discount_saved"')
        ->toContain('href="/settings/plan"');
})->with(['med kod' => ['Sommar26'], 'utan kod' => [null]]);

<?php

use App\Models\User;
use App\Support\Plan\PriceCurrency;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\get;
use function Pest\Laravel\withoutVite;
use function Pest\Laravel\withServerVariables;

/*
 * M197 · Rabatten syns i priserna på de öppna sidorna, se [[ADR-0086 Pro, Pro+
 * och grundarpris]] § Tillägg 2026-12-30 (2). Allt går genom Http::fake().
 * Hjälparna har prefixet oppenrabatt.
 */

beforeEach(function () {
    withoutVite();
    Carbon::setTestNow('2026-12-30 12:00:00');
    config([
        'konton.registration' => 'open',
        'pricing.landing_enabled' => true,
        'pricing.landing_swedish' => true,
        'pricing.show_founder_price' => true,
        'paddle.enabled' => true,
        'paddle.environment' => 'sandbox',
        'paddle.api_key' => 'pdl_hemlig_nyckel',
        'paddle.client_token' => 'ctok_x',
        'paddle.webhook_secret' => 'whsec_x',
        'paddle.founder_until' => null,
        'paddle.prices' => [
            'pro' => 'pri_pro',
            'pro_founder' => 'pri_prof',
            'pro_plus' => 'pri_plus',
            'pro_plus_founder' => 'pri_plusf',
        ],
    ]);
    Cache::flush();
    Http::preventStrayRequests();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Bara Pro får rabatt: 19900 kr, 1930 cent i euro och dollar.
 *
 * @param  array<string, mixed>|null  $rabatt
 */
function oppenrabattFejka(?array $rabatt = [], int $status = 200): void
{
    $rabatt = $rabatt === null ? null : $rabatt + [
        'id' => 'dsc_01', 'code' => 'VINTER', 'status' => 'active', 'type' => 'percentage',
        'amount' => '33', 'recur' => false, 'maximum_recurring_intervals' => null,
    ];

    Http::fake(function (Request $request) use ($rabatt, $status) {
        if (str_contains($request->url(), '/discounts')) {
            return Http::response(['data' => $rabatt === null ? [] : [$rabatt]], $status);
        }

        $valuta = $request->data()['currency_code']
            ?? array_search($request->data()['address']['country_code'], PriceCurrency::COUNTRIES, true);
        $summa = $valuta === 'SEK' ? 19900 : 1930;

        $rader = array_map(fn (array $rad): array => [
            'price' => ['id' => $rad['price_id']],
            'totals' => $rad['price_id'] === 'pri_prof'
                ? ['discount' => '970', 'total' => (string) $summa]
                : ['discount' => '0', 'total' => '4900'],
        ], $request->data()['items']);

        return Http::response(['data' => ['currency_code' => $valuta, 'details' => ['line_items' => $rader]]]);
    });
}

/**
 * Den fördröjda hämtningen så som webbläsaren gör den.
 *
 * @return array<string, mixed>
 */
function oppenrabattHamta(string $adress = '/pricing', string $komponent = 'Pricing'): array
{
    $version = get($adress)->assertOk()->viewData('page')['version'];

    return get($adress, [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => $komponent,
        'X-Inertia-Partial-Data' => 'discount',
    ])->assertOk()->json('props.discount');
}

function oppenrabattAnrop(): int
{
    return Http::recorded()->count();
}

it('ger Paddles belopp för Pro i varje valuta och inget för Pro+', function (string $adress, string $komponent) {
    oppenrabattFejka();
    get('/?discount=vinter');

    $svar = oppenrabattHamta($adress, $komponent);

    expect($svar['state'])->toBe('active')
        ->and(array_keys($svar['plans']))->toBe(['pro'])
        ->and($svar['plans']['pro']['prices']['SEK']['total'])->toBe(19900)
        ->and($svar['plans']['pro']['prices']['EUR']['total'])->toBe(1930)
        ->and($svar['plans']['pro']['prices']['USD']['total'])->toBe(1930)
        // `then` är grundarpriset kortet annars visar, och avdraget räknas mot det.
        ->and($svar['plans']['pro']['prices']['EUR']['then'])->toBe(2900)
        ->and($svar['plans']['pro']['prices']['SEK']['discount'])
        ->toBe($svar['plans']['pro']['prices']['SEK']['then'] - 19900);
})->with([['/', 'Welcome'], ['/sv', 'Welcome'], ['/pricing', 'Pricing'], ['/sv/pricing', 'Pricing'], ['/register', 'Auth/Register']]);

it('har ingen fördröjd prop utan kod eller för en inloggad', function (bool $inloggad) {
    oppenrabattFejka();

    if ($inloggad) {
        get('/?discount=vinter');
        actingAs(User::factory()->create());
    }

    foreach ($inloggad ? ['/pricing'] : ['/', '/sv', '/pricing', '/sv/pricing', '/register'] as $adress) {
        $sida = get($adress)->assertOk()->viewData('page');

        expect($sida['props'])->not->toHaveKey('discount')
            ->and($sida['deferredProps'] ?? [])->toBe([]);
    }

    Http::assertNothingSent();
})->with([false, true]);

it('frågar inte Paddle i första svaret och har inte koden i proparna', function () {
    oppenrabattFejka();

    foreach (['/', '/sv', '/pricing', '/sv/pricing', '/register'] as $adress) {
        $sida = get($adress.'?discount=HEMLIG77')->assertOk()->viewData('page');

        expect($sida['deferredProps'])->toBe(['default' => ['discount']])
            ->and(json_encode($sida['props']))->not->toContain('HEMLIG77');
    }

    Http::assertNothingSent();
    expect(json_encode(oppenrabattHamta()))->not->toContain('HEMLIG77');
});

it('sparar svaret i tio minuter per kod, oavsett skiftläge', function () {
    oppenrabattFejka();
    get('/?discount=vinter');
    oppenrabattHamta();
    $en = oppenrabattAnrop();

    get('/?discount=VINTER');
    Carbon::setTestNow(now()->addMinutes(9));
    oppenrabattHamta();
    expect($en)->toBe(6)->and(oppenrabattAnrop())->toBe($en);

    Carbon::setTestNow(now()->addMinutes(2));
    oppenrabattHamta();
    expect(oppenrabattAnrop())->toBe(2 * $en);
});

it('avbryter vid första okända svaret och sparar det i en minut', function () {
    oppenrabattFejka(status: 500);
    get('/?discount=vinter');

    expect(oppenrabattHamta())->toBe(['state' => 'unknown'])
        ->and(oppenrabattAnrop())->toBe(1);

    oppenrabattHamta();
    expect(oppenrabattAnrop())->toBe(1);

    Carbon::setTestNow(now()->addSeconds(61));
    oppenrabattHamta();
    expect(oppenrabattAnrop())->toBe(2);
});

it('svarar okänt utan anrop när betalningen är av', function () {
    config(['paddle.enabled' => false]);
    get('/?discount=vinter');

    expect(oppenrabattHamta())->toBe(['state' => 'unknown']);
    Http::assertNothingSent();
});

it('visar bara en rabatt som gäller en betalning', function (bool $recur, ?int $antal, string $lage) {
    oppenrabattFejka(['recur' => $recur, 'maximum_recurring_intervals' => $antal]);
    get('/?discount=vinter');

    expect(oppenrabattHamta()['state'])->toBe($lage);
})->with([
    'en gång' => [false, null, 'active'],
    'en period' => [true, 1, 'active'],
    'två perioder' => [true, 2, 'unknown'],
    'för alltid' => [true, null, 'unknown'],
]);

it('säger att en ogiltig kod inte gäller', function (?array $rabatt) {
    oppenrabattFejka($rabatt);
    get('/?discount=vinter');

    expect(oppenrabattHamta())->toBe(['state' => 'invalid']);
})->with(['okänd' => [null], 'arkiverad' => [['status' => 'archived']]]);

it('svarar okänt med 200 utan anrop över taket, och sparar det inte', function (string $nyckel, int $tak) {
    oppenrabattFejka();
    get('/?discount=vinter');

    foreach (range(1, $tak) as $i) {
        RateLimiter::hit($nyckel);
    }

    expect(oppenrabattHamta())->toBe(['state' => 'unknown']);
    Http::assertNothingSent();

    Carbon::setTestNow(now()->addSeconds(61));
    expect(oppenrabattHamta()['state'])->toBe('active');
})->with([
    'per IP' => ['public-discount-ip:127.0.0.1', 10],
    'totalt' => ['public-discount-total', 60],
]);

it('räknar inte ett svar ur cachen mot taket', function () {
    oppenrabattFejka();
    get('/?discount=vinter');

    foreach (range(1, 12) as $i) {
        expect(oppenrabattHamta()['state'])->toBe('active');
    }

    expect(RateLimiter::attempts('public-discount-ip:127.0.0.1'))->toBe(1);
});

it('skickar varken besökarens IP-adress eller User-Agent till Paddle', function () {
    oppenrabattFejka();
    withServerVariables(['REMOTE_ADDR' => '203.0.113.77', 'HTTP_USER_AGENT' => 'BesokarensWebblasare/1.0']);
    get('/?discount=vinter');

    expect(oppenrabattHamta()['state'])->toBe('active')
        ->and(oppenrabattAnrop())->toBeGreaterThan(0);

    foreach (Http::recorded() as [$anrop]) {
        $allt = $anrop->url().json_encode($anrop->headers()).$anrop->body();

        expect($allt)->not->toContain('203.0.113.77')->not->toContain('BesokarensWebblasare');
    }
});

it('räknar inte den fördröjda hämtningen som en sidvisning', function () {
    oppenrabattFejka();
    get('/?discount=vinter');
    oppenrabattHamta();

    // En sidladdning och en fördröjd hämtning av /pricing ger en visning.
    expect((int) DB::table('usage_event_daily')->where('name', 'pricing')->sum('count'))->toBe(1);
});

it('har texterna på båda språken och använder dem på sidorna', function () {
    expect(__('ui.common.discount_active', locale: 'sv'))
        ->toBe('Rabatten är aktiverad: :price första året med :plan. Därefter :then per år.')
        ->and(__('ui.common.discount_active', locale: 'en'))
        ->toBe('Your discount is active: :price for your first year of :plan. Then :then per year.')
        ->and(__('ui.pricing.discount_off', locale: 'sv'))->toBe(':amount rabatt')
        ->and(__('ui.pricing.discount_off', locale: 'en'))->toBe(':amount off')
        ->and(__('ui.pricing.first_year', locale: 'sv'))->toBe('första året')
        ->and(__('ui.pricing.first_year', locale: 'en'))->toBe('for your first year')
        ->and(__('ui.pricing.then_per_year', locale: 'sv'))->toBe('Därefter :price per år.')
        ->and(__('ui.pricing.then_per_year', locale: 'en'))->toBe('Then :price per year.');

    $las = fn (string $fil): string => (string) file_get_contents(resource_path('js/'.$fil));

    expect($las('components/landing/DiscountPrice.vue'))
        ->toContain("t('pricing.discount_off'")
        ->toContain("t('pricing.first_year')")
        ->toContain("t('pricing.then_per_year'")
        ->and($las('composables/useDiscountOffer.js'))
        ->toContain("t('common.discount_active'")
        ->toContain("state.value === 'invalid'");

    foreach (['pages/Pricing.vue', 'components/landing/PricingSummary.vue'] as $fil) {
        expect($las($fil))->toContain('<DiscountPrice v-if=')->toContain('invisible: ');
    }
});

it('lyfter etiketten med avdraget utan att flytta priset', function () {
    // Marginalerna tar ut varandra, så Pro står kvar i höjd med Pro+.
    expect((string) file_get_contents(resource_path('js/components/landing/DiscountPrice.vue')))
        ->toContain('<p class="-mt-1.5 mb-1.5 self-start rounded-pill bg-landing-sun px-3 py-0.5 text-meta font-semibold text-landing-deep">')
        ->toContain('<p class="font-serif text-[50px] font-medium leading-tight">{{ money(offer.total) }}</p>');
});

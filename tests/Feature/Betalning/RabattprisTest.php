<?php

use App\Models\Account;
use App\Models\FamilyMember;
use App\Models\User;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\App;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Number;

use function Pest\Laravel\actingAs;
use function Pest\Laravel\withoutVite;

/*
 * Issue 2835 · Det nedsatta priset på plansidan för den som kommer genom en
 * kampanjlänk ([[ADR-0086 Pro, Pro+ och grundarpris]] § Tillägg 2026-12-25).
 * Inget prov når Paddle på riktigt: allt går genom Http::fake().
 * Hjälparna har prefixet rabattpris — Pest delar namnrum över hela sviten.
 */

beforeEach(function () {
    withoutVite();
    Carbon::setTestNow('2026-12-25 12:00:00');
    config([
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
    Http::preventStrayRequests();
});

afterEach(function () {
    Carbon::setTestNow();
});

/**
 * Fejkar rabattsökningen och prisförhandsvisningen. `$rader` är
 * `[pris-id => [rabatt, summa]]` och skickas i den ordningen. Svaret bär som
 * Paddles en rad för varje pris frågan gäller och inga andra; ett pris utan
 * uppgift i `$rader` får ingen rabatt. Gäller rabatten inget av priserna i
 * frågan svarar fejken som Paddle, med felet rabattprisEjGiltig().
 *
 * @param  array<string, array{0: int, 1: int}>  $rader
 * @param  array<string, mixed>|null  $rabatt
 */
function rabattprisFejka(array $rader = [], ?array $rabatt = [], int $status = 200): void
{
    $rabatt = $rabatt === null ? null : $rabatt + [
        'id' => 'dsc_01',
        'code' => 'VINTER',
        'status' => 'active',
        'recur' => false,
        'maximum_recurring_intervals' => null,
    ];

    Http::fake(function (Request $request) use ($rader, $rabatt, $status) {
        if (str_contains($request->url(), '/discounts')) {
            return Http::response(['data' => $rabatt === null ? [] : [$rabatt]]);
        }

        $rows = [];
        $fragade = array_column($request->data()['items'], 'price_id');

        $svar = array_intersect_key($rader, array_flip($fragade)) + array_fill_keys($fragade, [0, 9900]);

        foreach ($svar as $id => [$minus, $summa]) {
            $rows[] = ['price' => ['id' => $id], 'totals' => ['discount' => (string) $minus, 'total' => (string) $summa, 'tax' => '0']];
        }

        if ($status === 200 && array_sum(array_column($svar, 0)) === 0) {
            return rabattprisEjGiltig();
        }

        return Http::response(['data' => ['details' => ['line_items' => $rows]]], $status);
    });
}

/** Paddles svar när rabatten inte gäller något av priserna i frågan. */
function rabattprisEjGiltig(): PromiseInterface
{
    return Http::response(['error' => ['code' => 'transaction_discount_not_eligible']], 400);
}

/** @return array{0: Account, 1: User} */
function rabattprisKonto(string $roll = 'owner'): array
{
    $k = Account::factory()->create();
    $u = User::factory()->create();
    $k->users()->attach($u, ['role' => $roll]);

    return [$k, $u];
}

/**
 * @return array<string, mixed>|null
 */
function rabattprisUpgrade(User $u, string $query = '?discount=vinter'): ?array
{
    /** @var array{props: array<string, mixed>} $sida */
    $sida = actingAs($u)->get('/settings/plan'.$query)->assertOk()->viewData('page');

    return $sida['props']['upgrade'];
}

/** Antalet anrop till Paddle vars adress innehåller `$del`. */
function rabattprisAnrop(string $del = 'paddle.com'): int
{
    return Http::recorded(fn (Request $r) => str_contains($r->url(), $del))->count();
}

function rabattprisEur(int $cent): string
{
    return (string) Number::currency($cent / 100, 'EUR', app()->getLocale());
}

it('frågar inte Paddle utan kod i länken', function () {
    rabattprisFejka();
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u, '');

    expect(array_column($upgrade['plans'], 'discounted'))->toBe([null, null])
        ->and($upgrade['discountUnknown'])->toBeFalse()
        ->and($upgrade['plans'][0]['founderPrice'])->not->toBeNull();
    Http::assertNothingSent();
});

it('visar Paddles belopp även när raderna kommer i omvänd ordning', function () {
    rabattprisFejka(['pri_plusf' => [490, 4410], 'pri_prof' => [290, 2610]]);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect($upgrade['plans'][0]['code'])->toBe('pro')
        ->and($upgrade['plans'][0]['discounted']['price'])->toBe(rabattprisEur(2610))
        ->and($upgrade['plans'][1]['discounted']['price'])->toBe(rabattprisEur(4410))
        ->and($upgrade['discountUnknown'])->toBeFalse()
        ->and($upgrade['discount'])->toBe('vinter');
});

it('frågar om grundarpriserna för den som har dem och annars om de ordinarie', function (?string $until, array $priser) {
    config(['paddle.founder_until' => $until]);
    rabattprisFejka(rabatt: ['type' => 'percentage', 'amount' => '10']);
    [, $u] = rabattprisKonto();

    rabattprisUpgrade($u);

    expect(rabattprisAnrop('/pricing-preview'))->toBe(1);
    Http::assertSent(fn (Request $r) => $r->method() === 'POST'
        && str_ends_with($r->url(), '/pricing-preview')
        && $r->data() === [
            'items' => [['price_id' => $priser[0], 'quantity' => 1], ['price_id' => $priser[1], 'quantity' => 1]],
            'currency_code' => 'EUR',
            'discount_id' => 'dsc_01',
        ]);
})->with([
    'grundare' => [null, ['pri_prof', 'pri_plusf']],
    'ordinarie' => ['2026-01-01', ['pri_pro', 'pri_plus']],
]);

it('ändrar bara Pro-kortet när koden bara gäller Pro, utan meddelande', function () {
    rabattprisFejka(['pri_prof' => [500, 2400], 'pri_plusf' => [0, 4900]]);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect($upgrade['plans'][0]['discounted']['price'])->toBe(rabattprisEur(2400))
        ->and($upgrade['plans'][1]['discounted'])->toBeNull()
        ->and($upgrade['discountUnknown'])->toBeFalse();
});

it('frågar en gång per plan för en rabatt på ett fast belopp', function (string $type) {
    rabattprisFejka(['pri_prof' => [500, 2400], 'pri_plusf' => [500, 4400]], ['type' => $type, 'amount' => '500']);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    $fragor = Http::recorded(fn (Request $r) => str_ends_with($r->url(), '/pricing-preview'))
        ->map(fn (array $par): array => $par[0]->data())
        ->values()
        ->all();
    $fraga = fn (string $pris): array => [
        'items' => [['price_id' => $pris, 'quantity' => 1]],
        'currency_code' => 'EUR',
        'discount_id' => 'dsc_01',
    ];

    expect($fragor)->toBe([$fraga('pri_prof'), $fraga('pri_plusf')])
        ->and($upgrade['plans'][0]['discounted']['price'])->toBe(rabattprisEur(2400))
        ->and($upgrade['plans'][1]['discounted']['price'])->toBe(rabattprisEur(4400));
})->with(['flat', 'flat_per_seat']);

it('visar vanliga priser på båda korten när en av två frågor faller', function (string $faller, int $status, array $svar) {
    Http::fake(function (Request $request) use ($faller, $status, $svar) {
        if (str_contains($request->url(), '/discounts')) {
            return Http::response(['data' => [['id' => 'dsc_01', 'code' => 'VINTER', 'status' => 'active', 'type' => 'flat', 'amount' => '500']]]);
        }

        $id = $request->data()['items'][0]['price_id'];

        return $id === $faller
            ? Http::response($svar, $status)
            : Http::response(['data' => ['details' => ['line_items' => [
                ['price' => ['id' => $id], 'totals' => ['discount' => '500', 'total' => '2400']],
            ]]]]);
    });
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect(array_column($upgrade['plans'], 'discounted'))->toBe([null, null])
        ->and($upgrade['discountUnknown'])->toBeFalse();
})->with(['pri_prof', 'pri_plusf'])->with([
    'serverfel' => [500, []],
    'annan felkod med samma status' => [400, ['error' => ['code' => 'transaction_discount_not_found']]],
]);

it('säger att koden inte gäller när Paddle nekar den för båda planerna', function (string $type, int $fragor) {
    rabattprisFejka(rabatt: ['type' => $type, 'amount' => '500']);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect(array_column($upgrade['plans'], 'discounted'))->toBe([null, null])
        ->and($upgrade['discountUnknown'])->toBeTrue()
        ->and(rabattprisAnrop('/pricing-preview'))->toBe($fragor);
})->with([
    ['flat', 2],
    ['percentage', 1],
]);

it('ändrar bara Pro-kortet när en kod på fast belopp bara gäller Pro', function () {
    // Pro+ får felet från Paddle: koden gäller inte priset i frågan.
    rabattprisFejka(['pri_prof' => [500, 2400]], ['type' => 'flat', 'amount' => '500']);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect($upgrade['plans'][0]['discounted']['price'])->toBe(rabattprisEur(2400))
        ->and($upgrade['plans'][1]['discounted'])->toBeNull()
        ->and($upgrade['plans'][1]['founderPrice'])->not->toBeNull()
        ->and($upgrade['discountUnknown'])->toBeFalse()
        ->and(rabattprisAnrop('/pricing-preview'))->toBe(2);
});

it('säger att koden inte gäller och visar vanliga priser', function (?array $rabatt) {
    rabattprisFejka(['pri_prof' => [0, 2900], 'pri_plusf' => [0, 4900]], $rabatt);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect(array_column($upgrade['plans'], 'discounted'))->toBe([null, null])
        ->and($upgrade['discountUnknown'])->toBeTrue();
})->with([
    'okänd' => [null],
    'inaktiv' => [['status' => 'archived']],
    'utgången' => [[]],
]);

it('svarar 200 med vanliga priser och inget meddelande när Paddle är nere', function () {
    Http::fake(fn () => throw new ConnectionException('nere'));
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect(array_column($upgrade['plans'], 'discounted'))->toBe([null, null])
        ->and($upgrade['discountUnknown'])->toBeFalse()
        ->and($upgrade['discount'])->toBe('vinter');
});

it('gör detsamma när bara prisförhandsvisningen misslyckas', function () {
    rabattprisFejka(status: 500);
    [, $u] = rabattprisKonto();

    $upgrade = rabattprisUpgrade($u);

    expect(array_column($upgrade['plans'], 'discounted'))->toBe([null, null])
        ->and($upgrade['discountUnknown'])->toBeFalse();
});

it('frågar inte Paddle för den som inte får köpa', function () {
    rabattprisFejka();
    [, $medlem] = rabattprisKonto('member');
    [$familj, $u] = rabattprisKonto();
    FamilyMember::factory()->create(['account_id' => $familj->id]);

    expect(rabattprisUpgrade($medlem))->toBeNull()
        ->and(rabattprisUpgrade($u))->toBeNull();
    Http::assertNothingSent();
});

it('frågar inte Paddle när sidan frågar om planen efter köpet', function () {
    rabattprisFejka(['pri_prof' => [290, 2610]]);
    [, $u] = rabattprisKonto();

    // Versionen måste stämma, annars svarar Inertia 409.
    $version = actingAs($u)->get('/settings/plan')->viewData('page')['version'];

    actingAs($u)->get('/settings/plan?discount=vinter', [
        'X-Inertia' => 'true',
        'X-Inertia-Version' => (string) $version,
        'X-Inertia-Partial-Component' => 'Settings/Plan',
        'X-Inertia-Partial-Data' => 'plan,upgrade,status',
    ])->assertOk()->assertJsonPath('props.upgrade.discount', 'vinter');

    Http::assertNothingSent();
});

it('väljer raden efter recur och maximum_recurring_intervals, på båda språken', function (string $sprak, bool $recur, ?int $antal, string $text) {
    rabattprisFejka(['pri_prof' => [290, 2610]], ['recur' => $recur, 'maximum_recurring_intervals' => $antal]);
    [, $u] = rabattprisKonto();
    $u->forceFill(['locale' => $sprak === 'sv' ? 'sv_SE' : 'en_GB'])->save();
    config(['languages.swedish_testers' => [mb_strtolower($u->email)]]);

    $upgrade = rabattprisUpgrade($u);
    App::setLocale($sprak);

    expect($upgrade['plans'][0]['discounted']['note'])
        ->toBe(str_replace(':price', rabattprisEur(2900), $text));
})->with([
    ['en', false, null, 'First year with code VINTER. Then :price per year.'],
    ['en', true, 1, 'First year with code VINTER. Then :price per year.'],
    ['en', true, 3, 'Per year for the first 3 years with code VINTER. Then :price per year.'],
    ['en', true, null, 'Per year with code VINTER.'],
    ['sv', false, 3, 'Första året med koden VINTER. Därefter :price per år.'],
    ['sv', true, 1, 'Första året med koden VINTER. Därefter :price per år.'],
    ['sv', true, 2, 'Per år de första 2 åren med koden VINTER. Därefter :price per år.'],
    ['sv', true, null, 'Per år med koden VINTER.'],
]);

/** Kontot läser sidan på `$sprak`. */
function rabattprisSprak(User $u, string $sprak): void
{
    $u->forceFill(['locale' => $sprak === 'sv' ? 'sv_SE' : 'en_GB'])->save();
    config(['languages.swedish_testers' => [mb_strtolower($u->email)]]);
}

it('visar procentsatsen på varje kort med nedsatt pris', function (string $sprak, string $amount, string $text) {
    rabattprisFejka(['pri_prof' => [290, 2610], 'pri_plusf' => [490, 4410]], ['type' => 'percentage', 'amount' => $amount]);
    [, $u] = rabattprisKonto();
    rabattprisSprak($u, $sprak);

    $plans = rabattprisUpgrade($u)['plans'];

    // Svenskan har ett hårt mellanslag före procenttecknet.
    $storlekar = array_map(
        fn (array $plan): string => str_replace("\u{A0}", ' ', $plan['discounted']['size']),
        $plans,
    );

    expect($storlekar)->toBe([$text, $text]);
})->with([
    ['en', '10', '10% off'],
    ['en', '12.5', '12.5% off'],
    ['en', '10.00', '10% off'],
    ['en', '33.333', '33.33% off'],
    ['sv', '10', '10 % rabatt'],
    ['sv', '12.5', '12,5 % rabatt'],
]);

it('visar radens belopp för en rabatt på ett fast belopp', function (string $sprak, string $type, string $text) {
    rabattprisFejka(['pri_prof' => [500, 2400], 'pri_plusf' => [750, 4150]], ['type' => $type, 'amount' => '500']);
    [, $u] = rabattprisKonto();
    rabattprisSprak($u, $sprak);

    $plans = rabattprisUpgrade($u)['plans'];
    App::setLocale($sprak);

    expect($plans[0]['discounted']['size'])->toBe(str_replace(':discount', rabattprisEur(500), $text))
        ->and($plans[1]['discounted']['size'])->toBe(str_replace(':discount', rabattprisEur(750), $text));
})->with([
    ['en', 'flat', ':discount off'],
    ['en', 'flat_per_seat', ':discount off'],
    ['sv', 'flat', ':discount rabatt'],
]);

it('visar priset utan storlek när rabatten inte går att läsa', function (array $rabatt) {
    rabattprisFejka(['pri_prof' => [290, 2610]], $rabatt);
    [, $u] = rabattprisKonto();

    $discounted = rabattprisUpgrade($u)['plans'][0]['discounted'];

    expect($discounted['price'])->toBe(rabattprisEur(2610))
        ->and($discounted['size'])->toBeNull();
})->with([
    'utan type' => [['amount' => '10']],
    'okänd type' => [['type' => 'bogof', 'amount' => '10']],
    'utan amount' => [['type' => 'percentage']],
    'oläslig amount' => [['type' => 'percentage', 'amount' => 'tio']],
]);

it('har de nya texterna ordagrant på båda språken', function (string $sprak, string $size, string $unknown) {
    App::setLocale($sprak);

    expect(trans('ui.plan.upgrade.discount_size'))->toBe($size)
        ->and(trans('ui.plan.upgrade.discount_unknown'))->toBe($unknown);
})->with([
    ['en', ':discount off', 'The discount code is not valid.'],
    ['sv', ':discount rabatt', 'Rabattkoden gäller inte.'],
]);

it('ritar det nedsatta priset utan överstruket pris, och meddelandet direkt', function () {
    $vy = (string) file_get_contents(base_path('resources/js/components/Settings/UpgradeSection.vue'));
    preg_match('/<p v-if="plan\.discounted">(.*?)<\/p>/s', $vy, $kort);

    expect($kort[1] ?? '')->toContain('plan.discounted.price', 'plan.discounted.size', 'plan.discounted.note')
        ->not->toContain('line-through');
    expect($vy)->toContain('v-else-if="plan.founderPrice"', 'discountUnknown || props.upgrade.discountUnknown');
});
